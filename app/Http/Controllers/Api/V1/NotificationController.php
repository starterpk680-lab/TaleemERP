<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Communication\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The app's notifications list (same items as the website bell). */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = UserNotification::query()->where('user_id', $request->user()->id);
        $items = (clone $q)->when($request->integer('before_id'), fn ($x, $id) => $x->where('id', '<', $id))->orderByDesc('id')->limit(31)->get();
        $more = $items->count() > 30;

        return response()->json([
            'data' => $items->take(30)->map(fn (UserNotification $n) => self::row($n))->values(),
            'unread' => (clone $q)->whereNull('read_at')->count(),
            'next_before_id' => $more ? $items->take(30)->last()->id : null,
        ]);
    }

    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:200'], 'ids.*' => ['integer']]);
        $n = UserNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')
            ->when($data['ids'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids))->update(['read_at' => now()]);

        return response()->json(['marked' => $n, 'unread' => UserNotification::query()->where('user_id', $request->user()->id)->whereNull('read_at')->count()]);
    }

    /** @return array<string, mixed> */
    public static function row(UserNotification $n): array
    {
        parse_str((string) parse_url((string) $n->url, PHP_URL_QUERY), $query);

        return [
            'id' => $n->id, 'type' => $n->type, 'title' => $n->title, 'body' => $n->body, 'url' => $n->url,
            'child' => isset($query['child']) && is_numeric($query['child']) ? (int) $query['child'] : null,
            'read' => $n->read_at !== null, 'created_at' => $n->created_at?->toIso8601String(),
        ];
    }
}
