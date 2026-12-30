<?php

namespace App\Http\Controllers\Admin;

use App\Core\Audit\AuditLogger;
use App\Core\Phone\PhoneNumber;
use App\Core\Subscription\PlanLimits;
use App\Core\Subscription\SubscriptionService;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\InstitutionArchive;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Modules\Platform\Archive\SchoolClosure;
use App\Rules\PakistaniMobile;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InstitutionController extends Controller
{
    public function __construct(private SubscriptionService $subscriptions, private AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');
        $plan = $request->query('plan');

        $items = Institution::query()
            ->with('plan:id,name')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%")->orWhere('city', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ->when($status !== 'all', fn ($q) => $status === 'suspended' ? $q->where('status', 'suspended') : $q->where('status', 'active')->where('subscription_status', $status))
            ->when($plan, fn ($q) => $q->where('plan_id', $plan))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Institution $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'slug' => $i->slug,
                'type' => Institution::TYPE_LABELS[$i->type] ?? $i->type,
                'city' => $i->city,
                'plan' => $i->plan?->name,
                'status' => $i->status === 'active' ? ($i->subscription_status ?? 'locked') : $i->status,
                'ends_at' => $i->subscription_ends_at?->toIso8601String(),
                'created_at' => $i->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/institutions/index', [
            'items' => $items,
            'filters' => ['search' => $search, 'status' => $status, 'plan' => $plan],
            'plans' => Plan::query()->orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    public function show(Institution $institution, PlanLimits $limits, TenantContext $tenant): Response
    {
        $institution->load(['plan', 'owner', 'application:id,uuid']);
        $state = $this->subscriptions->stateFor($institution);

        $users = User::query()->where('institution_id', $institution->id)->with('roles:id,name')->orderByDesc('is_owner')->orderBy('name')->limit(50)->get();
        $branches = $tenant->bypass(fn () => Branch::query()->where('institution_id', $institution->id)->orderByDesc('is_main')->get());
        $activity = AuditLog::query()->forInstitution($institution->id)->latest('id')->limit(10)->get();
        $actorNames = User::query()->whereIn('id', $activity->pluck('user_id')->filter())->pluck('name', 'id');

        return Inertia::render('admin/institutions/show', [
            'institution' => [
                ...$institution->only(['id', 'name', 'slug', 'type', 'email', 'city', 'address', 'status', 'suspended_reason']),
                'phone' => PhoneNumber::display($institution->phone),
                'type_label' => Institution::TYPE_LABELS[$institution->type] ?? $institution->type,
                'plan' => $institution->plan?->only(['id', 'name']),
                'owner' => $institution->owner ? ['id' => $institution->owner->id, 'name' => $institution->owner->name, 'email' => $institution->owner->email, 'last_login_at' => $institution->owner->last_login_at?->toIso8601String()] : null,
                'application_uuid' => $institution->application?->uuid,
                'created_at' => $institution->created_at?->toIso8601String(),
                'login_url' => route('tenant.login', ['institution' => $institution->slug]),
                'closed_at' => $institution->closed_at?->toIso8601String(),
                'purge_after' => $institution->purge_after?->toIso8601String(),
                'close_reason' => $institution->close_reason,
            ],
            // Close / delete / backups (super admin with platform.institutions.delete).
            'closure' => request()->user()?->hasPermission('platform.institutions.delete') ? [
                'grace_days' => SchoolClosure::GRACE_DAYS,
                'backups' => InstitutionArchive::query()->where('original_institution_id', $institution->id)->latest('id')->limit(5)->get()
                    ->map(fn ($a) => ['id' => $a->id, 'kind' => $a->kind, 'status' => $a->status, 'bytes' => $a->bytes, 'created_at' => $a->created_at?->toIso8601String(), 'error' => $a->error]),
            ] : null,
            'subscription' => $state->toArray(),
            'usage' => $limits->usage($institution),
            'timeline' => Subscription::query()->where('institution_id', $institution->id)->with('plan:id,name', 'creator:id,name')->orderByDesc('ends_at')->get()
                ->map(fn (Subscription $s) => [
                    'id' => $s->id, 'type' => $s->type, 'plan' => $s->plan?->name, 'note' => $s->note, 'by' => $s->creator?->name,
                    'starts_at' => $s->starts_at->toIso8601String(), 'ends_at' => $s->ends_at->toIso8601String(),
                ]),
            'payments' => SubscriptionPayment::query()->where('institution_id', $institution->id)->latest()->limit(20)->get()
                ->map(fn (SubscriptionPayment $p) => [
                    'uuid' => $p->uuid, 'amount' => (float) $p->amount, 'method' => SubscriptionPayment::METHODS[$p->method] ?? $p->method,
                    'transaction_ref' => $p->transaction_ref, 'status' => $p->status, 'paid_on' => $p->paid_on?->toDateString(), 'duration_days' => $p->duration_days,
                ]),
            'users' => $users->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'username' => $u->username, 'user_type' => $u->user_type,
                'is_owner' => $u->is_owner, 'status' => $u->status, 'roles' => $u->roles->pluck('name'), 'last_login_at' => $u->last_login_at?->toIso8601String(),
            ]),
            'branches' => $branches->map(fn (Branch $b) => $b->only(['id', 'name', 'code', 'is_main', 'status', 'phone', 'address'])),
            'activity' => $activity->map(fn (AuditLog $l) => [
                'id' => $l->id, 'action' => $l->action, 'description' => $l->description,
                'subject' => $l->auditable_type ? class_basename($l->auditable_type) : null,
                'user' => $actorNames[$l->user_id] ?? null, 'created_at' => $l->created_at?->toIso8601String(),
            ]),
            'plans' => Plan::query()->active()->orderBy('sort_order')->get(['id', 'name']),
            'types' => Institution::TYPE_LABELS,
            'setPasswordUrl' => session('set_password_url'),
        ]);
    }

    public function update(Request $request, Institution $institution): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(Institution::TYPE_LABELS))],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $institution->update([...$data, 'phone' => PhoneNumber::normalize($data['phone'] ?? null)]);
        $this->toast('Institution details saved.');

        return back();
    }

    public function suspend(Request $request, Institution $institution): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $this->subscriptions->suspend($institution, $data['reason'], $request->user());
        $this->toast("{$institution->name} suspended. Data is preserved.", 'warning');

        return back();
    }

    public function reactivate(Request $request, Institution $institution): RedirectResponse
    {
        $this->subscriptions->reactivate($institution, $request->user());
        $this->toast("{$institution->name} reactivated.");

        return back();
    }

    public function extend(Request $request, Institution $institution): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['days', 'until'])],
            'days' => ['required_if:mode,days', 'nullable', 'integer', 'min:1', 'max:1830'],
            'until' => ['required_if:mode,until', 'nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $sub = $data['mode'] === 'days'
            ? $this->subscriptions->extend($institution, (int) $data['days'], null, Subscription::MANUAL, $data['note'] ?? 'Manual extension', $request->user())
            : $this->subscriptions->extendUntil($institution, CarbonImmutable::parse($data['until'], config('taleem.timezone'))->endOfDay(), $data['note'] ?? 'Manual extension', $request->user());

        $this->toast('Subscription extended until '.$sub->ends_at->timezone(config('taleem.timezone'))->format('d M Y').'.');

        return back();
    }

    public function changePlan(Request $request, Institution $institution): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['required', 'exists:plans,id']]);
        $this->subscriptions->changePlan($institution, Plan::query()->findOrFail($data['plan_id']), $request->user());
        $this->toast('Plan changed.');

        return back();
    }

    /** Only Super Admin creates branches (plan limit enforced). */
    public function storeBranch(Request $request, Institution $institution, PlanLimits $limits, TenantContext $tenant): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('branches', 'code')->where('institution_id', $institution->id)],
            'phone' => ['nullable', 'string', 'max:30', new PakistaniMobile],
            'address' => ['nullable', 'string', 'max:500'],
        ]);

        $limits->assertCanAdd($institution, 'branches');

        $tenant->runAs($institution, fn () => Branch::query()->create([
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'phone' => PhoneNumber::normalize($data['phone'] ?? null),
            'address' => $data['address'] ?? null,
            'is_main' => false,
            'status' => 'active',
        ]));

        $this->toast("Branch {$data['name']} created.");

        return back();
    }

    /** New 7-day set-password link for the owner (e.g. the first one expired). */
    public function ownerLink(Institution $institution): RedirectResponse
    {
        $owner = $institution->owner;
        abort_if($owner === null || $owner->email === null, 404);

        $token = Password::broker('invites')->createToken($owner);
        $this->audit->log('owner_link_created', $institution, 'New set-password link generated for owner', institutionId: $institution->id);

        return back()->with('set_password_url', route('welcome.show', ['token' => $token, 'email' => $owner->email]))
            ->with('toast', ['type' => 'success', 'message' => 'New set-password link created (valid 7 days).']);
    }

    /** Sign in as the institution owner to help them. Audited; banner shown. */
    public function impersonate(Request $request, Institution $institution): RedirectResponse
    {
        $owner = $institution->owner;
        abort_if($owner === null || ! $owner->isActive(), 404);

        $admin = $request->user();
        $this->audit->log('impersonation_started', $institution, "{$admin->name} started viewing as {$owner->name}", institutionId: $institution->id, userId: $admin->id);

        // Set before login so the Login listener knows this is not the owner signing in.
        $request->session()->put('impersonator_id', $admin->id);
        Auth::guard('web')->login($owner);
        $request->session()->regenerate();

        return redirect($owner->homeUrl());
    }
}
