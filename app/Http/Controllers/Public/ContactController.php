<?php

namespace App\Http\Controllers\Public;

use App\Core\Phone\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\User;
use App\Notifications\ContactMessageReceived;
use App\Rules\PakistaniMobile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Throwable;

class ContactController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        // Honeypot: bots fill every field; people never see this one.
        if (filled($request->input('website'))) {
            return back()->with('contact_sent', true);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:30', new PakistaniMobile],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:150'],
            'institution' => ['nullable', 'string', 'max:150'],
            'subject' => ['nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ], [
            'phone.required_without' => 'Please give a mobile number or an email address so we can reply.',
            'email.required_without' => 'Please give a mobile number or an email address so we can reply.',
        ]);

        $message = ContactMessage::query()->create([
            ...$data,
            'phone' => PhoneNumber::normalize($data['phone'] ?? null),
            'email' => isset($data['email']) ? strtolower($data['email']) : null,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 250),
        ]);

        try {
            Notification::send(User::query()->where('user_type', User::TYPE_SUPER_ADMIN)->whereNull('institution_id')->where('status', User::STATUS_ACTIVE)->get(), new ContactMessageReceived($message));
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->to(url()->previous().'#contact')->with('contact_sent', true);
    }
}
