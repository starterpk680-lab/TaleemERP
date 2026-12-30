<?php

namespace App\Modules\Communication;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * SMS wait and no phone answers for 15 minutes: the owner hears it in the app and on the website,
 * once per incident, and once more when it works again. Never through the SMS phone itself.
 *
 * Waiting on purpose is no incident: sending hours, a paused phone, the speed or Android's limit.
 */
class SmsPhoneAlerts
{
    /** A phone that comes and goes gives no new alert this soon after the last one. */
    private const REST_HOURS = 6;

    public function __construct(private TenantContext $tenant, private NotificationService $notifications) {}

    /** Every minute. */
    public function run(): void
    {
        $old = now()->subMinutes(SmsPhoneHealth::SILENT_MINUTES);
        $providers = MessageProvider::query()->withoutGlobalScopes()->where('driver', 'taleem_phone')->where(fn ($q) => $q->whereNotNull('alert_opened_at')
            ->orWhere(fn ($w) => $w->where('is_active', true)->whereExists(fn ($m) => $m->selectRaw('1')->from('messages')->whereColumn('messages.provider_id', 'message_providers.id')
                ->whereIn('messages.status', ['queued', 'sending'])->where('messages.created_at', '<=', $old))))->get();
        foreach ($providers as $provider) {
            $school = Institution::query()->find($provider->institution_id);
            if ($school?->isActive()) {
                $this->tenant->runAs($school, fn () => DB::transaction(fn () => $provider->alert_opened_at ? $this->close($provider) : $this->open($provider)));
            }
        }
    }

    private function open(MessageProvider $provider): void
    {
        $old = now()->subMinutes(SmsPhoneHealth::SILENT_MINUTES);
        if ($provider->alert_closed_at?->gt(now()->subHours(self::REST_HOURS)) || $provider->quietUntil() || $provider->quietUntil($old)) {
            return; // also not in the first 15 minutes after the night
        }
        $waiting = Message::query()->where('provider_id', $provider->id)->where('channel', 'sms')->whereIn('status', ['queued', 'sending'])->notExpired();
        $since = (clone $waiting)->min('created_at');
        if (! $since || $old->lt($since)) {
            return;
        }
        $all = SmsPhone::query()->where('provider_id', $provider->id)->get();
        $phones = $all->where('paused', false);
        if (($all->isNotEmpty() && $phones->isEmpty()) || $phones->contains(fn (SmsPhone $p) => ! SmsPhoneHealth::silent($p) || ! SmsPace::fits($p))) {
            return;
        }
        $phone = $phones->sortByDesc('last_seen_at')->first();
        $n = $waiting->count();
        $provider->forceFill(['alert_opened_at' => now()])->save();
        $this->tell('School SMS are waiting', ($n === 1 ? '1 SMS is' : "{$n} SMS are").' waiting since '.self::since($since).'. '
            .($phone ? "The phone \"{$phone->name}\" does not answer. " : '').SmsPhoneHealth::reason($phone));
    }

    private function close(MessageProvider $provider): void
    {
        if (! $provider->is_active) {
            $provider->forceFill(['alert_opened_at' => null])->save(); // the school uses something else now

            return;
        }
        $phone = SmsPhone::query()->where('provider_id', $provider->id)->where('last_seen_at', '>', $provider->alert_opened_at)->orderByDesc('last_seen_at')->first();
        if (! $phone) {
            return;
        }
        $provider->forceFill(['alert_opened_at' => null, 'alert_closed_at' => now()])->save();
        $this->tell('The SMS phone works again', "\"{$phone->name}\" answered. Waiting SMS are being sent.");
    }

    private static function since(string $at): string
    {
        $at = now()->parse($at)->setTimezone(config('taleem.timezone', 'Asia/Karachi'));

        return $at->isToday() ? $at->format('g:i A') : SmsPhoneHealth::time($at);
    }

    private function tell(string $title, string $body): void
    {
        $owners = User::query()->where('institution_id', $this->tenant->id())->where('is_owner', true)->where('status', 'active')->pluck('id');
        $this->notifications->notify($owners, 'sms_phone', $title, $body, route('tenant.communication.sms', ['institution' => $this->tenant->require()->slug]));
    }
}
