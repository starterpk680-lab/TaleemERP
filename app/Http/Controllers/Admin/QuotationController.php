<?php

namespace App\Http\Controllers\Admin;

use App\Core\Phone\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Models\Institution;
use App\Models\QuotationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class QuotationController extends Controller
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'open');
        $search = trim((string) $request->query('search', ''));

        $items = QuotationRequest::query()
            ->with(['plan:id,name', 'handler:id,name'])
            ->when($status === 'open', fn ($q) => $q->whereIn('status', ['new', 'contacted', 'pending']))
            ->when(! in_array($status, ['open', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('institution_name', 'like', "%{$search}%")->orWhere('contact_person', 'like', "%{$search}%")->orWhere('city', 'like', "%{$search}%")))
            ->latest()
            ->paginate(20)
            ->withQueryString()
            ->through(fn (QuotationRequest $q) => [
                ...$q->only(['uuid', 'institution_name', 'contact_person', 'email', 'city', 'students_estimate', 'branches', 'message', 'status', 'internal_notes']),
                'institution_type' => $q->institution_type ? (Institution::TYPE_LABELS[$q->institution_type] ?? $q->institution_type) : null,
                'phone' => PhoneNumber::display($q->phone),
                'whatsapp' => PhoneNumber::whatsapp($q->phone),
                'plan' => $q->plan?->name,
                'quoted_amount' => $q->quoted_amount !== null ? (float) $q->quoted_amount : null,
                'handler' => $q->handler?->name,
                'contacted_at' => $q->contacted_at?->toIso8601String(),
                'created_at' => $q->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/quotations/index', [
            'items' => $items,
            'filters' => ['status' => $status, 'search' => $search],
            'statuses' => QuotationRequest::STATUSES,
            'newCount' => QuotationRequest::query()->where('status', 'new')->count(),
        ]);
    }

    public function update(Request $request, QuotationRequest $quotation): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(QuotationRequest::STATUSES))],
            'quoted_amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $quotation->forceFill([
            'status' => $data['status'],
            'quoted_amount' => $data['quoted_amount'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null,
            'handled_by' => $request->user()->id,
            'contacted_at' => $quotation->contacted_at ?? ($data['status'] !== 'new' ? now() : null),
        ])->save();

        $this->toast('Quotation request updated.');

        return back();
    }
}
