<?php

namespace App\Models\Communication;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** One daily self-test: a wake-up without an SMS, and when the phone answered it. */
class SmsPhoneCheck extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['sms_phone_id', 'day', 'sent_at', 'answered_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'answered_at' => 'datetime'];
    }
}
