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

    /** Said no, or signed up: no first contact by any way. */
    public const DO_NOT_CONTACT = ['unsubscribed', 'not_interested', 'converted'];

    protected $fillable = ['school_name', 'contact_name', 'email', 'phone', 'sms_ok', 'city', 'status', 'notes'];

    protected function casts(): array
    {
        return ['last_contacted_at' => 'datetime', 'replied_at' => 'datetime', 'follow_up_at' => 'datetime', 'opened_at' => 'datetime', 'clicked_at' => 'datetime', 'followed_up' => 'boolean', 'sms_ok' => 'boolean', 'whatsapp' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $p) {
            $p->unsubscribe_token ??= Str::random(48);
        });
        static::saving(function (self $p) {
            $p->email = Str::lower(trim((string) $p->email)) ?: null;
            $p->sms_to = PhoneNumber::normalize($p->phone);
            if ($p->exists && $p->isDirty('sms_to')) {
                $p->whatsapp = null; // another number: not checked
            }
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
        return ! in_array($this->status, self::DO_NOT_CONTACT, true);
    }

    /** An SMS from our phone: only to who gave the number and agreed. */
    public function canSms(): bool
    {
        return $this->sms_to !== null && $this->sms_ok && $this->mayContact();
    }

    /**
     * The languages in which this school got something from us by [channel] (null = by any), or will.
     *
     * @return list<string>
     */
    public function got(?string $channel = null): array
    {
        $langs = $this->messages->where('direction', 'out')->whereNotIn('status', ['failed', 'cancelled'])
            ->when($channel, fn ($m) => $m->where('channel', $channel))->pluck('lang');

        return array_values(array_filter(['en', 'ur'], fn ($l) => $langs->contains($l) || $langs->contains('both')));
    }

    /**
     * The languages of a first message it may still get by [channel]: both while nothing was sent;
     * after that the other one, once, as long as it has not answered.
     *
     * @return list<string>
     */
    public function mayGet(string $channel): array
    {
        if (! ($channel === 'sms' ? $this->canSms() : $this->canEmail())) {
            return [];
        }
        $got = $this->got($channel);

        return match (true) {
            $this->status === 'new' => ['en', 'ur'],
            $this->status === 'contacted' && $got !== [] && $this->replied_at === null => array_values(array_diff(['en', 'ur'], $got)),
            default => [],
        };
    }
}
