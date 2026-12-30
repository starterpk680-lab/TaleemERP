<?php

namespace App\Models\Hr;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class SalaryComponent extends Model
{
    use BelongsToTenant;

    public const DEFAULTS = [
        ['name' => 'House rent allowance', 'type' => 'earning', 'calc' => 'percent', 'default_value' => 0],
        ['name' => 'Conveyance allowance', 'type' => 'earning', 'calc' => 'fixed', 'default_value' => 0],
        ['name' => 'Medical allowance', 'type' => 'earning', 'calc' => 'fixed', 'default_value' => 0],
        ['name' => 'EOBI (employee share)', 'type' => 'deduction', 'calc' => 'fixed', 'default_value' => 0],
        ['name' => 'Provident fund', 'type' => 'deduction', 'calc' => 'percent', 'default_value' => 0],
        ['name' => 'Income tax', 'type' => 'deduction', 'calc' => 'fixed', 'default_value' => 0],
    ];

    protected $fillable = ['name', 'type', 'calc', 'default_value', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['default_value' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public static function ensureDefaults(): void
    {
        if (static::query()->exists()) {
            return;
        }
        foreach (self::DEFAULTS as $i => $c) {
            static::query()->create([...$c, 'sort_order' => $i]);
        }
    }

    /** Rupee amount for an employee value (Rs, or % of basic). */
    public function amountFor(float $value, float $basic): float
    {
        return round($this->calc === 'percent' ? $basic * $value / 100 : $value, 2);
    }
}
