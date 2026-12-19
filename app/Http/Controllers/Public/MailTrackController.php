<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Modules\Marketing\Outreach;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Throwable;

/**
 * Marketing email tracking. Always answers the same way (image / redirect to the home page),
 * whether the token is known or not, so nothing can be learned from it. No session, no cookies.
 */
class MailTrackController extends Controller
{
    /** 1×1 transparent GIF. */
    private const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    public function __construct(private Outreach $outreach) {}

    public function open(string $token): Response
    {
        try {
            $this->outreach->recordOpen($token);
        } catch (Throwable) {
            // Never break the image because of tracking.
        }

        return response(base64_decode(self::GIF), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function click(string $token): RedirectResponse
    {
        try {
            $this->outreach->recordClick($token);
        } catch (Throwable) {
        }

        return redirect()->away(rtrim((string) config('app.url'), '/').'/')->withHeaders(['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store']);
    }
}
