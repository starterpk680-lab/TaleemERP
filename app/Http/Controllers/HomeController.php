<?php

namespace App\Http\Controllers;

use App\Core\Phone\PhoneNumber;
use App\Support\Marketing\HomeContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Public marketing homepage (copy will move to the CMS in Phase 3). */
    public function index(): View
    {
        $contact = array_filter(config('taleem.contact', []));
        $whatsapp = isset($contact['whatsapp']) ? PhoneNumber::whatsapp(PhoneNumber::normalize($contact['whatsapp'])) : null;

        return view('public.home', [
            'content' => HomeContent::all(),
            // Registration opens in Phase 2; until then "Get started" leads to the contact section.
            'registerUrl' => Route::has('register') ? route('register') : null,
            'contact' => $contact,
            'whatsappUrl' => $whatsapp ? "https://wa.me/{$whatsapp}" : null,
            'social' => array_filter(config('taleem.social', [])),
            'legal' => [
                'privacy' => Route::has('privacy') ? route('privacy') : null,
                'terms' => Route::has('terms') ? route('terms') : null,
            ],
        ]);
    }

    /** Generic "take me to my dashboard" entry point. */
    public function dashboard(Request $request): RedirectResponse
    {
        return redirect($request->user()->homeUrl());
    }
}
