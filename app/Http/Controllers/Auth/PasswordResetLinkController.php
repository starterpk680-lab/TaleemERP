<?php

namespace App\Http\Controllers\Auth;

use App\Core\Auth\PasswordRequests;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/forgot-password', ['status' => $request->session()->get('status')]);
    }

    public function store(Request $request, PasswordRequests $requests): RedirectResponse
    {
        $request->mergeIfMissing(['login' => $request->input('email')]); // a page opened before this field was renamed
        $data = $request->validate(['login' => ['required', 'string', 'max:150']], ['login.required' => 'Enter your mobile number, CNIC, email or username.']);

        // Same answer whether or not the account exists (no account discovery).
        return back()->with('status', $requests->ask($data['login'], $request, 'website'));
    }
}
