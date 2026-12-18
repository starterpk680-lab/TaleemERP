<?php

namespace App\Http\Controllers\Admin;

use App\Core\Settings\PlatformSettings;
use App\Http\Controllers\Controller;
use App\Notifications\EmailTemplateTest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Platform settings: payment accounts shown to institutions, defaults, security. */
class SettingsController extends Controller
{
    public const PAYMENT_KEYS = [
        'payments.jazzcash_number', 'payments.jazzcash_title',
        'payments.easypaisa_number', 'payments.easypaisa_title',
        'payments.bank_name', 'payments.bank_title', 'payments.bank_account', 'payments.bank_iban',
        'payments.instructions',
    ];

    public function __construct(private PlatformSettings $settings) {}

    public function show(): Response
    {
        $values = [];
        foreach (self::PAYMENT_KEYS as $key) {
            $values[str_replace('payments.', '', $key)] = (string) ($this->settings->get($key) ?? '');
        }

        return Inertia::render('admin/settings', [
            'payments' => $values,
            'security' => [
                'require_email_verification' => (bool) $this->settings->get('auth.require_email_verification'),
                'alert_email' => (string) ($this->settings->get('security.alert_email') ?? ''),
            ],
            'mail' => ['mailer' => config('mail.default'), 'from' => config('mail.from.address')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (self::PAYMENT_KEYS as $key) {
            $rules[str_replace('payments.', '', $key)] = ['nullable', 'string', $key === 'payments.instructions' ? 'max:2000' : 'max:120'];
        }
        $data = $request->validate([...$rules, 'require_email_verification' => ['boolean'], 'alert_email' => ['nullable', 'email:rfc', 'max:190']]);

        foreach (self::PAYMENT_KEYS as $key) {
            $this->settings->set($key, $data[str_replace('payments.', '', $key)] ?? null);
        }
        $this->settings->set('auth.require_email_verification', $request->boolean('require_email_verification'));
        $this->settings->set('security.alert_email', ($data['alert_email'] ?? '') !== '' ? strtolower((string) $data['alert_email']) : null);

        $this->toast('Settings saved.');

        return back();
    }

    public function testMail(Request $request): RedirectResponse
    {
        try {
            Notification::route('mail', $request->user()->email)->notifyNow(new EmailTemplateTest('welcome'));
        } catch (Throwable $e) {
            report($e);
            $this->toast('Email could not be sent: '.$e->getMessage(), 'error');

            return back();
        }

        $this->toast(config('mail.default') === 'log'
            ? 'Mail is set to "log", so the test was written to the log file, not sent. Configure SMTP in .env to send real email.'
            : 'Test email sent to '.$request->user()->email.'.', config('mail.default') === 'log' ? 'warning' : 'success');

        return back();
    }
}
