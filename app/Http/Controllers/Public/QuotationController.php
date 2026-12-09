<?php

namespace App\Http\Controllers\Public;

use App\Core\Phone\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\QuotationRequest;
use App\Rules\PakistaniMobile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Public "Request a quote" form; prices are never shown publicly. */
class QuotationController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('public/quote', [
            'plans' => Plan::query()->publicOrdered()->get(['id', 'name', 'slug', 'description', 'features', 'max_students', 'max_branches'])->toArray(),
            'types' => Institution::TYPE_LABELS,
            'selectedPlan' => $request->query('plan'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return redirect()->route('quote.done');
        }

        $data = $request->validate([
            'plan_id' => ['nullable', Rule::exists('plans', 'id')->where('status', 'active')->where('is_public', true)],
            'institution_name' => ['required', 'string', 'min:3', 'max:150'],
            'institution_type' => ['nullable', Rule::in(array_keys(Institution::TYPE_LABELS))],
            'contact_person' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30', new PakistaniMobile],
            'email' => ['nullable', 'email', 'max:150'],
            'city' => ['nullable', 'string', 'max:80'],
            'students_estimate' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'branches' => ['nullable', 'integer', 'min:1', 'max:100'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $quote = new QuotationRequest([
            ...$data,
            'phone' => PhoneNumber::normalize($data['phone']),
            'phone_raw' => $data['phone'],
            'email' => isset($data['email']) ? strtolower($data['email']) : null,
            'ip_address' => $request->ip(),
        ]);
        $quote->status = 'new';
        $quote->save();

        return redirect()->route('quote.done');
    }

    public function done(): Response
    {
        return Inertia::render('public/quote-done');
    }
}
