<?php

namespace App\Http\Controllers\Auth;

use App\Core\Auth\AnySchoolSignIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The one sign-in page for everybody, /login: mobile number, CNIC, email or username. The
 * password decides which school opens; right in several schools, the person picks one.
 */
class LoginController extends Controller
{
    /** The schools a right password opened, waiting for the person's choice (server side only). */
    private const CHOICE = 'login.choice';

    private const CHOICE_MINUTES = 5;

    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(LoginRequest $request, AnySchoolSignIn $signIn): RedirectResponse
    {
        $request->session()->forget(self::CHOICE);
        $users = $signIn->attempt((string) $request->input('login'), (string) $request->input('password'), $request, 'website');
        if (count($users) === 1) {
            return $this->signIn($request, $users[0], $request->boolean('remember'));
        }

        $request->session()->regenerate();
        $request->session()->put(self::CHOICE, [
            'accounts' => collect($users)->mapWithKeys(fn (User $u) => [$u->id => $this->fingerprint($u)])->all(),
            'remember' => $request->boolean('remember'),
            'until' => now()->addMinutes(self::CHOICE_MINUTES)->getTimestamp(),
        ]);

        return redirect()->route('login.school');
    }

    /** "Which school?" */
    public function chooseSchool(Request $request): Response|RedirectResponse
    {
        $users = $this->choices($request);
        if ($users->isEmpty()) {
            return $this->startAgain($request);
        }

        return Inertia::render('auth/choose-school', [
            'schools' => $users->map(fn (User $u) => [
                'slug' => $u->institution->slug,
                'name' => $u->institution->name,
                'city' => $u->institution->city,
                'logo_url' => $u->institution->logoUrl(),
                'role_label' => $u->roleLabel(),
            ])->values(),
        ]);
    }

    public function storeSchool(Request $request): RedirectResponse
    {
        $data = $request->validate(['school' => ['required', 'string', 'max:80']]);
        $choice = $request->session()->get(self::CHOICE);
        $users = $this->choices($request);
        if ($users->isEmpty()) {
            return $this->startAgain($request);
        }
        $user = $users->first(fn (User $u) => $u->institution->slug === $data['school']);
        if ($user === null) {
            // Its password was changed or the account switched off since; or a school that was never offered.
            $offered = User::query()->whereKey(array_keys($choice['accounts']))->whereRelation('institution', 'slug', $data['school'])->exists();

            return $offered ? $this->startAgain($request) : throw ValidationException::withMessages(['school' => 'Choose one of the schools shown.']);
        }

        return $this->signIn($request, $user, (bool) $choice['remember']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $slug = $user?->institution?->slug;

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();

        $to = $slug ? route('tenant.login', ['institution' => $slug]) : route('login');

        return redirect($to)->with('toast', ['type' => 'success', 'message' => 'You have been signed out.']);
    }

    private function signIn(Request $request, User $user, bool $remember): RedirectResponse
    {
        $request->session()->forget(self::CHOICE);
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        // A page asked for before signing in, but never another school's (that would be "not found").
        $intended = parse_url((string) $request->session()->get('url.intended'), PHP_URL_PATH) ?: '';
        if (preg_match('#^/app/([^/]+)#', $intended, $m) && $m[1] !== $user->institution?->slug) {
            $request->session()->forget('url.intended');
        }

        return redirect()->intended($user->homeUrl());
    }

    /**
     * The accounts still open to this choice: in time, same password as when it was checked, active,
     * not locked, school not closed.
     *
     * @return Collection<int, User>
     */
    private function choices(Request $request): Collection
    {
        $choice = $request->session()->get(self::CHOICE);
        if (! is_array($choice) || $choice['until'] < now()->getTimestamp()) {
            return collect();
        }

        return User::query()->with('institution')->whereKey(array_keys($choice['accounts']))->orderBy('id')->get()
            ->filter(fn (User $u) => $u->institution !== null && ! $u->institution->isClosed() && $u->isActive() && ! $u->isLocked()
                && hash_equals($choice['accounts'][$u->id], $this->fingerprint($u)))
            ->values();
    }

    private function startAgain(Request $request): RedirectResponse
    {
        $request->session()->forget(self::CHOICE);

        return redirect()->route('login')->with('status', 'Please sign in again.');
    }

    private function fingerprint(User $user): string
    {
        return hash('sha256', (string) $user->password);
    }
}
