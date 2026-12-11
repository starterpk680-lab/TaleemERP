<?php

namespace App\Http\Controllers\Tenant;

use App\Core\Phone\PhoneNumber;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Modules\Reminders\ReminderService;
use App\Rules\PakistaniMobile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Institution settings: profile and the configuration groups. */
class SettingsController extends Controller
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings) {}

    public function show(Request $request): Response
    {
        $i = $this->tenant->require();

        return Inertia::render('tenant/settings', [
            'profile' => [...$i->only(['name', 'type', 'email', 'city', 'address']), 'phone' => PhoneNumber::display($i->phone), 'logo' => $i->logoUrl(), 'slug' => $i->slug],
            'settings' => $this->settings->all($i),
            'types' => Institution::TYPE_LABELS,
            'days' => InstitutionSettings::DAYS,
            'canEdit' => $request->user()->hasPermission('settings.edit'),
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

    public function updateGroup(Request $request, string $group): RedirectResponse
    {
        abort_unless(array_key_exists($group, InstitutionSettings::defaults()) && $group !== 'profile', 404);
        $data = $request->validate(InstitutionSettings::rules($group));
        $this->settings->save($this->tenant->require(), $group, $data);
        $this->toast('Settings saved.');

        return back();
    }
}
