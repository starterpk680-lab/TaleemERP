<?php

namespace App\Http\Controllers\Api\V1;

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

    /** @return array<string, mixed> */
    public static function row(PersonalAccessToken $t, mixed $currentId = null): array
    {
        return [
            'id' => $t->getKey(),
            'name' => $t->name,
            'device_model' => $t->getAttribute('device_model'),
            'os_version' => $t->getAttribute('os_version'),
            'app_version' => $t->getAttribute('app_version'),
            'last_used_at' => $t->last_used_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
            'current' => $currentId !== null && $t->getKey() === $currentId,
        ];
    }
}
