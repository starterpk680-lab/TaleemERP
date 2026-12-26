<?php

namespace App\Models\Communication;

use App\Core\Tenancy\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A configured SMS / WhatsApp gateway. `config` is encrypted at rest and never sent to the browser in full. */
class MessageProvider extends Model
{
    use BelongsToTenant;

    public const DRIVERS = [
        'http' => 'SMS gateway (HTTP API)',
        'taleem_phone' => 'School phone (TaleemERP SMS Phone app) — recommended',
        'android_gateway' => 'Android phone (SMS Gateway for Android app)',
        'whatsapp_cloud' => 'WhatsApp Business Cloud API',
    ];

    protected $fillable = ['driver', 'name', 'config', 'cost_per_sms', 'is_active'];

    protected $hidden = ['config', 'webhook_token'];

    protected function casts(): array
    {
        return ['config' => 'encrypted:array', 'is_active' => 'boolean', 'cost_per_sms' => 'float', 'last_tested_at' => 'datetime', 'alert_opened_at' => 'datetime', 'alert_closed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $p) {
            $p->uuid ??= (string) Str::uuid();
            $p->webhook_token ??= Str::random(48);
        });
    }

    public function webhookUrl(): string
    {
        return route('webhooks.sms', ['provider' => $this->uuid, 'token' => $this->webhook_token]);
    }

    /**
     * Sending hours of the school's phone (SMS settings): outside them SMS wait in the queue,
     * so parents are not texted at night. Null = no limit. Times are Pakistan time
     * (config taleem.timezone); a window like 21:00–07:00 runs past midnight.
     */
    public function quietUntil(?CarbonInterface $at = null): ?CarbonInterface
    {
        $from = $this->config['quiet_from'] ?? null;
        $to = $this->config['quiet_to'] ?? null;
        if ($this->driver !== 'taleem_phone' || ! $from || ! $to || $from === $to) {
            return null;
        }
        $now = ($at ?? now())->copy()->setTimezone(config('taleem.timezone', 'Asia/Karachi'));
        $start = $now->copy()->setTimeFromTimeString($from);
        $end = $now->copy()->setTimeFromTimeString($to);
        if ($start->lt($end)) { // same day, e.g. 13:00–14:00
            return $now->gte($start) && $now->lt($end) ? $end->utc() : null;
        }
        if ($now->gte($start)) { // past midnight, before it: e.g. 22:30 in 21:00–07:00
            return $end->addDay()->utc();
        }

        return $now->lt($end) ? $end->utc() : null; // after midnight: e.g. 02:00 in 21:00–07:00
    }

    /** When the sending hours end the next time after [at] (which is inside them). Null = they never do. */
    public function nextQuiet(CarbonInterface $at): ?CarbonInterface
    {
        $from = $this->config['quiet_from'] ?? null;
        $to = $this->config['quiet_to'] ?? null;
        if ($this->driver !== 'taleem_phone' || ! $from || ! $to || $from === $to) {
            return null;
        }
        $local = $at->copy()->setTimezone(config('taleem.timezone', 'Asia/Karachi'));
        $start = $local->copy()->setTimeFromTimeString($from);

        return ($start->gt($local) ? $start : $start->addDay())->utc();
    }

    public function isSms(): bool
    {
        return in_array($this->driver, ['http', 'android_gateway', 'taleem_phone'], true);
    }
}
