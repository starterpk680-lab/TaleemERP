<?php

namespace App\Http\Controllers\Tenant\Academics;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    public function index(Request $request): Response
    {
        $usage = ClassSubject::query()->selectRaw('subject_id, count(*) as c')->groupBy('subject_id')->pluck('c', 'subject_id');
        $u = $request->user();

        return Inertia::render('tenant/academics/subjects', [
            'subjects' => Subject::query()->orderBy('name')->get()->map(fn (Subject $s) => [...$s->only(['id', 'name', 'code', 'type', 'is_optional']), 'classes' => (int) ($usage[$s->id] ?? 0)]),
            'types' => Subject::TYPES,
            'can' => ['create' => $u->hasPermission('subjects.create'), 'edit' => $u->hasPermission('subjects.edit'), 'delete' => $u->hasPermission('subjects.delete')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Subject::query()->create($this->validated($request));
        $this->toast('Subject added.');

        return back();
    }

    public function update(Request $request, Subject $subject): RedirectResponse
    {
        $subject->update($this->validated($request, $subject));
        $this->toast('Subject saved.');

        return back();
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        if (ClassSubject::query()->where('subject_id', $subject->id)->exists()) {
            return back()->withErrors(['subject' => 'This subject is assigned to classes. Remove it from those classes first.']);
        }
        $subject->delete();
        $this->toast('Subject deleted.');

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Subject $subject = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('subjects', 'code')->where('institution_id', app(TenantContext::class)->require()->id)->whereNull('deleted_at')->ignore($subject?->id)],
            'type' => ['required', Rule::in(array_keys(Subject::TYPES))],
            'is_optional' => ['boolean'],
        ]);
    }
}
