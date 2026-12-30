<?php

namespace App\Models\Marketing;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message in a school's conversation: sent by us (out) or their reply (in).
 * lang: en | ur | both. channel: email | sms (sent by our phone) | sms_app, whatsapp (opened there, sent by hand; status `manual`).
 */
class MarketingMessage extends Model
{
    protected $hidden = ['track_token'];

    protected $fillable = ['prospect_id', 'direction', 'kind', 'channel', 'lang', 'subject', 'body', 'message_id', 'in_reply_to', 'status', 'error', 'send_after', 'sent_at', 'received_at', 'template_id', 'created_by'];

    protected function casts(): array
    {
        return ['send_after' => 'datetime', 'sent_at' => 'datetime', 'received_at' => 'datetime', 'opened_at' => 'datetime', 'last_opened_at' => 'datetime', 'clicked_at' => 'datetime', 'bounced_at' => 'datetime', 'open_count' => 'integer', 'click_count' => 'integer'];
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(MarketingProspect::class, 'prospect_id');
    }
}
