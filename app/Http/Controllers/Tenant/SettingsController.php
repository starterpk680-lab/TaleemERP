<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Phone\PhoneNumber;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Modules\Reminders\ReminderService;
use App\Modules\Students\AdmissionPrefix;
use App\Rules\PakistaniMobile;
use App\Support\LocalDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Institution settings: profile and the configuration groups. */
class SettingsController extends Controller
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings) {}

    public function show(Request $request, AdmissionPrefix $prefix): Response
    {
        $i = $this->tenant->require();

        return Inertia::render('tenant/settings', [
            'profile' => [...$i->only(['name', 'type', 'email', 'city', 'address']), 'phone' => PhoneNumber::display($i->phone), 'logo' => $i->logoUrl(), 'slug' => $i->slug],
            'settings' => $this->settings->all($i),
            'admissionPrefix' => $prefix->state($i),
            'types' => Institution::TYPE_LABELS,
            'days' => InstitutionSettings::DAYS,
            'canEdit' => $request->user()->hasPermission('settings.edit'),
            'canEditAttendance' => $request->user()->hasPermission('settings.edit') && $request->user()->hasPermission('attendance.rules'),
            'reminderRuns' => ReminderService::lastRuns($i->id),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Institution::TYPE_LABELS))],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);
        $this->tenant->require()->update([...$data, 'phone' => PhoneNumber::normalize($data['phone'] ?? null)]);
        $this->toast('Profile saved.');

        return back();
    }

    /** The short name in front of admission numbers: free for this school only, and set once. */
    public function updateAdmissionPrefix(Request $request, AdmissionPrefix $prefix): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']], ['code.required' => 'Type a short name for your school.']);
        $school = $this->tenant->require();
        $prefix->choose($school, $data['code']);
        $this->toast("Saved. The next student gets a number that starts with {$prefix->state($school)['prefix']}");

        return back();
    }

    public function updateGroup(Request $request, string $group): RedirectResponse
    {
        abort_unless(array_key_exists($group, InstitutionSettings::defaults()) && $group !== 'profile', 404);
        // Attendance rules decide who is marked absent (and so salary deductions): school admin only.
        abort_if(in_array($group, ['attendance', 'locking'], true) && ! $request->user()->hasPermission('attendance.rules'), 403, 'Only the school admin can change attendance and record-locking rules.');
        $data = $request->validate(InstitutionSettings::rules($group));
        if ($group === 'attendance') {
            $before = $this->settings->all($this->tenant->require())['attendance'];
            $on = ($data['auto_absent_students'] ?? $before['auto_absent_students']) || ($data['auto_absent_staff'] ?? $before['auto_absent_staff']);
            $wasOn = $before['auto_absent_students'] || $before['auto_absent_staff'];
            // Counting starts the day it is switched on: older unmarked days are never filled in.
            $data['auto_absent_since'] = $on ? ($wasOn && $before['auto_absent_since'] ? $before['auto_absent_since'] : LocalDate::today()->toDateString()) : null;
        }
        $this->settings->save($this->tenant->require(), $group, $data);
        $this->toast('Settings saved.');

        return back();
    }
}
