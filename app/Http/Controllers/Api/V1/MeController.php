<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Push\PushService;
use App\Core\Settings\InstitutionSettings;
use App\Core\Subscription\SubscriptionService;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Communication\ChatService;
use App\Modules\Portal\PortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Everything the app needs right after sign-in, in one small response:
 * who the user is, their school, what they are allowed to do (the app builds
 * its menus from this), branches, subscription state and, for parents and
 * students, the children they can see. Supports ETag so an unchanged answer
 * costs almost no data on 2G.
 */
class MeController extends Controller
{
    /**
     * The person's own switches (e.g. homework reminders) from the app. This is
     * the whole set: a switch that is left out is on, which is what they start
     * as. The app leaves out whatever is on, so turning one on arrives here as
     * nothing at all.
     */
    public function preferences(Request $request): JsonResponse
    {
        $data = $request->validate(collect(User::PREFERENCES)->mapWithKeys(fn ($k) => [$k => ['sometimes', 'boolean']])->all());
        $request->user()->savePreferences([...array_fill_keys(User::PREFERENCES, true), ...$data]);

        return response()->json(['preferences' => $request->user()->fresh()->preferenceValues()]);
    }

    public function __invoke(Request $request, TenantContext $tenant, BranchContext $branch, SubscriptionService $subscriptions, InstitutionSettings $settings, PortalService $portal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->noteVersion($request);
        $school = $tenant->require();
        $isPortal = in_array($user->user_type, [User::TYPE_PARENT, User::TYPE_STUDENT], true);

        $payload = [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'user_type' => $user->user_type,
                'is_owner' => (bool) $user->is_owner,
                'role_label' => $user->roleLabel(),
                'phone' => $user->phone,
                'email' => $user->email,
                'username' => $user->username,
                'must_change_password' => (bool) $user->must_change_password,
            ],
            'school' => [
                'slug' => $school->slug,
                'name' => $school->name,
                'type' => $school->type,
                'city' => $school->city,
                'logo_url' => $school->logoUrl(),
                'modules' => $school->enabledModules(),
                'attendance_mode' => $settings->get($school, 'attendance.mode', 'daily'),
                'timezone' => config('taleem.timezone', 'Asia/Karachi'),
                'website_url' => route('tenant.home', ['institution' => $school->slug]),
            ],
            'permissions' => array_keys($user->effectivePermissions()),
            'branches' => [
                'active_id' => $branch->id(),
                'items' => $request->attributes->get('api.branches', collect())->map(fn ($b) => ['id' => $b->id, 'name' => $b->name, 'is_main' => (bool) $b->is_main])->values(),
            ],
            'subscription' => $subscriptions->stateFor($school)->toArray(),
            'preferences' => $user->preferenceValues(),
            // Parent ↔ teacher chat: shown in the app only while the school has it on and this person may use it.
            'chat' => (function () use ($user) {
                $chat = app(ChatService::class);
                $on = $chat->enabled() && $chat->canUse($user);

                return ['enabled' => $on, 'can_monitor' => $on && $chat->canMonitor($user), 'unread' => $on ? $chat->unreadTotal($user) : 0];
            })(),
            'reminders' => collect($settings->all($school)['reminders'])->only(['evening', 'evening_time', 'morning', 'morning_time']),
            // Whether this school's server can send instant phone notifications at all.
            'push' => ['available' => app(PushService::class)->configured(), 'registered' => filled($user->currentAccessToken()?->getAttribute('push_token'))],
            'children' => $isPortal ? $portal->children($user)->map(fn (Student $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'admission_no' => $s->admission_no,
                'class' => $s->currentEnrollment?->label(),
                'status' => $s->status,
                'photo_url' => $s->photo ? route('api.v1.files.show', ['uuid' => $s->photo->uuid]) : null,
            ])->values() : [],
        ];

        $etag = '"'.sha1(json_encode($payload)).'"';
        if ($request->header('If-None-Match') === $etag) {
            return response()->json(null, 304)->setEtag(trim($etag, '"'));
        }

        return response()->json($payload)->setEtag(trim($etag, '"'))->header('Cache-Control', 'private, no-cache');
    }

    /** Which app the phone has now. The sign-in only knew the one from that day; updates came later. */
    private function noteVersion(Request $request): void
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken && preg_match('~^TaleemERP-Android/([0-9][0-9A-Za-z.\-]{0,19}) ~', (string) $request->userAgent(), $m)
            && ! str_starts_with($token->getAttribute('app_version').' ', $m[1].' ')) {
            $token->forceFill(['app_version' => $m[1]])->save();
        }
    }
}
