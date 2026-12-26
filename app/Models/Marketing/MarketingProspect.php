<?php

namespace App\Models\Marketing;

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
        'contacted' => 'Emailed',
        'replied' => 'Replied',
        'interested' => 'Interested',
        'not_interested' => 'Not interested',
        'converted' => 'Signed up',
        'unsubscribed' => 'Unsubscribed',
        'bounced' => 'Email bounced',
    ];

    /** Never emailed automatically again. */
    public const DO_NOT_EMAIL = ['unsubscribed', 'bounced', 'not_interested', 'converted'];

    protected $fillable = ['school_name', 'contact_name', 'email', 'phone', 'city', 'status', 'notes'];

    protected function casts(): array
    {
        return ['last_contacted_at' => 'datetime', 'replied_at' => 'datetime', 'follow_up_at' => 'datetime', 'opened_at' => 'datetime', 'clicked_at' => 'datetime', 'followed_up' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $p) {
            $p->email = Str::lower(trim($p->email));
            $p->unsubscribe_token ??= Str::random(48);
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
        return ! in_array($this->status, self::DO_NOT_EMAIL, true);
    }
}
