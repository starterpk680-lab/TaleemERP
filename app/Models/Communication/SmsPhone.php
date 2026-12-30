<?php

namespace App\Models\Communication;

use App\Core\Push\PushService;
use App\Core\Tenancy\BelongsToTenant;
use App\Modules\Communication\SmsPace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** A school phone that sends SMS through its own SIM (TaleemERP SMS Phone app). */
class SmsPhone extends Model
{
    use BelongsToTenant;

    protected $fillable = ['provider_id', 'name', 'device', 'sims', 'sim_slot', 'daily_limit', 'paused', 'rate_count', 'rate_unit'];

    protected $hidden = ['token_hash', 'push_token', 'push_key', 'dead_push_hash'];

    /** A wake-up without any contact after this long counts as not answered. */
    public const ANSWER_MINUTES = 2;

    /** After this many unanswered wake-ups with SMS inside, the SMS wait on the website instead. */
    public const MAX_UNANSWERED_SMS_WAKES = 2;

    /** Contact within this long after a wake-up is its answer; later, someone opened the app or it checked in by itself. */
    public const WAKE_ANSWER_MINUTES = 5;

    protected function casts(): array
    {
        return ['device' => 'array', 'sims' => 'array', 'charging' => 'boolean', 'paused' => 'boolean', 'last_seen_at' => 'datetime', 'woken_at' => 'datetime', 'sms_woken_at' => 'datetime', 'sms_contact_at' => 'datetime', 'plain_until' => 'datetime', 'limited_until' => 'datetime', 'silent_since' => 'datetime', 'wake_answered_at' => 'datetime', 'wake_ok' => 'boolean', 'sent_day' => 'date', 'push_key' => 'encrypted'];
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

    /**
     * Can be reached: awake now, or it can be woken by a push and was seen in the last 7 days.
     * The wake-up carries the SMS themselves, so it sends even when Android stopped the app or
     * blocks its internet, and in "always on" mode too (the phone may have stopped the app).
     * A phone not seen for a week may be off or the app removed, so it is not counted.
     */
    public function reachable(): bool
    {
        return $this->online() || (filled($this->push_token) && app(PushService::class)->configured()
            && $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subDays(7)));
    }

    /** Asleep to save battery, but reachable. */
    public function sleeping(): bool
    {
        return ! $this->online() && $this->reachable();
    }

    /** Any contact from the phone: it is awake and answers its wake-ups. Not saved yet. */
    public function markSeen(): static
    {
        if ($this->silent_since !== null) {
            $ok = $this->silent_since->gt(now()->subMinutes(self::WAKE_ANSWER_MINUTES));
            $this->forceFill(['silent_since' => null, 'wake_ok' => $ok, ...($ok ? ['wake_answered_at' => now()] : [])]);
        }
        if ($this->sms_woken_at !== null) { // the first contact after a wake-up with SMS inside (SmsPushJobs::noteUnopened)
            $this->forceFill(['sms_contact_at' => now()]);
        }

        return $this->forceFill(['last_seen_at' => now(), 'sms_woken_at' => null, 'unanswered_sms_wakes' => 0, 'silent_sweeps' => 0]);
    }

    /**
     * Google accepted a wake-up for these phones: from now on they owe an answer.
     *
     * @param  array<int>  $ids
     */
    public static function noteWake(array $ids): void
    {
        static::query()->withoutGlobalScopes()->whereKey($ids)->whereNull('silent_since')->update(['silent_since' => now()]);
    }

    /**
     * SMS may travel inside the wake-up. Not to a phone that left the last two such wake-ups
     * unanswered (it is probably off): its SMS wait on the website until it comes back. The last
     * one gets two minutes, because a phone that is busy sending answers a little later. A phone
     * whose background internet is blocked cannot answer, but does send what is inside.
     * And for 24 hours not to a phone that answered but did not send them (plain_until).
     */
    public function takesSmsInWake(): bool
    {
        if ($this->plain_until?->isFuture()) {
            return false;
        }

        return ($this->device['bg_data'] ?? null) === false
            || $this->unanswered_sms_wakes < self::MAX_UNANSWERED_SMS_WAKES
            || $this->sms_woken_at === null || $this->sms_woken_at->gt(now()->subMinutes(self::ANSWER_MINUTES));
    }

    /** Google accepted a wake-up with SMS inside. */
    public function noteSmsWake(): void
    {
        static::query()->withoutGlobalScopes()->whereKey($this->id)
            ->update(['sms_woken_at' => now(), 'unanswered_sms_wakes' => DB::raw('LEAST(unanswered_sms_wakes + 1, 1000)')]);
    }

    /**
     * The address from the phone's heartbeat. One that Google called dead is not taken again
     * (the app may not know it yet); any other replaces it.
     */
    public function takePushToken(string $token): void
    {
        if ($this->dead_push_hash === null || ! hash_equals($this->dead_push_hash, hash('sha256', $token))) {
            $this->forceFill(['push_token' => $token, 'dead_push_hash' => null]);
        }
    }

    /** The website needs a new Firebase address from this phone. */
    public function needsNewPushToken(): bool
    {
        return $this->dead_push_hash !== null && blank($this->push_token);
    }

    /**
     * Google says these addresses are gone.
     *
     * @param  iterable<string>  $tokens
     */
    public static function forgetPushTokens(iterable $tokens): void
    {
        foreach ($tokens as $token) {
            static::query()->withoutGlobalScopes()->where('push_token', $token)->update(['push_token' => null, 'dead_push_hash' => hash('sha256', $token)]);
        }
    }

    /** SMS parts in 30 minutes (see SmsPace). Never more than the safe number, whatever an app says. */
    public function pace(): int
    {
        return min($this->pace ?? SmsPace::PARTS, SmsPace::PARTS);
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
