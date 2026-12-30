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
use Illuminate\Support\Facades\Validator;
use Throwable;

class ContactController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        // Honeypot: bots fill every field; people never see this one.
        if (filled($request->input('website'))) {
            return back()->with('contact_sent', true);
        }

        // Name, school and mobile are needed (we call back); email and message are optional.
        // A Pakistani mobile number also stops most foreign spam bots.
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120'],
            'institution' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', new PakistaniMobile],
            'email' => ['nullable', 'email', 'max:150'],
            'subject' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:3000'],
        ], [
            'name.required' => 'Please write your name.',
            'institution.required' => 'Please write the name of your school or institution.',
            'phone.required' => 'Please give your mobile number so we can call you back.',
        ]);
        if ($validator->fails()) {
            // Back to the form itself (not the top of the page), so the errors are in view.
            return redirect()->to(url()->previous().'#contact-form')->withErrors($validator)->withInput();
        }
        $data = $validator->validated();

        $message = ContactMessage::query()->create([
            ...$data,
            'message' => trim((string) ($data['message'] ?? '')),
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

        return redirect()->to(url()->previous().'#contact-form')->with('contact_sent', true);
    }
}
