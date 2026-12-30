<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

abstract class Controller
{
    /** Flash a toast message shown by the frontend after the redirect. */
    protected function toast(string $message, string $type = 'success'): void
    {
        session()->flash('toast', ['type' => $type, 'message' => $message]);
    }

    /**
     * Finishes a write action. The website gets a toast and goes back (or to
     * [redirect]); the app (JSON) gets the same message plus [data]. So the
     * website and the app share one set of rules, checks and messages.
     *
     * @param  array<string, mixed>  $data
     */
    protected function respondDone(Request $request, string $message, array $data = [], ?RedirectResponse $redirect = null, int $status = 200): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, ...$data], $status);
        }
        $this->toast($message);

        return $redirect ?? back();
    }

    /**
     * Shows a page. The website gets the Inertia page; the app (JSON, from
     * /api/v1) gets the same props. One query, one set of permission checks.
     *
     * @param  array<string, mixed>  $props
     */
    protected function respondPage(Request $request, string $component, array $props): Response|JsonResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(array_map(fn ($v) => $v instanceof \Closure ? $v() : $v, $props));
        }

        return Inertia::render($component, $props);
    }
}
