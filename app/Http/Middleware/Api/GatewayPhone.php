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
 */
class GatewayPhone
{
    public function __construct(private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();
        $phone = str_starts_with($token, 'gw_') ? SmsPhone::query()->withoutGlobalScopes()->where('token_hash', SmsPhone::hashToken($token))->first() : null;
        $school = $phone ? Institution::query()->find($phone->institution_id) : null;
        if (! $phone || ! $school || $school->status !== 'active') {
            return new JsonResponse(['message' => 'This phone is not connected to a school. Pair it again from SMS settings.'], 401);
        }
        $this->tenant->set($school);
        $request->attributes->set('sms_phone', $phone);

        return $next($request);
    }
}
