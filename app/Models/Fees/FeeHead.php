<?php

namespace App\Models\Fees;

use App\Core\Audit\Auditable;
use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class FeeHead extends Model
{
    use Auditable, BelongsToTenant;

    public const FREQUENCIES = ['monthly' => 'Monthly', 'one_time' => 'One time (e.g. admission)', 'per_exam' => 'Per exam', 'ad_hoc' => 'When needed'];

    /** Created for every institution the first time fees are set up. */
    public const DEFAULTS = [
        ['name' => 'Tuition fee', 'code' => 'TUITION', 'frequency' => 'monthly'],
        ['name' => 'Admission fee', 'code' => 'ADMISSION', 'frequency' => 'one_time'],
        ['name' => 'Examination fee', 'code' => 'EXAM', 'frequency' => 'per_exam'],
        ['name' => 'Annual charges', 'code' => 'ANNUAL', 'frequency' => 'one_time'],
    ];

    protected $fillable = ['name', 'code', 'frequency', 'is_refundable', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_refundable' => 'boolean', 'is_active' => 'boolean'];
    }

    public static function ensureDefaults(): void
    {
        if (static::query()->exists()) {
            return;
        }
        foreach (self::DEFAULTS as $i => $head) {
            static::query()->create([...$head, 'sort_order' => $i]);
        }
    }
}
