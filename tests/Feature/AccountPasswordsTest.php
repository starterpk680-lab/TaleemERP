<?php

namespace Tests\Feature;

use App\Core\Auth\DefaultPassword;
use App\Core\Settings\InstitutionSettings;
use App\Core\Settings\PlatformSettings;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** School default password, principal resets, and email confirmation only for owners. */
class AccountPasswordsTest extends TestCase
{
    private Institution $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
    }

    public function test_default_password_is_encrypted_used_for_new_and_reset_logins_and_never_leaks(): void
    {
        $this->actingAs($this->owner);
        $this->put($this->url('users/default-password'), ['password' => 'short'])->assertSessionHasErrors('password');
        $this->put($this->url('users/default-password'), ['password' => 'Noor@2026'])->assertSessionHasNoErrors();

        $raw = (string) DB::table('institutions')->where('id', $this->school->id)->value('settings');
        $this->assertStringNotContainsString('Noor@2026', $raw);
        $this->get($this->url('users'))->assertInertia(fn (Assert $p) => $p->where('defaultPassword.value', 'Noor@2026')->where('can.reset', true));
        $this->get($this->url('settings'))->assertInertia(fn (Assert $p) => $p->missing('settings.secrets'));
        $this->assertFalse(AuditLog::query()->withoutGlobalScopes()->get()->contains(fn ($l) => str_contains(json_encode([$l->old_values, $l->new_values, $l->description]), 'Noor@2026')));
        // An ordinary settings save keeps the secret and logs nothing of it.
        $this->put($this->url('settings/receipts'), app(InstitutionSettings::class)->all($this->school->fresh())['receipts'])->assertSessionHasNoErrors();
        $this->assertSame('Noor@2026', app(DefaultPassword::class)->get($this->school->fresh()));
        $this->assertFalse(AuditLog::query()->withoutGlobalScopes()->get()->contains(fn ($l) => str_contains(json_encode([$l->old_values, $l->new_values]), 'secrets')));

        // New staff account without a typed password gets the default, already confirmed.
        $this->post($this->url('users'), ['name' => 'Sana Malik', 'email' => 'sana@school.test', 'user_type' => 'teacher', 'roles' => [], 'branches' => [$this->school->mainBranch()->id]])->assertSessionHasNoErrors()
            ->assertSessionHas('credentials', fn ($c) => $c['password'] === 'Noor@2026' && $c['default'] === true);
        $sana = User::query()->where('email', 'sana@school.test')->firstOrFail();
        $this->assertNotNull($sana->email_verified_at);
        $this->assertTrue($sana->must_change_password);

        // Removing it goes back to random passwords.
        $this->put($this->url('users/default-password'), ['password' => ''])->assertSessionHasNoErrors();
        $this->post($this->url("users/{$sana->id}/password"))->assertSessionHas('credentials', fn ($c) => $c['password'] !== 'Noor@2026' && $c['default'] === false);
    }

    public function test_principal_resets_staff_but_never_the_owner_or_a_more_powerful_account(): void
    {
        $this->actingAs($this->owner)->put($this->url('users/default-password'), ['password' => 'Noor@2026']);
        $principal = $this->makeStaff($this->school, 'principal');
        $teacher = $this->makeStaff($this->school, 'teacher');
        $teacher->createToken('phone');

        $this->app['auth']->forgetGuards();
        $this->actingAs($principal);
        $this->get($this->url('users'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('can.reset', true)->where('can.edit', false));
        $this->post($this->url("users/{$teacher->id}/password"))->assertSessionHas('credentials', fn ($c) => $c['default']);
        $teacher->refresh();
        $this->assertTrue(Hash::check('Noor@2026', $teacher->password));
        $this->assertTrue($teacher->must_change_password);
        $this->assertSame(0, $teacher->tokens()->count());
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('action', 'password_reset_by_admin')->count());

        $this->post($this->url("users/{$this->owner->id}/password"))->assertForbidden();
        $this->post($this->url('users/default-password'))->assertSessionHasNoErrors(); // principals manage the default too

        // Accountants and HR have permissions principals lack, but nothing over accounts: allowed.
        $accountant = $this->makeStaff($this->school, 'accountant');
        $this->post($this->url("users/{$accountant->id}/password"))->assertSessionHas('credentials');
        // Someone who can manage user permissions (principals cannot): only the owner may reset it.
        $admin = $this->makeStaff($this->school, 'vice_principal');
        $roleId = DB::table('roles')->insertGetId(['institution_id' => $this->school->id, 'key' => 'user_admin', 'name' => 'User admin', 'is_system' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => Permission::query()->where('name', 'users.permissions')->value('id')]);
        DB::table('role_user')->insert(['role_id' => $roleId, 'user_id' => $admin->id]);
        $this->post($this->url("users/{$admin->id}/password"))->assertForbidden();

        // Teachers cannot reset.
        $this->app['auth']->forgetGuards();
        $other = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($other)->post($this->url("users/{$principal->id}/password"))->assertForbidden();
    }

    public function test_only_school_owners_must_confirm_their_email(): void
    {
        app(PlatformSettings::class)->set('auth.require_email_verification', true);
        $staff = $this->makeStaff($this->school, 'principal', ['email_verified_at' => null]);
        $this->owner->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($staff)->get($this->url('dashboard'))->assertOk();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner->fresh())->get($this->url('dashboard'))->assertRedirect(route('verification.notice'));

        app(PlatformSettings::class)->set('auth.require_email_verification', false);
        $this->actingAs($this->owner->fresh())->get($this->url('dashboard'))->assertOk();
    }

    private function url(string $p): string
    {
        return "/app/{$this->school->slug}/{$p}";
    }
}
