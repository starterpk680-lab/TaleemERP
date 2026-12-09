<?php

namespace App\Modules\Platform\Services;

use App\Core\Audit\AuditLogger;
use App\Core\Permissions\RoleTemplates;
use App\Core\Phone\PhoneNumber;
use App\Core\Subscription\SubscriptionService;
use App\Core\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a ready-to-use institution: record, main branch, default roles and
 * the owner account. Used by the approval workflow (Phase 2) and seeders.
 */
class InstitutionProvisioner
{
    public function __construct(private TenantContext $tenant, private AuditLogger $audit, private SubscriptionService $subscriptions) {}

    /**
     * @param  array{name: string, slug: string, type?: string, email?: ?string, phone?: ?string, city?: ?string, address?: ?string}  $institutionData
     * @param  array{name: string, email: string, phone?: ?string, password?: ?string}  $ownerData
     * @return array{institution: Institution, owner: User, password: ?string}
     */
    public function provision(array $institutionData, array $ownerData, ?Plan $plan = null, ?int $trialDays = null, ?User $by = null): array
    {
        $plan ??= Plan::query()->active()->orderByDesc('is_featured')->orderBy('sort_order')->first();

        return DB::transaction(function () use ($institutionData, $ownerData, $plan, $trialDays, $by) {
            $institution = Institution::query()->create([
                'name' => $institutionData['name'],
                'slug' => $institutionData['slug'],
                'type' => $institutionData['type'] ?? 'school',
                'email' => $institutionData['email'] ?? null,
                'phone' => PhoneNumber::normalize($institutionData['phone'] ?? null),
                'city' => $institutionData['city'] ?? null,
                'address' => $institutionData['address'] ?? null,
                'status' => Institution::STATUS_ACTIVE,
            ]);

            $generated = null;
            $password = $ownerData['password'] ?? null;
            if ($password === null) {
                $generated = $password = Str::password(12, symbols: false);
            }

            $owner = $this->tenant->runAs($institution, function () use ($institution, $ownerData, $password, $generated) {
                Branch::query()->create([
                    'name' => 'Main Campus',
                    'code' => 'MAIN',
                    'phone' => $institution->phone,
                    'address' => $institution->address,
                    'is_main' => true,
                    'status' => 'active',
                ]);

                $this->createDefaultRoles($institution);

                $owner = new User([
                    'name' => $ownerData['name'],
                    'email' => strtolower($ownerData['email']),
                    'phone' => PhoneNumber::normalize($ownerData['phone'] ?? null),
                    'password' => $password,
                    'user_type' => User::TYPE_STAFF,
                    'status' => User::STATUS_ACTIVE,
                    'must_change_password' => $generated !== null,
                ]);
                $owner->institution_id = $institution->id;
                $owner->is_owner = true;
                $owner->save();

                return $owner;
            });

            $institution->forceFill(['owner_user_id' => $owner->id, 'plan_id' => $plan?->id])->save();

            // Access starts with a free trial — only ever created on approval.
            $plan
                ? $this->subscriptions->startTrial($institution, $plan, $trialDays, $by)
                : $this->subscriptions->extend($institution, $trialDays ?? (int) config('taleem.subscription.trial_days', 7), null, Subscription::TRIAL, 'Free trial started on approval', $by);

            $this->audit->log('provisioned', $institution, "Institution {$institution->name} created", institutionId: $institution->id);

            return ['institution' => $institution, 'owner' => $owner, 'password' => $generated];
        });
    }

    public function createDefaultRoles(Institution $institution): void
    {
        $permissionIds = Permission::query()->where('scope', 'tenant')->pluck('id', 'name');

        foreach (RoleTemplates::all() as $key => $template) {
            $role = Role::query()->firstOrCreate(
                ['institution_id' => $institution->id, 'key' => $key],
                ['name' => $template['name'], 'description' => $template['description'], 'is_system' => true],
            );

            $ids = collect($template['permissions'])->unique()->map(fn ($name) => $permissionIds[$name] ?? null)->filter()->values();
            $role->permissions()->sync($ids);
        }
    }
}
