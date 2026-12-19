<?php

namespace App\Models\Communication;

use App\Core\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A school phone that sends SMS through its own SIM (TaleemERP SMS Phone app). */
class SmsPhone extends Model
{
    use BelongsToTenant;

    protected $fillable = ['provider_id', 'name', 'device', 'sims', 'sim_slot', 'daily_limit', 'paused'];

    protected $hidden = ['token_hash', 'push_token', 'push_key'];

    protected function casts(): array
    {
        return ['device' => 'array', 'sims' => 'array', 'charging' => 'boolean', 'paused' => 'boolean', 'last_seen_at' => 'datetime', 'woken_at' => 'datetime', 'sent_day' => 'date', 'push_key' => 'encrypted'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(MessageProvider::class, 'provider_id');
    }

    /** Seen in the last 3 minutes (the app checks in every minute or so). */
    public function online(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(3));
    }

    /** Sleeps to save battery and is woken by a push when SMS is queued. */
    public function wakesOnPush(): bool
    {
        return $this->wake_mode === 'push' && filled($this->push_token);
    }

    /**
     * Can be reached: awake now, or asleep but it checked in during the last 20 minutes
     * (the app checks in every 15 minutes while asleep) and can be woken by a push.
     */
    public function reachable(): bool
    {
        return $this->online() || ($this->wakesOnPush() && $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(20)));
    }

    /** Asleep to save battery, but reachable. */
    public function sleeping(): bool
    {
        return ! $this->online() && $this->reachable();
    }

    public function sentTodayCount(): int
    {
        return $this->sent_day?->isToday() ? $this->sent_today : 0;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
