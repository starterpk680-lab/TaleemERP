<?php

namespace App\Models\Hr;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    use BelongsToTenant;

    public const DEFAULTS = [
        ['name' => 'Casual leave', 'days_per_year' => 10, 'is_paid' => true],
        ['name' => 'Sick leave', 'days_per_year' => 8, 'is_paid' => true],
        ['name' => 'Unpaid leave', 'days_per_year' => 0, 'is_paid' => false],
    ];

    protected $fillable = ['name', 'days_per_year', 'is_paid', 'is_active'];

    protected function casts(): array
    {
        return ['is_paid' => 'boolean', 'is_active' => 'boolean'];
    }

    public static function ensureDefaults(): void
    {
        if (! static::query()->exists()) {
            foreach (self::DEFAULTS as $t) {
                static::query()->create($t);
            }
        }
    }
}
