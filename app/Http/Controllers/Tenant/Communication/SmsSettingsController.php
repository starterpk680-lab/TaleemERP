<?php

namespace App\Http\Controllers\Tenant\Communication;

use App\Core\Phone\PhoneNumber;
use App\Core\Push\PushService;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
use App\Models\Communication\SmsPhoneCheck;
use App\Models\Institution;
use App\Modules\Communication\Drivers\AndroidGatewayDriver;
use App\Modules\Communication\Drivers\HttpSmsDriver;
use App\Modules\Communication\MessagingService;
use App\Modules\Communication\SmsPace;
use App\Modules\Communication\SmsPhoneHealth;
use App\Modules\Platform\Services\AppReleases;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Communication → SMS settings: gateways (secrets stay on the server), test, delivery reports. */
class SmsSettingsController extends Controller
{
    /** Config keys whose values are never sent back to the browser. */
    private const SECRET = ['password', 'signing_key', 'headers', 'params'];

    public function __construct(private TenantContext $tenant, private MessagingService $messaging) {}

    public function index(InstitutionSettings $settings): Response
    {
        $inst = $this->tenant->require();

        return Inertia::render('tenant/communication/sms-settings', [
            'providers' => MessageProvider::query()->orderByDesc('is_active')->orderBy('name')->get()->map(fn (MessageProvider $p) => $this->row($p)),
            'drivers' => MessageProvider::DRIVERS,
            'cloudUrl' => AndroidGatewayDriver::CLOUD,
            'smsEnabled' => (bool) $settings->get($inst, 'notifications.sms_enabled', false),
            // An uploaded release (downloads/taleem-sms.apk + .json) wins; SMS_APP_URL still works.
            'smsAppUrl' => app(AppReleases::class)->latest('sms') ? url('/download') : config('taleem.sms_app_url'),
            'pairing' => session('pairing'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $p = MessageProvider::query()->create(['driver' => $data['driver'], 'name' => $data['name'], 'cost_per_sms' => $data['cost_per_sms'] ?? 0, 'config' => $this->config($data, []), 'is_active' => false]);
        if (! MessageProvider::query()->where('is_active', true)->where('id', '!=', $p->id)->exists() && $p->isSms()) {
            $p->forceFill(['is_active' => true])->save();
        }
        $this->toast('Gateway saved. Send a test SMS to check it works.');

        return back();
    }

    public function update(Request $request, MessageProvider $provider): RedirectResponse
    {
        $data = $this->validated($request, $provider);
        $provider->fill(['name' => $data['name'], 'cost_per_sms' => $data['cost_per_sms'] ?? 0, 'config' => $this->config($data, $provider->config ?? [])])->save();
        $this->toast('Gateway updated.');

        return back();
    }

    public function activate(MessageProvider $provider): RedirectResponse
    {
        abort_unless($provider->isSms(), 422, 'This gateway cannot be used yet.');
        MessageProvider::query()->where('id', '!=', $provider->id)->update(['is_active' => false]);
        $provider->forceFill(['is_active' => true])->save();
        $this->toast("{$provider->name} is now used for SMS.");

        return back();
    }

    public function destroy(MessageProvider $provider): RedirectResponse
    {
        $provider->delete();
        $this->toast('Gateway removed.');

        return back();
    }

    /** Check credentials (where the gateway allows) or send a real test SMS. */
    public function test(Request $request, MessageProvider $provider): RedirectResponse
    {
        $data = $request->validate(['phone' => ['nullable', 'string', 'max:20']]);
        $driver = MessagingService::driver($provider);
        if (filled($data['phone'] ?? null)) {
            $to = PhoneNumber::normalize($data['phone']);
            if (! $to) {
                return back()->withErrors(['phone' => 'Enter a valid Pakistani mobile number.']);
            }
            $r = $driver->send($to, 'Test message from '.$this->tenant->require()->name.' (TaleemERP).');
            $result = $r->ok ? ($r->note ?? 'Test SMS accepted by the gateway'.($r->providerMessageId ? " (id {$r->providerMessageId})" : '').'. Check the phone.') : 'Test failed: '.$r->error;
        } else {
            $result = $driver->test();
        }
        $provider->forceFill(['last_tested_at' => now(), 'last_test_result' => mb_substr($result, 0, 255)])->save();
        $this->toast($result, isset($r) && ! $r->ok ? 'error' : 'success');

        return back();
    }

    /**
     * An 8-digit code (single use, 10 minutes) that links the TaleemERP SMS app to this school.
     * The code alone identifies the school, so the app can scan the QR (or type the code) and
     * connect without asking for the school address.
     */
    public function pairCode(MessageProvider $provider): RedirectResponse
    {
        abort_unless($provider->driver === 'taleem_phone', 404);
        session()->flash('pairing', self::newPairing($this->tenant->require(), $provider));

        return back();
    }

    /** @return array{provider: int, code: string, school: string, link: string, qr: string, expires: string} */
    public static function newPairing(Institution $school, MessageProvider $provider): array
    {
        do {
            $code = (string) random_int(10000000, 99999999);
        } while (Cache::has(self::pairKey($code)));
        Cache::put(self::pairKey($code), ['institution' => $school->id, 'provider' => $provider->id], now()->addMinutes(10));
        $link = self::pairLink($code);

        return ['provider' => $provider->id, 'code' => $code, 'school' => $school->name, 'link' => $link,
            'qr' => self::qrSvg($link), 'expires' => now()->addMinutes(10)->toIso8601String()];
    }

    public static function pairKey(string $code): string
    {
        return "sms-pair:{$code}";
    }

    /** What the QR holds. A normal camera opens a short help page; the TaleemERP SMS app reads the code from it. */
    public static function pairLink(string $code): string
    {
        return rtrim((string) config('app.url'), '/').'/sms-pair?c='.$code;
    }

    /** Small inline SVG (about 3 KB), made on the server so the page loads no extra script. */
    public static function qrSvg(string $text): string
    {
        $writer = new Writer(new ImageRenderer(
            new RendererStyle(220, 2),
            new SvgImageBackEnd,
        ));

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($text));
    }

    public function updatePhone(Request $request, SmsPhone $phone): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'daily_limit' => ['sometimes', 'integer', 'between:10,5000'],
            'sim_slot' => ['nullable', 'integer', 'between:0,3'],
            'paused' => ['sometimes', 'boolean'],
            // SMS (people) an hour or a minute; empty = as fast as Android allows.
            'rate_count' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.(SmsPace::MAX_RATE[$request->input('rate_unit')] ?? SmsPace::MAX_RATE['hour'])],
            'rate_unit' => ['nullable', 'required_with:rate_count', Rule::in(array_keys(SmsPace::MAX_RATE))],
        ], [
            'rate_count.max' => 'Android lets one phone send about '.SmsPace::MAX_RATE['hour'].' SMS an hour, so :max is the most. Connect a second phone to send faster.',
        ]);
        if (array_key_exists('rate_count', $data)) {
            $data['rate_unit'] = $data['rate_count'] ? $data['rate_unit'] : null;
        }
        $phone->fill($data)->save();
        $this->toast(isset($data['paused']) ? ($phone->paused ? "{$phone->name} paused. Messages wait until you resume it." : "{$phone->name} is sending again.") : 'Phone updated.');

        return back();
    }

    /**
     * "Test wake-up": send the phone a wake-up now. The page then watches whether the phone
     * checks in, which shows the school if its battery settings let the app wake.
     */
    public function wakeTest(SmsPhone $phone, PushService $push): JsonResponse
    {
        if (! $push->configured()) {
            throw ValidationException::withMessages(['phone' => 'Wake-ups are not set up on this website (the Firebase key file is missing on the server), so the SMS app has to stay on all the time. Ask your website administrator to set up phone notifications.']);
        }
        if (! $phone->push_token) {
            throw ValidationException::withMessages(['phone' => 'This phone has not signed up for wake-ups yet. Open the TaleemERP SMS app on it once with internet on (it needs Google Play services).']);
        }
        $sent = now();
        $phone->forceFill(['woken_at' => $sent])->save();
        $r = $push->sendData([$phone->push_token], ['type' => 'sms_wake']);
        if ($r['gone']) {
            SmsPhone::forgetPushTokens($r['gone']);
            throw ValidationException::withMessages(['phone' => 'The phone\'s wake-up address has expired (the app was removed or its data cleared). Open the SMS app on the phone once to renew it.']);
        }
        if (($r['sent'] ?? 0) < 1) {
            throw ValidationException::withMessages(['phone' => 'Google did not accept the wake-up. Try again in a minute.']);
        }
        SmsPhone::noteWake([$phone->id]);

        return response()->json(['sent_at' => $sent->toIso8601String()]);
    }

    /** When the phone last checked in (the page polls this after a wake-up test). */
    public function phoneSeen(SmsPhone $phone): JsonResponse
    {
        return response()->json(['last_seen_at' => $phone->last_seen_at?->toIso8601String(), 'last_wake' => $phone->device['last_wake'] ?? null, 'now' => now()->toIso8601String()]);
    }

    public function removePhone(SmsPhone $phone): RedirectResponse
    {
        // Messages it had picked up but not confirmed go back to the queue.
        Message::query()->where('sms_phone_id', $phone->id)->where('status', 'sending')->update(['status' => 'queued', 'sms_phone_id' => null, 'claimed_at' => null]);
        $phone->delete();
        $this->toast('Phone removed. It can no longer send for this school.');

        return back();
    }

    public function registerWebhooks(MessageProvider $provider): RedirectResponse
    {
        abort_unless($provider->driver === 'android_gateway', 404);
        $msg = (new AndroidGatewayDriver($provider->config ?? []))->registerWebhooks($provider->webhookUrl());
        $this->toast($msg, str_starts_with($msg, 'Delivery') ? 'success' : 'warning');

        return back();
    }

    private function validated(Request $request, ?MessageProvider $p = null): array
    {
        $driver = $p?->driver ?? $request->input('driver');
        $rules = [
            'driver' => [$p ? 'prohibited' : 'required', Rule::in(['http', 'android_gateway', 'taleem_phone'])],
            'name' => ['required', 'string', 'max:80'],
            'cost_per_sms' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
        if ($driver === 'http') {
            $rules += [
                'url' => ['required', 'url:https,http', 'max:500'], 'method' => ['required', 'in:GET,POST'], 'body_format' => ['required', 'in:form,json'],
                'params' => [$p ? 'nullable' : 'required', 'string', 'max:2000'], 'headers' => ['nullable', 'string', 'max:1000'], 'sender' => ['nullable', 'string', 'max:20'],
                'phone_format' => ['required', 'in:plus,intl,local'], 'success_contains' => ['nullable', 'string', 'max:60'], 'id_path' => ['nullable', 'string', 'max:60'],
                'id_field' => ['nullable', 'string', 'max:40'], 'status_field' => ['nullable', 'string', 'max:40'],
            ];
        } elseif ($driver === 'taleem_phone') {
            // Optional sending hours: both times or neither.
            $rules += ['quiet_from' => ['nullable', 'date_format:H:i', 'required_with:quiet_to', 'different:quiet_to'], 'quiet_to' => ['nullable', 'date_format:H:i', 'required_with:quiet_from']];
        } elseif ($driver === 'android_gateway') {
            $rules += [
                'base_url' => ['nullable', 'url:https,http', 'max:300'], 'username' => ['required', 'string', 'max:100'], 'password' => [$p ? 'nullable' : 'required', 'string', 'max:200'],
                'sim_number' => ['nullable', 'integer', 'between:1,4'], 'signing_key' => ['nullable', 'string', 'max:200'],
            ];
        }
        $data = $request->validate($rules);
        if ($driver === 'http' && filled($data['params'] ?? null) && (! str_contains($data['params'], '{to}') || ! str_contains($data['params'], '{message}'))) {
            throw ValidationException::withMessages(['params' => 'The fields must include {to} and {message}.']);
        }

        return $data + ['driver' => $driver];
    }

    /** Merge new values; empty secret fields keep the stored value. */
    private function config(array $data, array $old): array
    {
        $keys = match ($data['driver']) {
            'http' => ['url', 'method', 'body_format', 'params', 'headers', 'sender', 'phone_format', 'success_contains', 'id_path', 'id_field', 'status_field'],
            'android_gateway' => ['base_url', 'username', 'password', 'sim_number', 'signing_key'],
            'taleem_phone' => ['quiet_from', 'quiet_to'], // it pairs with a code; only optional sending hours
        };
        $out = [];
        foreach ($keys as $k) {
            $v = $data[$k] ?? null;
            $out[$k] = (in_array($k, self::SECRET, true) && blank($v)) ? ($old[$k] ?? null) : $v;
        }

        return $out;
    }

    /** @return array{status: string, status_label: string, wakes_delayed: bool, checks: list<array<string, mixed>>} */
    private static function health(SmsPhone $phone): array
    {
        $h = SmsPhoneHealth::of($phone);

        return ['status' => $h['status'], 'status_label' => $h['label'], 'wakes_delayed' => SmsPhoneHealth::delayed($phone),
            'checks' => SmsPhoneHealth::days(SmsPhoneCheck::query()->where('sms_phone_id', $phone->id)->get())];
    }

    private function row(MessageProvider $p): array
    {
        $c = $p->config ?? [];
        $public = collect($c)->except(self::SECRET)->all();
        foreach (self::SECRET as $k) {
            $public['has_'.$k] = filled($c[$k] ?? null);
        }
        if ($p->driver === 'http') {
            // Show the field names but hide values (API keys) in the params list.
            $public['params_keys'] = array_keys(HttpSmsDriver::lines($c['params'] ?? '', '='));
        }

        return ['id' => $p->id, 'name' => $p->name, 'driver' => $p->driver, 'driver_label' => MessageProvider::DRIVERS[$p->driver] ?? $p->driver, 'is_active' => $p->is_active, 'cost_per_sms' => $p->cost_per_sms,
            'config' => $public, 'webhook_url' => $p->webhookUrl(), 'last_tested_at' => $p->last_tested_at?->toIso8601String(), 'last_test_result' => $p->last_test_result,
            'phones' => $p->driver === 'taleem_phone' ? SmsPhone::query()->where('provider_id', $p->id)->orderBy('id')->get()->map(fn (SmsPhone $ph) => [
                ...self::health($ph),
                'id' => $ph->id, 'name' => $ph->name, 'device' => $ph->device, 'sims' => $ph->sims ?? [], 'sim_slot' => $ph->sim_slot, 'battery' => $ph->battery, 'charging' => $ph->charging,
                'network' => $ph->network, 'sms_allowed' => $ph->device['sms_allowed'] ?? null, 'online' => $ph->online(), 'sleeping' => $ph->sleeping(), 'last_seen_at' => $ph->last_seen_at?->toIso8601String(), 'sent_today' => $ph->sentTodayCount(), 'daily_limit' => $ph->daily_limit, 'paused' => $ph->paused,
                'pace' => $ph->pace(), 'rate_count' => $ph->rate_count, 'rate_unit' => $ph->rate_unit, 'limited_until' => $ph->limited_until?->isFuture() ? $ph->limited_until->toIso8601String() : null,
                'wake_ready' => filled($ph->push_token),
                'bg_data' => $ph->device['bg_data'] ?? null,
                'last_wake' => $ph->device['last_wake'] ?? null,
            ])->values() : [],
            'can_wake' => $p->driver === 'taleem_phone' && app(PushService::class)->configured(),
            // SMS wait and no phone answers (SmsPhoneAlerts): since when the owner knows.
            'silent' => $p->is_active && $p->alert_opened_at ? SmsPhoneHealth::reason(SmsPhone::query()->where('provider_id', $p->id)->where('paused', false)->orderByDesc('last_seen_at')->first()) : null,
            'slow' => SmsPace::text($p),
            'slow_why' => SmsPace::why($p),
            'waiting' => $p->driver === 'taleem_phone' ? Message::query()->where('provider_id', $p->id)->where('status', 'queued')->notExpired()->count() : 0,
        ];
    }
}
