<?php

namespace App\Modules\Students;

use App\Models\Fees\ClassFeeDefault;
use App\Models\Fees\FeeHead;
use App\Models\Fees\StudentFeeHistory;
use App\Models\Fees\StudentFeeProfile;
use App\Models\Students\Student;
use App\Models\User;

/** Each student's own fees: class defaults are only the starting point. */
class FeeProfileService
{
    /** Class defaults for a session as [fee_head_id => amount]. @return array<int, float> */
    public function classDefaults(int $sessionId, int $classId): array
    {
        return ClassFeeDefault::query()->where('session_id', $sessionId)->where('class_id', $classId)->pluck('amount', 'fee_head_id')->map(fn ($a) => (float) $a)->all();
    }

    /**
     * Set (create or change) a student's fee for one head and record history.
     *
     * @param  array{fee_head_id: int, amount: float|int|string, discount_type?: string, discount_value?: float|int|string|null, discount_reason?: string|null, effective_from?: string|null}  $row
     */
    public function set(Student $student, array $row, string $reason, ?User $by): StudentFeeProfile
    {
        $profile = StudentFeeProfile::query()->firstOrNew(['student_id' => $student->id, 'fee_head_id' => $row['fee_head_id']]);
        $oldAmount = $profile->exists ? (float) $profile->amount : null;
        $oldDiscount = $profile->exists ? $profile->discountLabel() : null;

        $profile->fill([
            'amount' => round((float) $row['amount'], 2),
            'discount_type' => $row['discount_type'] ?? 'none',
            'discount_value' => ($row['discount_type'] ?? 'none') === 'none' ? 0 : round((float) ($row['discount_value'] ?? 0), 2),
            'discount_reason' => ($row['discount_type'] ?? 'none') === 'none' ? null : ($row['discount_reason'] ?? null),
            'is_active' => true,
            'effective_from' => $row['effective_from'] ?? now()->toDateString(),
        ]);

        if ($profile->exists && ! $profile->isDirty(['amount', 'discount_type', 'discount_value'])) {
            $profile->save(); // only reason/date changed

            return $profile;
        }
        $profile->save();

        StudentFeeHistory::query()->create([
            'student_id' => $student->id, 'fee_head_id' => $profile->fee_head_id,
            'old_amount' => $oldAmount, 'new_amount' => $profile->amount,
            'old_discount' => $oldDiscount, 'new_discount' => $profile->discountLabel(),
            'effective_from' => $profile->effective_from, 'reason' => $reason, 'changed_by' => $by?->id,
        ]);

        return $profile;
    }

    /** Stop charging a head for this student (history kept). */
    public function remove(StudentFeeProfile $profile, string $reason, ?User $by): void
    {
        StudentFeeHistory::query()->create([
            'student_id' => $profile->student_id, 'fee_head_id' => $profile->fee_head_id, 'old_amount' => $profile->amount, 'new_amount' => 0,
            'old_discount' => $profile->discountLabel(), 'new_discount' => null, 'effective_from' => now()->toDateString(), 'reason' => $reason, 'changed_by' => $by?->id,
        ]);
        $profile->delete();
    }

    /** @return list<array<string, mixed>> */
    public function heads(): array
    {
        FeeHead::ensureDefaults();

        return FeeHead::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'code', 'frequency'])->toArray();
    }
}
