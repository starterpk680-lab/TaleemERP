<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\Plan;
use App\Modules\Platform\Services\ApplicationService;
use App\Rules\InstitutionSlug;
use App\Rules\PakistaniMobile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Public institution registration (creates a pending application). */
class RegistrationController extends Controller
{
    public function __construct(private ApplicationService $applications) {}

    public function create(Request $request): Response
    {
        return Inertia::render('public/register', [
            'plans' => Plan::query()->publicOrdered()->get(['id', 'name', 'slug', 'description'])->toArray(),
            'types' => Institution::TYPE_LABELS,
            'selectedPlan' => $request->query('plan'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Honeypot: real people never fill this hidden field.
        if (filled($request->input('website'))) {
            return redirect()->route('register.done');
        }

        $data = $request->validate([
            'institution_name' => ['required', 'string', 'min:3', 'max:150'],
            'institution_type' => ['required', Rule::in(array_keys(Institution::TYPE_LABELS))],
            'desired_slug' => ['required', 'string', new InstitutionSlug],
            'contact_person' => ['required', 'string', 'max:120'],
            'designation' => ['nullable', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:30', new PakistaniMobile],
            'whatsapp_phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'email' => ['required', 'email', 'max:150'],
            'city' => ['required', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:500'],
            'student_count_estimate' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'staff_count_estimate' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'branch_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'requested_plan_id' => ['nullable', Rule::exists('plans', 'id')->where('status', 'active')->where('is_public', true)],
            'message' => ['nullable', 'string', 'max:2000'],
            'agree' => ['accepted'],
        ], [
            'agree.accepted' => 'Please confirm that the information is correct and we may contact you.',
        ]);

        if (! $this->applications->slugAvailable($data['desired_slug'])) {
            return back()->withErrors(['desired_slug' => 'This address is already taken. Please choose another.'])->withInput();
        }

        $application = $this->applications->submit($data, $request->ip(), $request->userAgent());
        $request->session()->flash('application_ref', $application->reference());

        return redirect()->route('register.done');
    }

    public function done(Request $request): Response
    {
        return Inertia::render('public/register-done', ['reference' => $request->session()->get('application_ref')]);
    }

    /** Live availability check for the institution address field. */
    public function slugCheck(Request $request): JsonResponse
    {
        $slug = Str::slug((string) $request->query('slug'));
        $valid = (bool) preg_match('/^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/', $slug) && ! str_contains($slug, '--');

        return response()->json([
            'slug' => $slug,
            'valid' => $valid,
            'available' => $valid && $this->applications->slugAvailable($slug),
        ]);
    }
}
