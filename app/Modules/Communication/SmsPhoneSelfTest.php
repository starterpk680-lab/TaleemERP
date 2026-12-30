<?php

namespace App\Modules\Communication;

use App\Core\Push\PushService;
use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use App\Models\Communication\SmsPhoneCheck;
use App\Models\Institution;
use Carbon\CarbonImmutable;

/**
 * Once a day each school phone gets a wake-up without an SMS, so a phone that no longer answers is
 * known before a message depends on it. At 3 PM (after school), or when the sending hours start
 * again, and only while no SMS wait. Kept for 14 days.
 */
class SmsPhoneSelfTest
{
    public const DAYS = 14;

    private const HOUR = 15;

    /** After this many hours without a chance (SMS waiting, Google not reachable) the day is left out. */
    private const TRY_HOURS = 3;

    public function __construct(private PushService $push, private TenantContext $tenant) {}

    /** Every 5 minutes. Returns how many phones were tested. */
    public function run(): int
    {
        $now = CarbonImmutable::now(config('taleem.timezone', 'Asia/Karachi'));
        SmsPhoneCheck::query()->withoutGlobalScopes()->where('day', '<=', $now->subDays(self::DAYS)->toDateString())->delete();
        if ($now->hour < self::HOUR || ! $this->push->configured()) {
            return 0;
        }
        $n = 0;
        $providers = MessageProvider::query()->withoutGlobalScopes()->where('driver', 'taleem_phone')->where('is_active', true)->get();
        foreach ($providers as $provider) {
            $from = $now->setTime(self::HOUR, 0);
            $from = CarbonImmutable::instance($provider->quietUntil($from) ?? $from)->setTimezone($now->getTimezone());
            if ($now->lt($from) || $now->gte($from->addHours(self::TRY_HOURS)) || $provider->quietUntil()) {
                continue;
            }
            $school = Institution::withPlatform()->find($provider->institution_id);
            if ($school?->isActive()) {
                $n += $this->tenant->runAs($school, fn () => $this->test($provider, $now->toDateString()));
            }
        }

        return $n;
    }

    private function test(MessageProvider $provider, string $day): int
    {
        if (Message::query()->where('provider_id', $provider->id)->whereIn('status', ['queued', 'sending'])->notExpired()->exists()) {
            return 0; // SMS wake the phone anyway; try again in 5 minutes
        }
        $n = 0;
        $done = SmsPhoneCheck::query()->where('day', $day)->pluck('sms_phone_id');
        foreach (SmsPhone::query()->where('provider_id', $provider->id)->where('paused', false)->whereNotNull('push_token')->whereNotIn('id', $done)->get() as $phone) {
            $check = SmsPhoneCheck::query()->create(['sms_phone_id' => $phone->id, 'day' => $day, 'sent_at' => now()]);
            $r = $this->push->sendData([$phone->push_token], ['type' => 'sms_wake', 'check' => (string) $check->id]);
            SmsPhone::forgetPushTokens($r['gone']);
            if ($r['sent'] < 1) {
                $check->delete(); // Google did not take it: that says nothing about the phone

                continue;
            }
            SmsPhone::noteWake([$phone->id]);
            $n++;
        }

        return $n;
    }

    /**
     * The phone made contact. [id]: the self-test it names. An app that names them (it also counts
     * its wake-ups) must name this one; for an older app any contact is the answer.
     */
    public static function answered(SmsPhone $phone, ?int $id, bool $names): void
    {
        if ($names && $id === null) {
            return;
        }
        SmsPhoneCheck::query()->where('sms_phone_id', $phone->id)->whereNull('answered_at')->where('sent_at', '>', now()->subHours(self::TRY_HOURS))
            ->when($id !== null, fn ($q) => $q->whereKey($id))->update(['answered_at' => now()]);
    }
}
