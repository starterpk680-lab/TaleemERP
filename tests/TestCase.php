<?php

namespace Tests;

use App\Core\Permissions\PermissionSynchronizer;
use App\Core\Tenancy\TenantContext;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Modules\Platform\Services\InstitutionProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Roll back both connections (main + logs) after every test. */
    protected array $connectionsToTransact = ['mariadb', 'logs'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app(PermissionSynchronizer::class)->sync();
    }

    /** Fresh institution with main branch, default roles and an owner account. */
    protected function makeInstitution(string $name = 'Al-Noor School', ?string $slug = null): array
    {
        $slug ??= Str::slug($name).'-'.Str::lower(Str::random(4));

        $result = app(InstitutionProvisioner::class)->provision(
            ['name' => $name, 'slug' => $slug, 'phone' => '03001234567'],
            ['name' => 'Owner of '.$name, 'email' => "owner@{$slug}.test", 'password' => 'password'],
        );

        return [$result['institution'], $result['owner']];
    }

    /** Create a non-owner user in an institution, optionally with a role key. */
    protected function makeStaff(Institution $institution, ?string $roleKey = null, array $attributes = []): User
    {
        return app(TenantContext::class)->runAs($institution, function () use ($institution, $roleKey, $attributes) {
            $user = User::factory()->forInstitution($institution)->create($attributes);

            if ($roleKey) {
                $role = Role::query()->where('institution_id', $institution->id)->where('key', $roleKey)->firstOrFail();
                $user->roles()->attach($role);
            }

            $main = $institution->mainBranch();
            if ($main) {
                $user->branches()->attach($main);
            }

            return $user;
        });
    }

    protected function superAdmin(): User
    {
        return User::factory()->superAdmin()->create();
    }
}
