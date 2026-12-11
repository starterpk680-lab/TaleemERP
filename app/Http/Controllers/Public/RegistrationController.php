<?php

namespace App\Http\Controllers\Public;

use App\Core\Phone\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\InstitutionApplication;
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
        $request->session()->flash('application_id', $application->id);

        return redirect()->route('register.done');
    }

    public function done(Request $request): Response
    {
        $app = ($id = $request->session()->get('application_id')) ? InstitutionApplication::query()->find($id) : null;

        return Inertia::render('public/register-done', [
            'reference' => $request->session()->get('application_ref'),
            'application' => $app ? self::statusRow($app) : null,
            'contact' => self::contact(),
        ]);
    }

    /** "Where is my application?" — needs both the application number and the email, so nobody can look up someone else's. */
    public function status(Request $request): Response
    {
        return Inertia::render('public/register-status', ['application' => null, 'contact' => self::contact(), 'notFound' => false]);
    }

    public function lookup(Request $request): Response
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:20'], 'email' => ['required', 'email', 'max:150']]);
        $suffix = strtolower(preg_replace('/^TE-?/i', '', trim($data['reference'])));
        $app = preg_match('/^[0-9a-z]{8}$/', $suffix)
            ? InstitutionApplication::query()->where('uuid', 'like', '%'.$suffix)->whereRaw('lower(email) = ?', [strtolower(trim($data['email']))])->latest('id')->first()
            : null;

        return Inertia::render('public/register-status', ['application' => $app ? self::statusRow($app) : null, 'contact' => self::contact(), 'notFound' => $app === null, 'reference' => $data['reference']]);
    }

    /** @return array<string, mixed> Real status only: no invented numbers. */
    private static function statusRow(InstitutionApplication $a): array
    {
        return [
            'reference' => $a->reference(),
            'institution' => $a->institution_name,
            'contact_person' => $a->contact_person,
            'phone' => PhoneNumber::display($a->phone),
            'email' => $a->email,
            'status' => $a->status,
            'submitted_at' => $a->created_at?->toIso8601String(),
            // Applications waiting that were sent before this one.
            'ahead' => $a->status === InstitutionApplication::PENDING
                ? InstitutionApplication::query()->where('status', InstitutionApplication::PENDING)->where('id', '<', $a->id)->count()
                : 0,
        ];
    }

    /** @return array<string, string|null> */
    private static function contact(): array
    {
        $c = array_filter(config('taleem.contact', []));
        $wa = isset($c['whatsapp']) ? PhoneNumber::whatsapp(PhoneNumber::normalize($c['whatsapp'])) : null;

        return ['phone' => $c['phone'] ?? null, 'email' => $c['email'] ?? null, 'whatsapp' => $wa ? "https://wa.me/{$wa}" : null];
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
