<?php

namespace App\Models;

use App\Core\Audit\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One period of access. History is never edited: extensions add new rows.
 *
 * @property int $id
 * @property int $institution_id
 * @property int|null $plan_id
 * @property string $type
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property int $grace_days
 */
class Subscription extends Model
{
    use Auditable;

    public const TRIAL = 'trial';

    public const PAID = 'paid';

    public const MANUAL = 'manual';

    protected $fillable = ['institution_id', 'plan_id', 'type', 'starts_at', 'ends_at', 'grace_days', 'limits_snapshot', 'note', 'payment_id', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'limits_snapshot' => 'array'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
