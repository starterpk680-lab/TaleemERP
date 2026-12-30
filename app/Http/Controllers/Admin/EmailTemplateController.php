<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Mail\EmailTemplates;
use App\Http\Controllers\Controller;
use App\Notifications\EmailTemplateTest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Throwable;

/** Super Admin → Emails: every email the platform sends, with on/off, preview and test send. */
class EmailTemplateController extends Controller
{
    public function __construct(private EmailTemplates $templates) {}

    public function index(): InertiaResponse
    {
        $list = collect(EmailTemplates::TEMPLATES)->map(fn ($t, $key) => [
            'key' => $key,
            'name' => $t['name'],
            'about' => $t['about'],
            'audience' => $t['audience'],
            'required' => (bool) ($t['required'] ?? false),
            'enabled' => $this->templates->enabled($key),
            'subject' => $this->templates->sample($key)['subject'],
        ])->values();
        $brand = $this->templates->brand();

        return Inertia::render('admin/emails/index', [
            'templates' => $list,
            'sender' => [
                'mailer' => config('mail.default'),
                'from' => config('mail.from.address'),
                'from_name' => config('mail.from.name'),
                'reply_to' => $brand['support'],
                'logo' => $brand['logo'] !== null,
            ],
            'deliverability' => $this->templates->deliverability(),
        ]);
    }

    public function toggle(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(EmailTemplates::TEMPLATES[$key]), 404);
        $on = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        $this->templates->setEnabled($key, (bool) $on);
        app(AuditLogger::class)->log('emails.'.($on ? 'enabled' : 'disabled'), null, EmailTemplates::TEMPLATES[$key]['name'].' email switched '.($on ? 'on' : 'off'), null, null, null, $request->user()->id);
        $this->toast(EmailTemplates::TEMPLATES[$key]['name'].' email '.($on ? 'switched on.' : 'switched off.'));

        return back();
    }

    /** The email exactly as it arrives, with sample values (opened in a frame on the page). */
    public function preview(string $key): Response
    {
        abort_unless(isset(EmailTemplates::TEMPLATES[$key]), 404);

        return response($this->templates->html($key, $this->templates->sample($key)))
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Cache-Control', 'no-store');
    }

    public function test(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(EmailTemplates::TEMPLATES[$key]), 404);
        $to = (string) $request->user()->email;
        try {
            Notification::route('mail', $to)->notifyNow(new EmailTemplateTest($key));
        } catch (Throwable $e) {
            report($e);
            $this->toast('Email could not be sent: '.$e->getMessage(), 'error');

            return back();
        }
        $this->toast(config('mail.default') === 'log'
            ? 'Mail is set to "log", so the test was written to the log file, not sent.'
            : 'Test sent to '.$to.'. Check your inbox (and spam folder).', config('mail.default') === 'log' ? 'warning' : 'success');

        return back();
    }
}
