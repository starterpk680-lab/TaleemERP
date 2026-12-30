<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Push\PushService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** The user's signed-in phones: list them and sign any of them out. */
class DeviceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $current = $user->currentAccessToken()?->getKey();

        return response()->json(['data' => $user->tokens()->latest('last_used_at')->get()->map(fn (PersonalAccessToken $t) => self::row($t, $current))->values()]);
    }

    public function destroy(Request $request, int $device): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $deleted = $user->tokens()->whereKey($device)->delete();
        abort_if($deleted === 0, 404, 'Device not found.');

        return response()->json(['message' => 'Device signed out.']);
    }

    /**
     * Saves this phone's push address (Firebase token) on the current sign-in.
     * The same address is removed from any other sign-in, so a phone shared
     * by two people only gets the pushes of whoever is signed in on it.
     */
    public function pushToken(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:20', 'max:255', 'regex:/^[A-Za-z0-9_:\-]+$/']]);
        $current = $request->user()->currentAccessToken();
        abort_unless($current instanceof PersonalAccessToken, 400, 'Sign in from the app first.');
        // A Firebase address belongs to one app install, which may hold several
        // school accounts: keep it on those, but take it off other people's
        // old sign-ins in the same school.
        PersonalAccessToken::query()->where('push_token', $data['token'])->whereKeyNot($current->getKey())
            ->where('tokenable_type', $current->tokenable_type)
            ->whereIn('tokenable_id', User::query()->where('institution_id', $request->user()->institution_id)->whereKeyNot($request->user()->id)->select('id'))
            ->update(['push_token' => null, 'push_updated_at' => now()]);
        $current->forceFill(['push_token' => $data['token'], 'push_updated_at' => now()])->save();

        return response()->json(['push' => ['available' => app(PushService::class)->configured(), 'registered' => true]]);
    }

    public function forgetPushToken(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken();
        if ($current instanceof PersonalAccessToken) {
            $current->forceFill(['push_token' => null, 'push_updated_at' => now()])->save();
        }

        return response()->json(['push' => ['available' => app(PushService::class)->configured(), 'registered' => false]]);
    }

    /** @return array<string, mixed> */
    public static function row(PersonalAccessToken $t, mixed $currentId = null): array
    {
        return [
            'id' => $t->getKey(),
            'name' => self::once($t->name),
            'device_model' => self::once($t->getAttribute('device_model')),
            'os_version' => $t->getAttribute('os_version'),
            'app_version' => $t->getAttribute('app_version'),
            'last_used_at' => $t->last_used_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
            'current' => $currentId !== null && $t->getKey() === $currentId,
            'push' => filled($t->getAttribute('push_token')),
        ];
    }

    /** Some makers put their name in the model as well: "TECNO TECNO CN5" is a TECNO CN5. */
    private static function once(?string $phone): ?string
    {
        return $phone === null ? null : preg_replace('/^(\S+) (?=\1\b)/iu', '', $phone);
    }
}
