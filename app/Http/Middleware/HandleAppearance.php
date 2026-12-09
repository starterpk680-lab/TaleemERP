<?php

namespace App\Http\Middleware;

use App\Core\Appearance\AppearanceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/** Shares the light/dark preference and the design-token CSS with the root view. */
class HandleAppearance
{
    public function __construct(private AppearanceService $appearance) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tokens = $this->appearance->tokens();
        $default = $tokens['theme']['default'];
        $cookie = $request->cookie('appearance');
        $mode = $tokens['theme']['allow_toggle'] && in_array($cookie, ['light', 'dark', 'system'], true) ? $cookie : $default;

        View::share('appearance', $mode);
        View::share('tokenCss', AppearanceService::toCss($tokens));
        View::share('tokenAttrs', [
            'data-button' => $tokens['shape']['button_style'],
            'data-card' => $tokens['shape']['card_style'],
            'data-input' => $tokens['shape']['input_style'],
        ]);

        return $next($request);
    }
}
