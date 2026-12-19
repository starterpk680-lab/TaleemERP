<?php

namespace App\Models\Marketing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One email in a school's conversation: sent by us (out) or their reply (in). */
class MarketingMessage extends Model
{
    protected $hidden = ['track_token'];

    protected $fillable = ['prospect_id', 'direction', 'kind', 'subject', 'body', 'message_id', 'in_reply_to', 'status', 'error', 'send_after', 'sent_at', 'received_at', 'template_id', 'created_by'];

    protected function casts(): array
    {
        return ['send_after' => 'datetime', 'sent_at' => 'datetime', 'received_at' => 'datetime', 'opened_at' => 'datetime', 'last_opened_at' => 'datetime', 'clicked_at' => 'datetime', 'bounced_at' => 'datetime', 'open_count' => 'integer', 'click_count' => 'integer'];
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(MarketingProspect::class, 'prospect_id');
    }
}
