<?php

namespace App\Models\Accounts;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class IncomeCategory extends Model
{
    use BelongsToTenant;

    protected $table = 'income_categories';

    protected $fillable = ['name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
