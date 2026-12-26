<?php

namespace App\Modules\Communication;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Jobs\SendMessages;
use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use App\Models\Communication\MessageProvider;
use App\Models\User;
use App\Modules\Communication\Drivers\AndroidGatewayDriver;
use App\Modules\Communication\Drivers\HttpSmsDriver;
use App\Modules\Communication\Drivers\MessageDriver;
use App\Modules\Communication\Drivers\TaleemPhoneDriver;
use App\Modules\Communication\Drivers\WhatsAppCloudDriver;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Queues, sends and tracks SMS (and click-to-send WhatsApp) messages. */
class MessagingService
{
    /** GSM 03.38 basic + extension characters (anything else forces Unicode / 70-char parts). */
    private const GSM = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞ\x1bÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà^{}\\[~]|€";

    public function __construct(private TenantContext $tenant, private BranchContext $branch) {}

    public static function driver(MessageProvider $p): MessageDriver
    {
        $config = $p->config ?? [];

        return match ($p->driver) {
            'http' => new HttpSmsDriver($config),
            'android_gateway' => new AndroidGatewayDriver($config),
            'taleem_phone' => new TaleemPhoneDriver($p),
            default => new WhatsAppCloudDriver($config),
        };
    }

    public function activeSms(): ?MessageProvider
    {
        return MessageProvider::query()->where('is_active', true)->whereIn('driver', ['http', 'android_gateway', 'taleem_phone'])->latest('id')->first();
    }

    /** Number of SMS parts the gateway will bill. */
    public static function segments(string $body): int
    {
        $len = mb_strlen($body);
        if ($len === 0) {
            return 0;
        }
        $gsm = true;
        $units = 0;
        foreach (mb_str_split($body) as $ch) {
            if (! str_contains(self::GSM, $ch)) {
                $gsm = false;
                break;
            }
            $units += str_contains('^{}\\[~]|€', $ch) ? 2 : 1;
        }
        if ($gsm) {
            return $units <= 160 ? 1 : (int) ceil($units / 153);
        }

        return $len <= 70 ? 1 : (int) ceil($len / 67);
    }

    /** Replace {placeholders}; unknown ones are left visible so the sender notices. */
    public static function render(string $template, array $vars): string
    {
        $map = [];
        foreach ($vars as $k => $v) {
            $map['{'.$k.'}'] = (string) $v;
        }

        return trim(preg_replace('/[ \t]{2,}/', ' ', strtr($template, $map)) ?? '');
    }

    /**
     * Queue messages. Each recipient: to (any PK format), name, type, id, student_id, body.
     *
     * @param  list<array{to: string, name?: string|null, type?: string|null, id?: int|null, student_id?: int|null, body: string}>  $recipients
     */
    public function queue(string $title, string $channel, array $recipients, ?User $by, string $source = 'bulk', ?array $audience = null): MessageBatch
    {
        $provider = null;
        if ($channel === 'sms') {
            $provider = $this->activeSms();
            if (! $provider) {
                throw ValidationException::withMessages(['channel' => 'No SMS gateway is set up. Add one in Communication → SMS settings.']);
            }
        }
        $rows = [];
        foreach ($recipients as $r) {
            $to = PhoneNumber::normalize($r['to'] ?? null);
            $body = trim((string) ($r['body'] ?? ''));
            if (! $to || $body === '') {
                continue;
            }
            $rows[] = ['to' => $to, 'recipient_name' => isset($r['name']) ? mb_substr((string) $r['name'], 0, 150) : null, 'recipient_type' => $r['type'] ?? null, 'recipient_id' => $r['id'] ?? null, 'student_id' => $r['student_id'] ?? null, 'body' => mb_substr($body, 0, 1000)];
        }
        if (! $rows) {
            throw ValidationException::withMessages(['recipients' => 'None of the recipients has a valid mobile number.']);
        }

        $batch = DB::transaction(function () use ($title, $channel, $rows, $by, $source, $audience, $provider) {
            $segments = array_sum(array_map(fn ($r) => self::segments($r['body']), $rows));
            $batch = MessageBatch::query()->create([
                'branch_id' => $this->branch->id(), 'title' => mb_substr($title, 0, 150), 'channel' => $channel, 'source' => $source, 'audience' => $audience,
                'total' => count($rows), 'segments' => $segments, 'estimated_cost' => round($segments * (float) ($provider?->cost_per_sms ?? 0), 2),
                'status' => 'queued', 'created_by' => $by?->id,
            ]);
            $now = now();
            $expires = $channel === 'sms' ? SmsExpiry::at($source, $provider, count($rows), $segments) : null;
            foreach (array_chunk($rows, 200) as $chunk) {
                Message::query()->insert(array_map(fn ($r) => $r + [
                    'institution_id' => $this->tenant->id(), 'batch_id' => $batch->id, 'provider_id' => $provider?->id, 'channel' => $channel,
                    'segments' => self::segments($r['body']), 'status' => 'queued', 'expires_at' => $expires, 'created_by' => $by?->id, 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }

            return $batch;
        });
        if ($channel === 'sms') {
            if ($provider->driver === 'taleem_phone') {
                // The school's own phone: wake it straight after this page (the wake-up carries the SMS),
                // instead of waiting for the once-a-minute check. SendMessages skips these.
                app(SmsPhoneWaker::class)->wake($provider->id);
            }
            SendMessages::dispatch($this->tenant->id(), $batch->id);
        }

        return $batch;
    }

    /** Send one queued message now. */
    public function deliver(Message $m): void
    {
        if ($m->expires_at?->isPast()) {
            $m->forceFill(['status' => 'expired'])->save();

            return;
        }
        $provider = $m->provider_id ? MessageProvider::query()->find($m->provider_id) : null;
        if (! $provider || ! $provider->isSms()) {
            $m->forceFill(['status' => 'failed', 'error' => 'The SMS gateway was removed.'])->save();

            return;
        }
        if ($provider->driver === 'taleem_phone') {
            app(SmsPhoneWaker::class)->wake($provider->id); // the school's phone collects it (woken if asleep)

            return;
        }
        $m->forceFill(['status' => 'sending', 'attempts' => $m->attempts + 1])->save();
        $r = self::driver($provider)->send($m->to, $m->body);
        if ($r->ok) {
            $m->forceFill(['status' => 'sent', 'provider_message_id' => $r->providerMessageId, 'error' => null, 'sent_at' => now()])->save();
        } elseif ($r->retryable && $m->attempts < 3) {
            $m->forceFill(['status' => 'queued', 'error' => $r->error])->save();
        } else {
            $m->forceFill(['status' => 'failed', 'error' => $r->error])->save();
        }
    }

    /** Failed messages worth sending again: not an absence alert of an earlier day. */
    public function retryable(MessageBatch $batch): HasMany
    {
        return $batch->messages()->where('status', 'failed')->when($batch->source === 'absent_alert', fn ($q) => $q->notExpired());
    }

    /** Requeue failed messages of a batch (or one message). */
    public function retry(MessageBatch $batch, ?array $ids = null): int
    {
        $provider = $this->activeSms();
        if (! $provider) {
            throw ValidationException::withMessages(['channel' => 'No active SMS gateway.']);
        }
        $again = $this->retryable($batch)->when($ids, fn ($q) => $q->whereIn('id', $ids));
        $expires = SmsExpiry::at($batch->source, $provider, max(1, (clone $again)->count()), max(1, (int) (clone $again)->sum('segments')));
        $n = $again->update(['status' => 'queued', 'attempts' => 0, 'error' => null, 'provider_id' => $provider->id,
            'postponed' => 0, 'next_try_at' => null, 'postponed_by' => null, ...($batch->source === 'absent_alert' ? [] : ['expires_at' => $expires])]);
        if ($n) {
            $batch->refreshCounts();
            SendMessages::dispatch($this->tenant->id(), $batch->id);
        }

        return $n;
    }

    /** Status update from a gateway's delivery webhook. */
    public function applyDelivery(MessageProvider $provider, string $providerMessageId, string $status, ?string $error): bool
    {
        $m = Message::query()->where('provider_id', $provider->id)->where('provider_message_id', $providerMessageId)->first();
        if (! $m) {
            return false;
        }
        $rank = ['queued' => 0, 'sending' => 1, 'sent' => 2, 'failed' => 3, 'delivered' => 4];
        if (($rank[$status] ?? 0) < ($rank[$m->status] ?? 0)) {
            return true; // late "sent" after "delivered"
        }
        $m->forceFill(['status' => $status, 'error' => $error ?? ($status === 'failed' ? $m->error : null), 'delivered_at' => $status === 'delivered' ? now() : $m->delivered_at])->save();
        if ($m->batch_id) {
            MessageBatch::query()->find($m->batch_id)?->refreshCounts();
        }

        return true;
    }

    public static function waLink(string $e164, string $body): string
    {
        return 'https://wa.me/'.PhoneNumber::whatsapp($e164).'?text='.rawurlencode($body);
    }
}
