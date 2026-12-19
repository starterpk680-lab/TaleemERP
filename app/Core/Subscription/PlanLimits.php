<?php

namespace App\Core\Subscription;

use App\Core\Files\FileStorage;
use App\Core\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Enforces plan limits (students, staff, branches, storage). */
class PlanLimits
{
    public function __construct(private TenantContext $tenant) {}

    /** @return array<string, array{used: int, limit: int|null}> */
    public function usage(Institution $institution): array
    {
        $plan = $institution->plan;

        $branches = $this->tenant->bypass(fn () => Branch::query()->where('institution_id', $institution->id)->count());
        $staff = User::query()->where('institution_id', $institution->id)->whereNotIn('user_type', [User::TYPE_STUDENT, User::TYPE_PARENT])->count();
        // Students who take a place: active or temporarily inactive (not withdrawn, transferred out or graduated).
        $students = Schema::hasTable('students')
            ? $this->tenant->bypass(fn () => DB::table('students')->where('institution_id', $institution->id)->whereNull('deleted_at')->whereIn('status', ['active', 'inactive'])->count())
            : 0;
        $storageMb = (int) ceil(app(FileStorage::class)->usageBytes($institution->id) / 1048576);

        return [
            'students' => ['used' => $students, 'limit' => $plan?->max_students],
            'staff' => ['used' => $staff, 'limit' => $plan?->max_staff],
            'branches' => ['used' => $branches, 'limit' => $plan?->max_branches],
            'storage_mb' => ['used' => $storageMb, 'limit' => $plan?->storage_mb],
        ];
    }

    /** Refuse an upload that would go over the plan's storage. */
    public function assertCanStore(Institution $institution, int $bytes, string $field = 'attachment'): void
    {
        $usage = $this->usage($institution)['storage_mb'];
        if ($usage['limit'] !== null && $usage['limit'] < $usage['used'] + $bytes / 1048576) {
            throw ValidationException::withMessages([$field => 'Your plan’s storage is full. Remove old files or contact TaleemERP to upgrade.']);
        }
    }

    public function assertCanAdd(Institution $institution, string $resource, int $count = 1): void
    {
        $usage = $this->usage($institution)[$resource] ?? null;

        if ($usage === null || $usage['limit'] === null) {
            return;
        }

        if ($usage['limit'] < $usage['used'] + $count) {
            $labels = ['students' => 'students', 'staff' => 'staff accounts', 'branches' => 'branches', 'storage_mb' => 'MB of storage'];
            throw ValidationException::withMessages([
                $resource => "This plan allows up to {$usage['limit']} {$labels[$resource]}. Please upgrade the plan to add more.",
            ]);
        }
    }
}
