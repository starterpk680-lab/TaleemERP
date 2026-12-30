<?php

namespace App\Models\Fees;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Default fee of a class — only a starting point; each student's own fee profile wins. */
class ClassFeeDefault extends Model
{
    use BelongsToTenant;

    protected $fillable = ['session_id', 'class_id', 'fee_head_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
