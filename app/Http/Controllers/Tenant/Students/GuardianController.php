<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Audit\AuditLogger;
use App\Core\Auth\DefaultPassword;
use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\UserController;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use App\Rules\PakistaniMobile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Family management: edit a parent once for all their children, link a
 * student to an existing family (siblings), choose the primary contact, and
 * create portal logins (one parent login covers every child).
 */
class GuardianController extends Controller
{
    public function __construct(private TenantContext $tenant, private AuditLogger $audit) {}

    public function update(Request $request, Student $student, Guardian $guardian): RedirectResponse
    {
        $this->ensureLinked($student, $guardian);
        $request->merge(['cnic' => $request->filled('cnic') ? preg_replace('/\D/', '', (string) $request->input('cnic')) : null]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'relation_detail' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'alt_phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'cnic' => ['nullable', 'digits:13', Rule::unique('guardians', 'cnic')->where('institution_id', $this->tenant->require()->id)->ignore($guardian->id)],
            'email' => ['nullable', 'email', 'max:150'],
            'occupation' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:500'],
        ], ['cnic.unique' => 'Another parent/guardian already has this CNIC. Use “Link to existing family” instead.']);

        DB::transaction(function () use ($guardian, $data) {
            $guardian->update([...$data, 'phone' => PhoneNumber::normalize($data['phone'] ?? null), 'alt_phone' => PhoneNumber::normalize($data['alt_phone'] ?? null)]);
            // Keep the names printed on each child's record in step.
            $col = ['father' => 'father_name', 'mother' => 'mother_name'][$guardian->relation] ?? null;
            if ($col) {
                $guardian->students()->withoutGlobalScope('branch')->update([$col => $guardian->name]);
            }
        });
        $count = $guardian->students()->count();
        $this->toast($count > 1 ? "Saved for all {$count} children of this family." : 'Saved.');

        return back();
    }

    /** Join this student to another family's guardians (when siblings were admitted separately). */
    public function link(Request $request, Student $student): RedirectResponse
    {
        $data = $request->validate(['guardian_ids' => ['required', 'array', 'min:1', 'max:5'], 'guardian_ids.*' => ['integer', TenantRules::exists('guardians')]]);

        DB::transaction(function () use ($student, $data) {
            $old = $student->guardians()->get();
            foreach (Guardian::query()->whereIn('id', $data['guardian_ids'])->get() as $g) {
                // Replace this student's own record for the same relation (it was a duplicate of the family's).
                $dup = $old->first(fn ($o) => $o->pivot->relation === $g->relation && $o->id !== $g->id);
                if ($dup) {
                    $student->guardians()->detach($dup->id);
                    if ($dup->students()->count() === 0 && ! $dup->user_id) {
                        $dup->delete();
                    }
                }
                $student->guardians()->syncWithoutDetaching([$g->id => ['relation' => $g->relation, 'is_primary' => false]]);
            }
            if (! $student->guardians()->wherePivot('is_primary', true)->exists() && ($first = $student->guardians()->first())) {
                $student->guardians()->updateExistingPivot($first->id, ['is_primary' => true]);
            }
            $student->load('guardians');
            $student->forceFill([
                'father_name' => $student->guardians->first(fn ($g) => $g->pivot->relation === 'father')?->name ?? $student->father_name,
                'mother_name' => $student->guardians->first(fn ($g) => $g->pivot->relation === 'mother')?->name ?? $student->mother_name,
            ])->save();
        });
        $this->audit->log('student_family_linked', $student, "{$student->name} linked to an existing family");
        $this->toast('Linked to the family. Brothers and sisters now show on each other’s profile.');

        return back();
    }

    public function primary(Student $student, Guardian $guardian): RedirectResponse
    {
        $this->ensureLinked($student, $guardian);
        DB::transaction(function () use ($student, $guardian) {
            DB::table('guardian_student')->where('student_id', $student->id)->update(['is_primary' => false]);
            $student->guardians()->updateExistingPivot($guardian->id, ['is_primary' => true]);
        });
        $this->toast("{$guardian->name} is now the main contact.");

        return back();
    }

    public function unlink(Student $student, Guardian $guardian): RedirectResponse
    {
        $this->ensureLinked($student, $guardian);
        if ($student->guardians()->count() <= 1) {
            return back()->withErrors(['guardian' => 'A student needs at least one parent or guardian.']);
        }
        $student->guardians()->detach($guardian->id);
        if ($guardian->relation === 'father') {
            $student->forceFill(['father_name' => null])->save();
        } elseif ($guardian->relation === 'mother') {
            $student->forceFill(['mother_name' => null])->save();
        }
        if (! $student->guardians()->wherePivot('is_primary', true)->exists() && ($first = $student->guardians()->first())) {
            $student->guardians()->updateExistingPivot($first->id, ['is_primary' => true]);
        }
        $this->toast('Removed from this student.');

        return back();
    }

    /** One parent-portal login for a guardian; it covers all their children. */
    public function createParentLogin(Request $request, Student $student, Guardian $guardian): RedirectResponse
    {
        $this->ensureLinked($student, $guardian);
        if ($guardian->user_id !== null) {
            return back()->withErrors(['guardian' => "{$guardian->name} already has a parent login. It covers all of their children."]);
        }
        if (! $guardian->phone && ! $guardian->cnic) {
            return back()->withErrors(['guardian' => 'Add the parent’s mobile number or CNIC first — they sign in with it.']);
        }
        if ($guardian->phone && User::query()->where('institution_id', $this->tenant->id())->where('phone', $guardian->phone)->exists()) {
            return back()->withErrors(['guardian' => 'This mobile number is already used by another account in your institution.']);
        }
        if (! $guardian->phone && User::query()->where('institution_id', $this->tenant->id())->where('username', $guardian->cnic)->exists()) {
            return back()->withErrors(['guardian' => 'This CNIC is already used by another account in your institution.']);
        }

        $picked = app(DefaultPassword::class)->pick($this->tenant->require(), null);
        $password = $picked['password'];
        // Parents sign in with their mobile number or CNIC (whichever is easier for them).
        $user = new User(['name' => $guardian->name, 'phone' => $guardian->phone, 'username' => $guardian->phone ? null : $guardian->cnic, 'email' => null, 'password' => $password, 'user_type' => User::TYPE_PARENT, 'status' => User::STATUS_ACTIVE, 'must_change_password' => true]);
        $user->institution_id = $this->tenant->id();
        $user->created_by = $request->user()->id;
        $user->save();
        $guardian->forceFill(['user_id' => $user->id])->save();

        $logins = array_filter([$guardian->phone ? PhoneNumber::display($guardian->phone) : null, $guardian->cnic ? substr($guardian->cnic, 0, 5).'-'.substr($guardian->cnic, 5, 7).'-'.substr($guardian->cnic, 12) : null]);
        $request->session()->flash('credentials', ['name' => $guardian->name.' (parent)', 'login' => implode(' or CNIC ', $logins), 'password' => $password, 'default' => $picked['default'], 'url' => route('tenant.login', ['institution' => $this->tenant->require()->slug])]);
        $this->audit->log('parent_login_created', $user, "Parent portal login created for {$guardian->name}");
        $this->toast('Parent login created. It shows all of their children.');

        return back();
    }

    public function createStudentLogin(Request $request, Student $student): RedirectResponse
    {
        abort_if($student->user_id !== null, 422, 'This student already has a login.');
        $username = Str::lower(preg_replace('/[^A-Za-z0-9]/', '', $student->admission_no));
        if (User::query()->where('institution_id', $this->tenant->id())->where('username', $username)->exists()) {
            throw ValidationException::withMessages(['student' => "The username {$username} is already taken."]);
        }

        $picked = app(DefaultPassword::class)->pick($this->tenant->require(), null);
        $password = $picked['password'];
        $user = new User(['name' => $student->name, 'username' => $username, 'password' => $password, 'user_type' => User::TYPE_STUDENT, 'status' => User::STATUS_ACTIVE, 'must_change_password' => true]);
        $user->institution_id = $this->tenant->id();
        $user->created_by = $request->user()->id;
        $user->save();
        $student->forceFill(['user_id' => $user->id])->save();

        $request->session()->flash('credentials', ['name' => $student->name.' (student)', 'login' => $username, 'password' => $password, 'default' => $picked['default'], 'url' => route('tenant.login', ['institution' => $this->tenant->require()->slug])]);
        $this->toast('Student login created.');

        return back();
    }

    public function resetParentLogin(Request $request, Student $student, Guardian $guardian): RedirectResponse
    {
        $this->ensureLinked($student, $guardian);
        $user = $guardian->user_id ? User::query()->where('institution_id', $this->tenant->id())->whereKey($guardian->user_id)->first() : null;
        abort_if($user === null, 422, "{$guardian->name} has no parent login yet.");

        return $this->reset($request, $user, $guardian->name.' (parent)', PhoneNumber::display($user->phone) ?? $user->username);
    }

    public function resetStudentLogin(Request $request, Student $student): RedirectResponse
    {
        $user = $student->user_id ? User::query()->where('institution_id', $this->tenant->id())->whereKey($student->user_id)->first() : null;
        abort_if($user === null, 422, 'This student has no login yet.');

        return $this->reset($request, $user, $student->name.' (student)', $user->username);
    }

    private function reset(Request $request, User $user, string $label, ?string $login): RedirectResponse
    {
        UserController::guardReset($request->user(), $user);
        $picked = app(DefaultPassword::class)->pick($this->tenant->require(), null);
        UserController::applyReset($user, $picked['password']);
        $this->audit->log('password_reset_by_admin', $user, "Password reset for {$label}".($picked['default'] ? ' (school default password)' : ''));
        $request->session()->flash('credentials', ['name' => $label, 'login' => $login, 'password' => $picked['password'], 'default' => $picked['default'], 'url' => route('tenant.login', ['institution' => $this->tenant->require()->slug])]);
        $this->toast(($picked['default'] ? 'Password reset to the school’s default password.' : 'New temporary password set.').' They choose their own when they sign in.');

        return back();
    }

    private function ensureLinked(Student $student, Guardian $guardian): void
    {
        abort_unless($student->guardians()->whereKey($guardian->id)->exists(), 404);
    }
}
