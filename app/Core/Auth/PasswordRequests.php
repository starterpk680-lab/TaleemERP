<?php

namespace App\Core\Auth;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Tenant\UserController;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Communication\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

use function Illuminate\Support\defer;

/**
 * "Forgot password" for everybody, on the website and in the app.
 *
 *  - An account with an email gets a reset link there.
 *  - Everyone else (and people who typed a number or username, whose email may be an old one) is put
 *    on the school's list "Password requests", and those who may reset them get a notice.
 *  - The owner only gets the link: nobody in the school can reset the owner.
 *  - The answer is always the same and the work happens after it, so neither the words nor the time
 *    say whether a login exists.
 */
class PasswordRequests
{
    public const ANSWER = 'If this login exists, we have done one of two things: sent a link to its email, or told the school. The school will give you a new password.';

    /** The school is told again when nobody helped for this long. */
    public const REMIND_AFTER_HOURS = 12;

    /** Most notices per school and hour; the list still has everybody. */
    public const NOTICES_PER_HOUR = 20;

    /** @var array<int, list<int>> person => branches they may open */
    private array $reach = [];

    public function __construct(private AnySchoolSignIn $logins, private TenantContext $tenant, private NotificationService $notices, private AuditLogger $audit) {}

    /** @param  'website'|'app'  $via */
    public function ask(string $login, Request $request, string $via): string
    {
        $typedEmail = LoginName::parse($login)->kind === LoginName::EMAIL;
        $users = array_filter($this->logins->accounts($login, $via === 'website'), fn (User $u) => $u->isActive() && ! $u->institution?->isClosed());

        defer(function () use ($users, $typedEmail, $via) {
            foreach ($users as $user) {
                try {
                    if ($user->email) {
                        Password::sendResetLink(['email' => $user->email]);
                    }
                    if ($user->institution && ! $user->is_owner && ! $typedEmail) {
                        $this->tellSchool($user, $via);
                    }
                } catch (Throwable $e) {
                    Log::warning('Password request could not be handled: '.$e->getMessage());
                }
            }
        });

        return self::ANSWER;
    }

    /**
     * Open requests and locked accounts this person may help with, newest first. (In the school's context.)
     *
     * @return Collection<int, User>
     */
    public function openFor(User $actor): Collection
    {
        return User::query()->with('institution')->where('institution_id', $this->tenant->id())->where('status', User::STATUS_ACTIVE)->where('is_owner', false)->whereKeyNot($actor->id)
            ->where(fn ($q) => $q->whereNotNull('password_requested_at')->orWhereNotNull('locked_at'))
            ->orderByRaw('coalesce(password_requested_at, locked_at) desc')->limit(300)->get()
            ->filter(fn (User $u) => $this->mayHelp($actor, $u))->values();
    }

    /** Staff who may reset this person's password: the owner, and people with the permission in the same branch. */
    public function helpers(User $target): Collection
    {
        return User::query()->with('institution')->where('institution_id', $target->institution_id)->where('status', User::STATUS_ACTIVE)->whereKeyNot($target->id)
            ->whereIn('user_type', [User::TYPE_STAFF, User::TYPE_TEACHER])->get()
            ->filter(fn (User $u) => $this->mayHelp($u, $target))->values();
    }

    /** Signed in again, or got a new password: nothing left to do. */
    public static function close(User $user): void
    {
        if ($user->password_requested_at !== null) {
            DB::table('users')->where('id', $user->id)->update(['password_requested_at' => null]);
            $user->forceFill(['password_requested_at' => null])->syncOriginalAttribute('password_requested_at');
        }
    }

    private function mayHelp(User $actor, User $target): bool
    {
        if ($actor->is_owner) {
            return true;
        }
        if (! $actor->hasAnyPermission(['users.reset_password', 'users.edit'])) {
            return false;
        }
        $branches = $this->branchesOf($target);
        if ($branches !== [] && array_intersect($branches, $this->reach[$actor->id] ??= $actor->accessibleBranches()->pluck('id')->all()) === []) {
            return false;
        }
        try {
            UserController::guardReset($actor, $target);
        } catch (HttpException) {
            return false;
        }

        return true;
    }

    /** @return list<int> empty when it is not known */
    private function branchesOf(User $target): array
    {
        $students = Student::query()->withoutGlobalScope('branch');
        $ids = match ($target->user_type) {
            User::TYPE_STUDENT => $students->where('user_id', $target->id)->pluck('branch_id'),
            User::TYPE_PARENT => $students->whereHas('guardians', fn ($g) => $g->where('guardians.user_id', $target->id))->pluck('branch_id'),
            default => $target->branches()->pluck('branches.id'),
        };

        return $ids->unique()->map(fn ($i) => (int) $i)->values()->all();
    }

    private function tellSchool(User $user, string $via): void
    {
        // One statement decides, so ten taps on the button are one request.
        $new = DB::table('users')->where('id', $user->id)
            ->where(fn ($q) => $q->whereNull('password_requested_at')->orWhere('password_requested_at', '<', now()->subHours(self::REMIND_AFTER_HOURS)))
            ->update(['password_requested_at' => now()]);
        if ($new === 0) {
            return;
        }
        $school = $user->institution;
        $this->tenant->runAs($school, function () use ($user, $school, $via) {
            $this->audit->log('password_requested', $user, "{$user->name} asked for a new password ({$via})", institutionId: $school->id, userId: null);
            $helpers = $this->helpers($user)->pluck('id');
            if ($helpers->isNotEmpty() && RateLimiter::attempt("password-requests|{$school->id}", self::NOTICES_PER_HOUR, fn () => true, 3600)) {
                $this->notices->notify($helpers, 'security', "{$user->name} needs a new password", 'Tap to reset it. Give the new password only to this person.', "/app/{$school->slug}/users/password-requests");
            }
        });
    }

    /**
     * Whose parent this is, for the list.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, string> user id => "Ahmed (Class 3 – A), Sara"
     */
    public function childrenOf(Collection $users): array
    {
        return Guardian::query()->whereIn('user_id', $users->where('user_type', User::TYPE_PARENT)->pluck('id'))
            ->with(['students' => fn ($q) => $q->withoutGlobalScope('branch')->with(['currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name'])])->get()
            ->mapWithKeys(fn (Guardian $g) => [$g->user_id => $g->students->map(fn (Student $s) => $s->name.($s->currentEnrollment ? " ({$s->currentEnrollment->label()})" : ''))->implode(', ')])->all();
    }
}
