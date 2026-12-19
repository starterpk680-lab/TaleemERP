<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Marketing\MarketingProspect;
use App\Modules\Marketing\Outreach;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The link at the bottom of every marketing email, and Gmail's one-click unsubscribe. */
class UnsubscribeController extends Controller
{
    public function __construct(private Outreach $outreach) {}

    public function show(string $token): Response
    {
        $p = MarketingProspect::query()->where('unsubscribe_token', $token)->first();

        return response()->view('public.unsubscribe', ['token' => $token, 'found' => $p !== null, 'done' => $p?->status === 'unsubscribed', 'school' => $p?->school_name], $p ? 200 : 404);
    }

    /** Works from the page's button and from Gmail/Yahoo's one-click (no session, no CSRF). */
    public function store(Request $request, string $token): Response
    {
        $p = $this->outreach->unsubscribe($token);
        if ($request->input('List-Unsubscribe') === 'One-Click' || ! $request->acceptsHtml()) {
            return response('', $p ? 200 : 404);
        }

        return response()->view('public.unsubscribe', ['token' => $token, 'found' => $p !== null, 'done' => $p !== null, 'school' => $p?->school_name], $p ? 200 : 404);
    }
}
