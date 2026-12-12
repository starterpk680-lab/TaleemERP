<?php

namespace App\Http\Controllers\Auth;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Api\V1\WebLinkController;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/** Opens a page of the school's website from the app, signed in (one-time link from the app). */
class AppHandoffController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenant, string $token): RedirectResponse
    {
        $school = $tenant->require();
        $entry = Cache::pull('weblink:'.hash('sha256', $token));
        $user = is_array($entry) && (int) $entry['institution'] === $school->id ? User::query()->find($entry['user']) : null;
        if ($user === null || $user->institution_id !== $school->id || ! $user->isActive()) {
            return redirect()->route('tenant.login', ['institution' => $school->slug])
                ->with('status', 'That link from the app has expired. Please sign in, or tap "Open on website" in the app again.');
        }
        if (Auth::guard('web')->id() !== $user->id) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            app(AuditLogger::class)->log('login', $user, 'Signed in on the website from the app', institutionId: $school->id, userId: $user->id);
        }
        // App mode: the page is shown inside the app, so the website's own sidebar/header are hidden.
        $request->session()->put('app_embed', (bool) ($entry['embed'] ?? false));
        $to = WebLinkController::safePath((string) $entry['to']);

        return redirect($to === '' ? $user->homeUrl() : url("/app/{$school->slug}/{$to}"));
    }
}
