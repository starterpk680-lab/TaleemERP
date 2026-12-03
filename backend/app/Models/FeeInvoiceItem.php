<?php

namespace App\Models;

use App\Models\Concerns\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

class FeeInvoiceItem extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'invoice_id', 'title', 'amount'];
}
