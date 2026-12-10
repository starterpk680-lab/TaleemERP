<?php

namespace App\Http\Controllers\Tenant\Communication;

use App\Http\Controllers\Controller;
use App\Models\Communication\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The bell: latest notifications for the signed-in user. */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = UserNotification::query()->where('user_id', $request->user()->id);

        return response()->json([
            'items' => (clone $q)->latest('id')->limit(20)->get()->map(fn ($n) => ['id' => $n->id, 'type' => $n->type, 'title' => $n->title, 'body' => $n->body, 'url' => $n->url, 'read' => $n->read_at !== null, 'created_at' => $n->created_at?->toIso8601String()]),
            'unread' => (clone $q)->whereNull('read_at')->count(),
        ]);
    }

    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['nullable', 'array'], 'ids.*' => ['integer']]);
        UserNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')
            ->when($data['ids'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids))->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
