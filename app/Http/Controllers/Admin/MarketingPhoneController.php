<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Communication\SmsSettingsController;
use App\Models\Communication\Message;
use App\Models\Communication\SmsPhone;
use App\Modules\Marketing\OutreachSms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Marketing → Settings → SMS: the Super Admin's own phone. Phones of schools cannot be reached from here. */
class MarketingPhoneController extends Controller
{
    public function __construct(private OutreachSms $sms, private TenantContext $tenant, private AuditLogger $audit) {}

    /** A code for the TaleemERP SMS app, as in a school's SMS settings. */
    public function pair(): RedirectResponse
    {
        $connection = $this->sms->connection();
        session()->flash('pairing', SmsSettingsController::newPairing($this->sms->account(true), $connection));

        return back();
    }

    public function update(Request $request, int $phone): RedirectResponse
    {
        $p = $this->own($phone);
        $data = $request->validate(['paused' => ['sometimes', 'boolean'], 'sim_slot' => ['sometimes', 'nullable', 'integer', 'between:0,3']]);
        $this->tenant->runAs($this->sms->account(), fn () => $p->fill($data)->save());
        $this->toast('Phone updated.');

        return back();
    }

    public function destroy(Request $request, int $phone): RedirectResponse
    {
        $p = $this->own($phone);
        $this->tenant->runAs($this->sms->account(), function () use ($p) {
            Message::query()->where('sms_phone_id', $p->id)->where('status', 'sending')->update(['status' => 'queued', 'sms_phone_id' => null, 'claimed_at' => null]);
            $p->delete();
        });
        $this->audit->log('marketing.sms_phone_removed', null, "Marketing phone {$p->name} removed", userId: $request->user()->id);
        $this->toast('Phone removed.');

        return back();
    }

    public function test(Request $request): RedirectResponse
    {
        $to = PhoneNumber::normalize($request->input('phone'));
        if (! $to) {
            return back()->withErrors(['phone' => 'Enter a Pakistani mobile number, like 0300-1234567.']);
        }
        if (! $this->sms->ready()) {
            return back()->withErrors(['phone' => 'Connect your phone first.']);
        }
        $this->sms->test($to);
        $this->toast('Test SMS given to your phone.');

        return back();
    }

    private function own(int $id): SmsPhone
    {
        return $this->sms->phones()->firstWhere('id', $id) ?? abort(404);
    }
}
