<?php

namespace App\Http\Middleware\Api;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\SmsPhone;
use App\Models\Institution;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a paired SMS phone in. It sends its own long random key (only a hash
 * is stored); the school comes from the phone record, never from the request.
 *
 * App versions already installed erase their connection on any 401, so 401 is only for a phone
 * that really was removed. `code` tells newer versions what happened.
 */
class GatewayPhone
{
    public function __construct(private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        if ($token === '') { // the app always sends its key: the hosting dropped the header
            return $this->refuse(403, 'key_missing', 'The website did not receive this phone\'s key. The phone keeps trying.');
        }
        $phone = str_starts_with($token, 'gw_') ? SmsPhone::query()->withoutGlobalScopes()->where('token_hash', SmsPhone::hashToken($token))->first() : null;
        $school = $phone ? Institution::withPlatform()->find($phone->institution_id) : null;
        if (! $phone || ! $school) {
            return $this->refuse(401, 'phone_removed', 'This phone is not connected to a school. Pair it again from SMS settings.');
        }
        if (! $school->isActive()) {
            return $this->refuse(403, 'school_paused', 'The school\'s account is paused. SMS are sent again when it is active; the phone stays connected.');
        }
        $this->tenant->set($school);
        $request->attributes->set('sms_phone', $phone);

        return $next($request);
    }

    private function refuse(int $status, string $code, string $message): JsonResponse
    {
        return new JsonResponse(['code' => $code, 'message' => $message], $status);
    }
}
