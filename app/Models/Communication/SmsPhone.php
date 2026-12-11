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

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['device' => 'array', 'sims' => 'array', 'charging' => 'boolean', 'paused' => 'boolean', 'last_seen_at' => 'datetime', 'sent_day' => 'date'];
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

    public function sentTodayCount(): int
    {
        return $this->sent_day?->isToday() ? $this->sent_today : 0;
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
