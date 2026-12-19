<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** Generic "take me to my dashboard" entry point. */
    public function dashboard(Request $request): RedirectResponse
    {
        return redirect($request->user()->homeUrl());
    }
}
