<?php

namespace App\Http\Controllers\Tenant\Academics;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\Period;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\TimetableEntry;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Response;

/** Weekly timetable per section, with teacher-clash detection. */
class TimetableController extends Controller
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings) {}

    public function show(Request $request): Response|JsonResponse
    {
        $sessions = AcademicSession::query()->ordered()->get(['id', 'name', 'is_current']);
        $sessionId = (int) ($request->query('session') ?: $sessions->firstWhere('is_current', true)?->id ?: $sessions->first()?->id);
        $sections = $this->sectionOptions();
        $mode = $request->query('teacher') ? 'teacher' : 'section';
        $sectionId = $mode === 'section' ? (int) ($request->query('section') ?: ($sections[0]['id'] ?? 0)) : 0;
        $teacherId = $mode === 'teacher' ? (int) $request->query('teacher') : 0;

        $section = $sectionId ? Section::query()->whereKey($sectionId)->whereHas('schoolClass')->with('schoolClass')->first() : null;
        $grid = $sessionId ? $this->grid($sessionId, $section, $teacherId ?: null) : [];

        // The app shows a timetable; it is changed on the website, which needs more for that.
        $forApp = $request->expectsJson() && ! $request->header('X-Inertia');

        return $this->respondPage($request, 'tenant/academics/timetable', array_filter([
            'sessions' => $sessions,
            'sections' => $sections,
            'teachers' => Employee::query()->active()->orderByDesc('is_teacher')->orderBy('name')->get(['id', 'name', 'designation', 'is_teacher']),
            'filters' => ['session' => $sessionId ?: null, 'section' => $section?->id, 'teacher' => $teacherId ?: null, 'mode' => $mode],
            'periods' => Period::query()->orderBy('sort_order')->get()->map(fn (Period $p) => ['id' => $p->id, 'name' => $p->name, 'starts_at' => substr($p->starts_at, 0, 5), 'ends_at' => substr($p->ends_at, 0, 5), 'is_break' => $p->is_break]),
            'days' => $this->days(),
            'entries' => $grid,
            // Subjects of this section's class, with their default teacher (Class subjects page)
            'classSubjects' => $section && $sessionId && ! $forApp
                ? ClassSubject::query()->where('session_id', $sessionId)->where('class_id', $section->class_id)->with('subject:id,name,code')->get()
                    ->map(fn (ClassSubject $cs) => ['subject_id' => $cs->subject_id, 'name' => $cs->subject?->name, 'code' => $cs->subject?->code, 'teacher_id' => $cs->teacher_id, 'periods_per_week' => $cs->periods_per_week])->values()
                : [],
            // Where every teacher is already busy, so clashes show before saving
            'busy' => $sessionId && ! $forApp ? TimetableEntry::query()->where('session_id', $sessionId)->whereNotNull('teacher_id')
                ->when($section, fn ($q) => $q->where('section_id', '!=', $section->id))
                ->with('section.schoolClass:id,name')->get()
                ->map(fn (TimetableEntry $e) => ['teacher_id' => $e->teacher_id, 'day' => $e->day_of_week, 'period_id' => $e->period_id, 'where' => $e->section?->label()])->values() : [],
            'canEdit' => $request->user()->hasPermission('timetable.edit') && $mode === 'section',
        ], fn ($key) => ! $forApp || ! in_array($key, ['busy', 'classSubjects'], true), ARRAY_FILTER_USE_KEY));
    }

    /** Save or clear one cell. */
    public function save(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'session_id' => ['required', TenantRules::exists('academic_sessions')],
            'section_id' => ['required', 'integer'],
            'day_of_week' => ['required', 'integer', Rule::in(array_keys($this->days()))],
            'period_id' => ['required', 'integer'],
            'subject_id' => ['nullable', TenantRules::exists('subjects')],
            'teacher_id' => ['nullable', TenantRules::exists('employees')],
            'room' => ['nullable', 'string', 'max:40'],
        ]);
        $section = Section::query()->whereKey($data['section_id'])->whereHas('schoolClass')->firstOrFail(); // active branch
        $period = Period::query()->findOrFail($data['period_id']);
        if ($period->is_break) {
            throw ValidationException::withMessages(['period_id' => 'Lessons cannot be placed in a break.']);
        }

        $key = ['session_id' => $data['session_id'], 'section_id' => $section->id, 'day_of_week' => $data['day_of_week'], 'period_id' => $period->id];

        DB::transaction(function () use ($data, $key) {
            if (empty($data['subject_id']) && empty($data['teacher_id'])) {
                TimetableEntry::query()->where($key)->delete();

                return;
            }
            if (! empty($data['teacher_id'])) {
                $clash = TimetableEntry::query()->where('session_id', $key['session_id'])->where('teacher_id', $data['teacher_id'])
                    ->where('day_of_week', $key['day_of_week'])->where('period_id', $key['period_id'])->where('section_id', '!=', $key['section_id'])
                    ->lockForUpdate()->with('section.schoolClass')->first();
                if ($clash) {
                    $who = Employee::query()->withoutGlobalScope('branch')->find($data['teacher_id'])?->name ?? 'This teacher';
                    throw ValidationException::withMessages(['teacher_id' => "{$who} is already teaching {$clash->section?->label()} at this time."]);
                }
            }
            TimetableEntry::query()->updateOrCreate($key, ['subject_id' => $data['subject_id'] ?? null, 'teacher_id' => $data['teacher_id'] ?? null, 'room' => $data['room'] ?? null]);
        });

        return back();
    }

    public function clear(Request $request): RedirectResponse
    {
        $data = $request->validate(['session_id' => ['required', TenantRules::exists('academic_sessions')], 'section_id' => ['required', 'integer']]);
        $section = Section::query()->whereKey($data['section_id'])->whereHas('schoolClass')->firstOrFail();
        $n = TimetableEntry::query()->where('session_id', $data['session_id'])->where('section_id', $section->id)->delete();
        $this->toast("Timetable cleared ({$n} lessons removed).");

        return back();
    }

    public function print(Request $request): View
    {
        $sessionId = (int) ($request->query('session') ?: AcademicSession::current()?->id);
        $session = AcademicSession::query()->findOrFail($sessionId);
        $section = $request->query('section') ? Section::query()->whereKey($request->query('section'))->whereHas('schoolClass')->with('schoolClass')->firstOrFail() : null;
        $teacher = $request->query('teacher') ? Employee::query()->findOrFail($request->query('teacher')) : null;
        abort_unless($section || $teacher, 404);

        $entries = collect($this->grid($session->id, $section, $teacher?->id))->keyBy(fn ($e) => $e['day'].'-'.$e['period_id']);

        return view('print.timetable', [
            'institution' => $this->tenant->require(),
            'title' => $section ? 'Class timetable · '.$section->label() : 'Teacher timetable · '.$teacher->name,
            'session' => $session,
            'periods' => Period::query()->orderBy('sort_order')->get(),
            'days' => $this->days(),
            'entries' => $entries,
            'mode' => $section ? 'section' : 'teacher',
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function grid(int $sessionId, ?Section $section, ?int $teacherId): array
    {
        if (! $section && ! $teacherId) {
            return [];
        }

        return TimetableEntry::query()->where('session_id', $sessionId)
            ->when($section, fn ($q) => $q->where('section_id', $section->id))
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->with(['subject:id,name,code', 'teacher:id,name', 'section.schoolClass:id,name'])->get()
            ->map(fn (TimetableEntry $e) => [
                'id' => $e->id, 'day' => $e->day_of_week, 'period_id' => $e->period_id, 'subject_id' => $e->subject_id, 'teacher_id' => $e->teacher_id, 'room' => $e->room,
                'subject' => $e->subject?->name, 'code' => $e->subject?->code, 'teacher' => $e->teacher?->name, 'section' => $e->section?->label(),
            ])->values()->all();
    }

    /** @return array<int, string> working days from Settings → Academic */
    private function days(): array
    {
        $working = $this->settings->get($this->tenant->require(), 'academic.working_days', [1, 2, 3, 4, 5, 6]);

        return collect(TimetableEntry::DAYS)->only($working)->all();
    }

    /** @return list<array{id: int, label: string, class_id: int}> */
    private function sectionOptions(): array
    {
        return SchoolClass::query()->ordered()->with('sections:id,class_id,name')->get()
            ->flatMap(fn (SchoolClass $c) => $c->sections->map(fn (Section $s) => ['id' => $s->id, 'label' => "{$c->name} – {$s->name}", 'class_id' => $c->id]))
            ->values()->all();
    }
}
