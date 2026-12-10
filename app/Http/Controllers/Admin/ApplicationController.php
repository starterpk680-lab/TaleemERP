<?php

namespace App\Http\Controllers\Admin;

use App\Core\Phone\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\InstitutionApplication;
use App\Models\Plan;
use App\Modules\Platform\Services\ApplicationService;
use App\Rules\InstitutionSlug;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApplicationController extends Controller
{
    public function __construct(private ApplicationService $applications) {}

    public function index(Request $request): Response
    {
        $status = $request->query('status', 'pending');
        $search = trim((string) $request->query('search', ''));

        $items = InstitutionApplication::query()
            ->with('requestedPlan:id,name')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $phone = PhoneNumber::normalize($search);
                $ref = preg_match('/^TE-?([0-9A-Za-z]{4,})$/i', $search, $m) ? strtolower($m[1]) : null;
                $q->where(fn ($w) => $w->where('institution_name', 'like', "%{$search}%")
                    ->when($ref, fn ($w2) => $w2->orWhere('uuid', 'like', "%{$ref}"))
                    ->orWhere('contact_person', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->when($phone, fn ($w2) => $w2->orWhere('phone', $phone)));
            })
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (InstitutionApplication $a) => [
                'uuid' => $a->uuid,
                'reference' => $a->reference(),
                'institution_name' => $a->institution_name,
                'institution_type' => Institution::TYPE_LABELS[$a->institution_type] ?? $a->institution_type,
                'contact_person' => $a->contact_person,
                'phone' => PhoneNumber::display($a->phone),
                'city' => $a->city,
                'plan' => $a->requestedPlan?->name,
                'status' => $a->status,
                'created_at' => $a->created_at?->toIso8601String(),
            ]);

        $counts = InstitutionApplication::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('admin/applications/index', [
            'items' => $items,
            'filters' => ['status' => $status, 'search' => $search],
            'counts' => ['pending' => (int) ($counts['pending'] ?? 0), 'approved' => (int) ($counts['approved'] ?? 0), 'rejected' => (int) ($counts['rejected'] ?? 0)],
        ]);
    }

    public function show(InstitutionApplication $application): Response
    {
        $application->load(['requestedPlan:id,name', 'reviewer:id,name', 'institution:id,name,slug']);

        $duplicates = InstitutionApplication::query()
            ->whereKeyNot($application->id)
            ->where(fn ($q) => $q->where('phone', $application->phone)->orWhere('email', $application->email))
            ->latest()->limit(5)->get(['uuid', 'institution_name', 'status', 'created_at']);

        return Inertia::render('admin/applications/show', [
            'application' => [
                ...$application->only(['uuid', 'institution_name', 'desired_slug', 'contact_person', 'designation', 'email', 'city', 'address',
                    'student_count_estimate', 'staff_count_estimate', 'branch_count', 'message', 'status', 'review_notes', 'rejection_reason', 'ip_address']),
                'institution_type' => Institution::TYPE_LABELS[$application->institution_type] ?? $application->institution_type,
                'reference' => $application->reference(),
                'phone' => PhoneNumber::display($application->phone),
                'phone_e164' => $application->phone,
                'phone_raw' => $application->phone_raw,
                'whatsapp' => PhoneNumber::whatsapp($application->whatsapp_phone ?? $application->phone),
                'whatsapp_display' => PhoneNumber::display($application->whatsapp_phone),
                'requested_plan' => $application->requestedPlan?->only(['id', 'name']),
                'reviewer' => $application->reviewer?->name,
                'reviewed_at' => $application->reviewed_at?->toIso8601String(),
                'created_at' => $application->created_at?->toIso8601String(),
                'institution' => $application->institution?->only(['id', 'name', 'slug']),
                'slug_available' => $application->status === 'pending' ? $this->applications->slugAvailable($application->desired_slug, $application->id) : null,
            ],
            'duplicates' => $duplicates->map(fn ($d) => [...$d->only(['uuid', 'institution_name', 'status']), 'created_at' => $d->created_at?->toIso8601String()]),
            'plans' => Plan::query()->active()->orderBy('sort_order')->get(['id', 'name', 'trial_days']),
        ]);
    }

    public function approve(Request $request, InstitutionApplication $application): RedirectResponse
    {
        $data = $request->validate([
            'slug' => ['required', 'string', new InstitutionSlug],
            'plan_id' => ['required', 'exists:plans,id'],
            'trial_days' => ['required', 'integer', 'min:1', 'max:90'],
            'owner_name' => ['required', 'string', 'max:150'],
            'owner_email' => ['required', 'email', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = $this->applications->approve($application, $data, $request->user());

        return redirect()->route('admin.institutions.show', $result['institution'])
            ->with('toast', ['type' => 'success', 'message' => "{$result['institution']->name} approved. Trial started."])
            ->with('set_password_url', $result['set_password_url']);
    }

    public function reject(Request $request, InstitutionApplication $application): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'notify' => ['boolean'],
        ]);

        $this->applications->reject($application, $data['reason'], $request->user(), $request->boolean('notify', true));
        $this->toast('Application rejected.');

        return redirect()->route('admin.applications.index');
    }
}
