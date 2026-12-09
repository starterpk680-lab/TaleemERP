<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    /** Public home (full CMS-driven marketing site arrives in Phase 3). */
    public function index(): View
    {
        return view('public.home');
    }

    /** Generic "take me to my dashboard" entry point. */
    public function dashboard(Request $request): RedirectResponse
    {
        return redirect($request->user()->homeUrl());
    }
}
