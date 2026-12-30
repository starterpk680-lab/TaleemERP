<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Core\Phone\PhoneNumber;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Website contact form inbox. */
class MessageController extends Controller
{
    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'open');
        $search = trim((string) $request->query('search', ''));

        $items = ContactMessage::query()
            ->when($status === 'open', fn ($q) => $q->whereIn('status', ['new', 'read']))
            ->when(! in_array($status, ['open', 'all'], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('institution', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")->orWhere('message', 'like', "%{$search}%")))
            ->with('handler:id,name')->latest()->paginate(20)->withQueryString()
            ->through(fn (ContactMessage $m) => [
                ...$m->only(['uuid', 'name', 'email', 'institution', 'subject', 'message', 'status', 'internal_notes']),
                'phone' => PhoneNumber::display($m->phone),
                'whatsapp' => PhoneNumber::whatsapp($m->phone),
                'handler' => $m->handler?->name,
                'created_at' => $m->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/cms/messages', [
            'items' => $items,
            'filters' => ['status' => $status, 'search' => $search],
            'statuses' => ContactMessage::STATUSES,
            'newCount' => ContactMessage::query()->where('status', 'new')->count(),
        ]);
    }

    public function update(Request $request, ContactMessage $message): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ContactMessage::STATUSES))],
            'internal_notes' => ['nullable', 'string', 'max:3000'],
        ]);
        $message->forceFill([...$data, 'handled_by' => $request->user()->id])->save();
        $this->toast('Message updated.');

        return back();
    }
}
