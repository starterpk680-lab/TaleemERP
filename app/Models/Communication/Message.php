<?php

namespace App\Models\Communication;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['queued' => 'Queued', 'sending' => 'Sending', 'sent' => 'Sent', 'delivered' => 'Delivered', 'failed' => 'Failed', 'expired' => 'Not sent: too late', 'manual' => 'Opened in WhatsApp'];

    protected $fillable = ['batch_id', 'provider_id', 'channel', 'to', 'recipient_type', 'recipient_id', 'recipient_name', 'student_id', 'body', 'segments', 'status', 'provider_message_id', 'error', 'attempts', 'sent_at', 'delivered_at', 'created_by'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'delivered_at' => 'datetime', 'next_try_at' => 'datetime', 'expires_at' => 'datetime', 'pushed_at' => 'datetime'];
    }

    /** Still worth sending (see SmsExpiry). */
    public function scopeNotExpired(Builder $q): void
    {
        $q->where(fn ($w) => $w->whereNull($q->qualifyColumn('expires_at'))->orWhere($q->qualifyColumn('expires_at'), '>', now()));
    }

    /**
     * This phone may have it now. After "no signal" only the phone that said so waits
     * (postponed_by). After "not confirmed" postponed_by is empty and every phone waits,
     * because the SMS may have left: comparing with NULL is never true in SQL.
     */
    public function scopeDueFor(Builder $q, int $phoneId): void
    {
        $q->where(fn ($w) => $w->whereNull('next_try_at')->orWhere('next_try_at', '<=', now())->orWhere('postponed_by', '!=', $phoneId));
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MessageBatch::class, 'batch_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(MessageProvider::class, 'provider_id');
    }
}
