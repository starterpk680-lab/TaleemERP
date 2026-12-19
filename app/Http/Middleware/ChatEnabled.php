<?php

namespace App\Http\Middleware;

use App\Modules\Communication\ChatService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While the school has chat switched off, nothing about chats can be seen or sent. */
class ChatEnabled
{
    public function __construct(private ChatService $chat) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->chat->enabled()) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => 'Chat is switched off by the school.', 'code' => 'chat_off'], 403);
            }
            abort(404);
        }
        if (! $this->chat->canUse($request->user())) {
            abort(403, 'Chat is not available for your account.');
        }

        return $next($request);
    }
}
