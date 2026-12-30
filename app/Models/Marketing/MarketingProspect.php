<?php

namespace App\Models\Marketing;

use App\Core\Phone\PhoneNumber;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A school we introduce TaleemERP to (Super Admin → Marketing). */
class MarketingProspect extends Model
{
    public const STATUSES = [
        'new' => 'Not contacted',
        'queued' => 'Waiting to send',
        'contacted' => 'Contacted',
        'replied' => 'Replied',
        'interested' => 'Interested',
        'not_interested' => 'Not interested',
        'converted' => 'Signed up',
        'unsubscribed' => 'Unsubscribed',
        'bounced' => 'Email bounced',
    ];

    /** Never emailed automatically again. */
    public const DO_NOT_EMAIL = ['unsubscribed', 'bounced', 'not_interested', 'converted'];

    protected $fillable = ['school_name', 'contact_name', 'email', 'phone', 'sms_ok', 'city', 'status', 'notes'];

    protected function casts(): array
    {
        return ['last_contacted_at' => 'datetime', 'replied_at' => 'datetime', 'follow_up_at' => 'datetime', 'opened_at' => 'datetime', 'clicked_at' => 'datetime', 'followed_up' => 'boolean', 'sms_ok' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $p) {
            $p->unsubscribe_token ??= Str::random(48);
        });
        static::saving(function (self $p) {
            $p->email = Str::lower(trim((string) $p->email)) ?: null;
            $p->sms_to = PhoneNumber::normalize($p->phone);
        });
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MarketingMessage::class, 'prospect_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canEmail(): bool
    {
        return filled($this->email) && ! in_array($this->status, self::DO_NOT_EMAIL, true);
    }

    /** Any message at all: not after a no. A bounced email says nothing about the phone. */
    public function mayContact(): bool
    {
        return ! in_array($this->status, ['unsubscribed', 'not_interested', 'converted'], true);
    }

    /** An SMS from our phone: only to who gave the number and agreed. */
    public function canSms(): bool
    {
        return $this->sms_to !== null && $this->sms_ok && $this->mayContact();
    }
}
