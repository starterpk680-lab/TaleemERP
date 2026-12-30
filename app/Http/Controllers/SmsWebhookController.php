<?php

namespace App\Http\Controllers;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\MessageProvider;
use App\Models\Institution;
use App\Modules\Communication\MessagingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Delivery reports from SMS gateways: /webhooks/sms/{provider uuid}/{secret token}.
 * The token is random per gateway and compared in constant time; the Android
 * gateway's HMAC signature is also checked when a signing key is saved.
 */
class SmsWebhookController extends Controller
{
    public function __invoke(Request $request, string $provider, string $token, TenantContext $tenant, MessagingService $messaging): JsonResponse
    {
        $p = $tenant->bypass(fn () => MessageProvider::query()->where('uuid', $provider)->first());
        if (! $p || ! hash_equals($p->webhook_token, $token)) {
            return response()->json(['ok' => false], 404);
        }
        $institution = Institution::query()->find($p->institution_id);
        if (! $institution) {
            return response()->json(['ok' => false], 404);
        }

        return $tenant->runAs($institution, function () use ($p, $request, $messaging) {
            $payload = $request->isJson() ? (array) $request->json()->all() : $request->all();
            $parsed = MessagingService::driver($p)->parseWebhook($payload, $request->headers->all(), (string) $request->getContent());
            if (! $parsed) {
                return response()->json(['ok' => false, 'error' => 'Not understood'], 422);
            }
            [$id, $status, $error] = $parsed;
            $found = $messaging->applyDelivery($p, $id, $status, $error);

            return response()->json(['ok' => true, 'matched' => $found]);
        });
    }
}
