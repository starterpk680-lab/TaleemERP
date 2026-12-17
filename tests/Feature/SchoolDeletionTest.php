<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Fees\FeeHead;
use App\Models\Institution;
use App\Models\InstitutionArchive;
use App\Models\StoredFile;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Platform\Archive\SchoolArchiver;
use App\Modules\Platform\Archive\SchoolClosure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Close → backup → delete permanently → restore: the school comes back exactly as it was. */
class SchoolDeletionTest extends TestCase
{
    private Institution $school;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($owner);
        $u = fn ($p) => "/app/al-noor/{$p}";
        $this->post($u('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($u('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        $this->get($u('fees/structure'))->assertOk();
        [$section, $session, $tuition] = app(TenantContext::class)->runAs($this->school, fn () => [
            SchoolClass::query()->withoutGlobalScope('branch')->firstOrFail()->sections()->first(),
            AcademicSession::query()->firstOrFail(),
            FeeHead::query()->where('code', 'TUITION')->value('id'),
        ]);
        foreach (['Ahmed Raza' => '35202-1111111-1', 'Sara Khan' => '35202-2222222-2'] as $name => $cnic) {
            $this->post($u('students'), [
                'name' => $name, 'gender' => 'male', 'date_of_birth' => '2017-05-14', 'admission_date' => '2026-04-05', 'session_id' => $session->id, 'section_id' => $section->id,
                'father' => ['name' => "Father of {$name}", 'phone' => '0300 1112233', 'cnic' => $cnic], 'mother' => ['name' => "Mother of {$name}"], 'address' => 'Lahore', 'city' => 'Lahore',
                'fees' => [['fee_head_id' => $tuition, 'amount' => 2500]], 'photo' => UploadedFile::fake()->image('p.jpg', 400, 500),
            ])->assertSessionHasNoErrors();
        }
        $this->app['auth']->forgetGuards();
    }

    /** Rows per school table right now (school tables and their linked tables). */
    private function snapshot(): array
    {
        $a = app(SchoolArchiver::class);
        $plan = $a->plan();
        $out = ['institutions' => DB::table('institutions')->where('id', $this->school->id)->count()];
        foreach ($plan['tenant'] as $t) {
            $out[$t] = DB::table($t)->where('institution_id', $this->school->id)->count();
        }
        $userIds = DB::table('users')->where('institution_id', $this->school->id)->pluck('id');
        $out['role_user'] = DB::table('role_user')->whereIn('user_id', $userIds)->count();
        $out['guardian_student'] = DB::table('guardian_student')->whereIn('student_id', DB::table('students')->where('institution_id', $this->school->id)->pluck('id'))->count();
        $out['fee_invoice_items'] = DB::table('fee_invoice_items')->whereIn('invoice_id', DB::table('fee_invoices')->where('institution_id', $this->school->id)->pluck('id'))->count();

        return array_filter($out);
    }

    public function test_a_deleted_school_comes_back_exactly_as_it_was(): void
    {
        [$other] = $this->makeInstitution('Other School', 'other');
        $otherUsers = DB::table('users')->where('institution_id', $other->id)->count();
        $before = $this->snapshot();
        $this->assertGreaterThan(15, count($before));
        $photo = DB::table('files')->where('institution_id', $this->school->id)->first();
        $this->assertNotNull($photo);
        $bytes = Storage::disk($photo->disk)->get($photo->path);
        $passwordHash = DB::table('users')->where('id', $this->school->owner_user_id)->value('password');
        $admin = $this->superAdmin();

        // 1. Close: nobody gets in; a backup is made at once.
        $this->actingAs($admin)->post("/admin/institutions/{$this->school->id}/close", ['reason' => 'Stopped paying', 'confirm' => 'Al-Noor School'])->assertSessionHasNoErrors();
        $this->school->refresh();
        $this->assertTrue($this->school->isClosed());
        $this->assertTrue($this->school->purge_after->between(now()->addDays(89), now()->addDays(91)));
        $closedBackup = InstitutionArchive::query()->where('kind', 'closed')->firstOrFail();
        $this->assertSame('ready', $closedBackup->status);
        $this->assertTrue($closedBackup->encrypted);
        $this->app['auth']->forgetGuards();
        $this->get('/app/al-noor/login')->assertStatus(410);
        $this->post('/login', ['login' => DB::table('users')->where('id', $this->school->owner_user_id)->value('email'), 'password' => 'password'])->assertSessionHasErrors('login');
        $this->assertGuest();

        // 2. Reopen works in one click while closed.
        $this->actingAs($admin)->post("/admin/institutions/{$this->school->id}/reopen")->assertSessionHasNoErrors();
        $this->assertSame('active', $this->school->fresh()->status);

        // 3. Delete permanently: a fresh backup is checked first, then everything goes.
        $this->actingAs($admin)->post("/admin/institutions/{$this->school->id}/delete", ['confirm' => 'Al-Noor School'])->assertSessionHasNoErrors();
        $this->assertNull(Institution::withTrashed()->find($this->school->id));
        foreach (array_keys($before) as $t) {
            $this->assertSame(0, $t === 'institutions' ? DB::table($t)->where('id', $this->school->id)->count() : ($this->snapshotTable($t)), "{$t} still has rows");
        }
        $this->assertFalse(Storage::disk($photo->disk)->exists($photo->path));
        $this->assertSame($otherUsers, DB::table('users')->where('institution_id', $other->id)->count()); // other schools untouched
        $backup = InstitutionArchive::query()->where('kind', 'deleted')->firstOrFail();
        $this->assertSame('ready', $backup->status);
        $this->assertSame(2, $backup->stats['students']);

        // 4. Restore from the backup page: everything is back, the same password works.
        $this->actingAs($admin)->get('/admin/school-backups')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/school-backups/index')->has('archives', 2));
        $this->actingAs($admin)->postJson("/admin/school-backups/{$backup->id}/check")->assertOk()->assertJsonPath('problems', []);
        $this->actingAs($admin)->post("/admin/school-backups/{$backup->id}/restore", ['confirm' => 'Al-Noor School'])->assertSessionHasNoErrors();
        $this->assertSame('done', $backup->fresh()->restore_status);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame($passwordHash, DB::table('users')->where('id', $this->school->owner_user_id)->value('password'));
        $this->assertSame($bytes, Storage::disk($photo->disk)->get($photo->path));
        $this->assertSame('active', Institution::query()->find($this->school->id)->status);
        $this->app['auth']->forgetGuards();
        $email = DB::table('users')->where('id', $this->school->owner_user_id)->value('email');
        $this->post('/login', ['login' => $email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticated();
        $this->get('/app/al-noor/students')->assertOk()->assertInertia(fn (Assert $p) => $p->where('items.total', 2));

        // A second restore of the same backup is refused (the school exists again).
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->postJson("/admin/school-backups/{$backup->id}/check")->assertOk()->assertJsonPath('problems.0', fn ($m) => str_contains($m, 'still exists'));
        Storage::disk($photo->disk)->delete($photo->path);
    }

    public function test_erase_on_request_keeps_no_backup(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post("/admin/institutions/{$this->school->id}/delete", ['confirm' => 'Al-Noor School', 'erase' => true])->assertSessionHasErrors('erase_confirm');
        $this->actingAs($admin)->post("/admin/institutions/{$this->school->id}/delete", ['confirm' => 'Al-Noor School', 'erase' => true, 'erase_confirm' => 'ERASE'])->assertSessionHasNoErrors();
        $this->assertNull(Institution::withTrashed()->find($this->school->id));
        $this->assertSame(0, InstitutionArchive::query()->count());
        $this->assertSame(0, Student::query()->withoutGlobalScopes()->where('institution_id', $this->school->id)->count());
        $this->assertSame(0, StoredFile::query()->withoutGlobalScopes()->where('institution_id', $this->school->id)->count());
    }

    public function test_school_name_must_be_typed_and_the_90_day_purge_runs_itself(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post("/admin/institutions/{$this->school->id}/close", ['reason' => 'x', 'confirm' => 'Wrong name'])->assertSessionHasErrors('confirm');
        $this->assertSame('active', $this->school->fresh()->status);
        // Only super admins.
        $owner = User::query()->find($this->school->owner_user_id);
        $this->assertContains($this->actingAs($owner)->post("/admin/institutions/{$this->school->id}/close", ['reason' => 'x', 'confirm' => 'Al-Noor School'])->status(), [403, 404]);

        $this->actingAs($admin)->post("/admin/institutions/{$this->school->id}/close", ['reason' => 'Left', 'confirm' => 'Al-Noor School'])->assertSessionHasNoErrors();
        $this->assertSame(0, SchoolClosure::purgeDue()); // not yet
        $this->travel(91)->days();
        $this->assertSame(1, SchoolClosure::purgeDue());
        $this->assertNull(Institution::withTrashed()->find($this->school->id));
        $this->assertSame(1, InstitutionArchive::query()->where('kind', 'deleted')->where('status', 'ready')->count());
    }

    private function snapshotTable(string $t): int
    {
        return match ($t) {
            'role_user' => DB::table('role_user')->whereNotIn('user_id', DB::table('users')->select('id'))->count(),
            'guardian_student' => DB::table('guardian_student')->whereNotIn('student_id', DB::table('students')->select('id'))->count(),
            'fee_invoice_items' => DB::table('fee_invoice_items')->whereNotIn('invoice_id', DB::table('fee_invoices')->select('id'))->count(),
            default => DB::table($t)->where('institution_id', $this->school->id)->count(),
        };
    }
}
