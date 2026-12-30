<?php

namespace App\Http\Controllers\Tenant\Communication;

use App\Http\Controllers\Controller;
use App\Models\Communication\MessageTemplate;
use App\Modules\Communication\MessagingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller
{
    /** Extra placeholders in the result templates (filled from each student's result). */
    public const RESULT_PLACEHOLDERS = ['{exam_name}', '{obtained}', '{total}', '{percentage}', '{grade}', '{position}', '{result}', '{failed_list}', '{subject_marks}'];

    public const PLACEHOLDERS = ['{guardian_name}', '{student_name}', '{father_name}', '{class}', '{admission_no}', '{fee_due}', '{school_name}', '{date}', '{name}'];

    public function index(): Response
    {
        MessageTemplate::ensureDefaults();

        return Inertia::render('tenant/communication/templates', [
            'templates' => MessageTemplate::query()->orderByRaw('`key` is null')->orderBy('name')->get()->map(fn (MessageTemplate $t) => [
                'id' => $t->id, 'key' => $t->key, 'name' => $t->name, 'body_en' => $t->body_en, 'body_ur' => $t->body_ur,
                'parts_en' => MessagingService::segments((string) $t->body_en), 'parts_ur' => MessagingService::segments((string) $t->body_ur),
            ]),
            'placeholders' => self::PLACEHOLDERS,
            'resultPlaceholders' => [...array_values(array_diff(self::PLACEHOLDERS, ['{fee_due}', '{name}'])), ...self::RESULT_PLACEHOLDERS],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        MessageTemplate::query()->create($this->validated($request));
        $this->toast('Template added.');

        return back();
    }

    public function update(Request $request, MessageTemplate $template): RedirectResponse
    {
        $template->update($this->validated($request));
        $this->toast('Template saved.');

        return back();
    }

    public function destroy(MessageTemplate $template): RedirectResponse
    {
        if ($template->key) {
            return back()->withErrors(['template' => 'Built-in templates can be edited but not deleted.']);
        }
        $template->delete();
        $this->toast('Template deleted.');

        return back();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'body_en' => ['nullable', 'required_without:body_ur', 'string', 'max:1000'],
            'body_ur' => ['nullable', 'string', 'max:1000'],
        ]);

        return collect($data)->map(fn ($v) => is_string($v) ? trim($v) : $v)->all();
    }
}
