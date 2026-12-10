<?php

namespace App\Http\Controllers\Tenant\Portal;

use App\Core\Phone\PhoneNumber;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Exams\ResultController;
use App\Http\Controllers\Tenant\Fees\CollectionController;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\Period;
use App\Models\Academics\TimetableEntry;
use App\Models\Attendance\PeriodAttendance;
use App\Models\Attendance\StudentAttendance;
use App\Models\Branch;
use App\Models\Communication\Notice;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamResult;
use App\Models\Extras\Homework;
use App\Models\Extras\HomeworkCheck;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\StoredFile;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Attendance\PeriodAttendanceService;
use App\Modules\Communication\NotificationService;
use App\Modules\Portal\PortalService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Student & parent portal. Every page works on one child chosen from the user's
 * own linked children (PortalService); nothing is looked up by an id the user
 * could change to reach another family's records.
 */
class PortalController extends Controller
{
    public function __construct(private TenantContext $tenant, private PortalService $portal) {}

    private function page(Request $request, string $component, ?Student $child, array $props = []): Response
    {
        $inst = $this->tenant->require();

        return Inertia::render($component, $props + [
            'portal' => [
                'children' => $this->portal->children($request->user())->map(fn ($s) => PortalService::childRow($s))->values(),
                'child' => $child ? PortalService::childRow($child) : null,
                'modules' => ['fees' => $inst->hasModule('fees'), 'exams' => $inst->hasModule('exams'), 'homework' => $inst->hasModule('homework'), 'notices' => $inst->hasModule('communication'), 'events' => $inst->hasModule('events')],
            ],
        ]);
    }

    private function requireChild(Request $request): Student
    {
        $child = $this->portal->child($request);
        abort_unless($child, 404);

        return $child;
    }

    public function home(Request $request): Response
    {
        $child = $this->portal->child($request);
        if (! $child) {
            return $this->page($request, 'portal/home', null, ['summary' => null, 'notices' => $this->noticeRows($request, collect()), 'today' => [], 'homework' => []]);
        }
        $inst = $this->tenant->require();
        $today = LocalDate::today();
        $e = $child->currentEnrollment;
        $children = $this->portal->children($request->user());

        return $this->page($request, 'portal/home', $child, [
            'summary' => $this->summary($child),
            // Every child of the family at a glance (parents with more than one child).
            'family' => $children->count() > 1 ? $children->map(fn ($c) => PortalService::childRow($c) + $this->summary($c) + ['homework_due' => $inst->hasModule('homework') ? count($this->homeworkRows($c, $today->toDateString(), 50)) : null])->values() : [],
            'today' => $e ? $this->timetable($child, (int) $today->isoWeekday()) : [],
            'homework' => $inst->hasModule('homework') ? $this->homeworkRows($child, $today->toDateString(), 5) : [],
            'notices' => $this->noticeRows($request, collect([$child]), 3),
        ]);
    }

    public function timetable(Student $child, ?int $day = null): array
    {
        $e = $child->currentEnrollment;
        if (! $e) {
            return [];
        }

        return TimetableEntry::query()->where('session_id', $e->session_id)->where('section_id', $e->section_id)->when($day, fn ($q) => $q->where('day_of_week', $day))
            ->with(['period' => fn ($q) => $q->withoutGlobalScope('branch'), 'subject:id,name', 'teacher' => fn ($q) => $q->withoutGlobalScope('branch')->select('id', 'name')])->get()
            ->sortBy(fn ($t) => [$t->day_of_week, $t->period?->sort_order])->values()
            ->map(fn ($t) => ['day' => $t->day_of_week, 'period_id' => $t->period_id, 'period' => $t->period?->name, 'time' => substr((string) $t->period?->starts_at, 0, 5).'–'.substr((string) $t->period?->ends_at, 0, 5), 'subject' => $t->subject?->name, 'teacher' => $t->teacher?->name, 'room' => $t->room])->all();
    }

    public function timetablePage(Request $request, InstitutionSettings $settings): Response
    {
        $child = $this->requireChild($request);
        $periods = Period::query()->withoutGlobalScope('branch')->where('branch_id', $child->branch_id)->orderBy('sort_order')->get(['id', 'name', 'starts_at', 'ends_at', 'is_break']);

        return $this->page($request, 'portal/timetable', $child, [
            'entries' => $this->timetable($child),
            'periods' => $periods->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'time' => substr((string) $p->starts_at, 0, 5).'–'.substr((string) $p->ends_at, 0, 5), 'is_break' => (bool) $p->is_break]),
            'days' => array_values(array_map('intval', $settings->get($this->tenant->require(), 'academic.working_days', [1, 2, 3, 4, 5, 6]))),
            'today' => (int) LocalDate::today()->isoWeekday(),
        ]);
    }

    public function attendance(Request $request): Response
    {
        $child = $this->requireChild($request);
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? CarbonImmutable::createFromFormat('!Y-m', $request->query('month')) : LocalDate::today()->startOfMonth();
        $records = StudentAttendance::query()->where('student_id', $child->id)->whereBetween('date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])->get(['date', 'status', 'remark']);
        $session = AcademicSession::current();
        $service = app(AttendanceService::class);

        return $this->page($request, 'portal/attendance', $child, [
            'month' => $month->format('Y-m'),
            'days' => $records->mapWithKeys(fn ($r) => [$r->date->toDateString() => ['status' => $r->status, 'remark' => $r->remark]]),
            'monthTotals' => $service->studentTotals($child->id, $month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()),
            'sessionTotals' => $session ? $service->studentTotals($child->id, $session->starts_on->toDateString(), LocalDate::today()->toDateString()) : null,
            'session' => $session?->name,
            'today' => LocalDate::today()->toDateString(),
            // Period-wise attendance: classes missed this month (Settings → Attendance mode).
            'missedPeriods' => app(PeriodAttendanceService::class)->enabled()
                ? PeriodAttendance::query()->where('student_id', $child->id)->whereBetween('date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])->where('status', 'absent')
                    ->with(['sheet' => fn ($q) => $q->withoutGlobalScope('branch')->with(['period', 'subject:id,name'])])->orderBy('date')->get()
                    ->map(fn ($r) => ['date' => $r->date->toDateString(), 'period' => $r->sheet?->period?->name, 'subject' => $r->sheet?->subject?->name])->values()
                : null,
        ]);
    }

    public function homework(Request $request): Response
    {
        abort_unless($this->tenant->require()->hasModule('homework'), 404);
        $child = $this->requireChild($request);

        return $this->page($request, 'portal/homework', $child, [
            'upcoming' => $this->homeworkRows($child, LocalDate::today()->toDateString(), 50),
            'past' => $this->homeworkRows($child, LocalDate::today()->subDays(30)->toDateString(), 50, LocalDate::today()->subDay()->toDateString()),
            'today' => LocalDate::today()->toDateString(),
        ]);
    }

    public function results(Request $request): Response
    {
        abort_unless($this->tenant->require()->hasModule('exams'), 404);
        $child = $this->requireChild($request);

        return $this->page($request, 'portal/results', $child, [
            'results' => $this->publishedResults($child)->map(fn (ExamResult $r) => [
                'exam_id' => $r->exam_id, 'exam' => $r->exam->name, 'session' => $r->exam->session?->name, 'date' => $r->exam->start_date?->toDateString(),
                'obtained' => $r->obtained, 'total' => $r->total, 'percentage' => $r->percentage, 'grade' => $r->grade, 'result' => $r->result,
                'position_class' => $r->position_class, 'position_section' => $r->position_section, 'attendance' => $r->attendance, 'remarks' => $r->remarks,
                'subjects' => collect($r->subjects)->map(fn ($s) => ['subject' => $s['subject'], 'total' => $s['total'], 'obtained' => $s['obtained'], 'absent' => $s['absent'], 'grade' => $s['grade'], 'pass' => $s['pass'], 'entered' => $s['entered']])->values(),
            ])->values(),
        ]);
    }

    /** Report card of a published exam for the selected child. */
    public function reportCard(Request $request, int $exam, ResultController $cards): View|HttpResponse
    {
        abort_unless($this->tenant->require()->hasModule('exams'), 404);
        $child = $this->requireChild($request);
        $model = Exam::query()->withoutGlobalScope('branch')->whereNotNull('published_at')->findOrFail($exam);
        $results = ExamResult::query()->where('exam_id', $model->id)->where('student_id', $child->id)->with(['student' => fn ($q) => $q->withoutGlobalScope('branch')])->get();
        abort_if($results->isEmpty(), 404);

        return $cards->render($model, $results, $request->boolean('pdf'));
    }

    public function fees(Request $request): Response
    {
        abort_unless($this->tenant->require()->hasModule('fees'), 404);
        $child = $this->requireChild($request);
        $invoices = FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $child->id)->where('status', '!=', 'cancelled')->with('items')->orderByDesc('due_date')->orderByDesc('id')->limit(36)->get();
        $payments = FeePayment::query()->withoutGlobalScope('branch')->where('student_id', $child->id)->where('status', 'valid')->orderByDesc('paid_on')->orderByDesc('id')->limit(50)->get();
        $today = LocalDate::today()->toDateString();

        return $this->page($request, 'portal/fees', $child, [
            'totals' => $this->feeTotals($child),
            'invoices' => $invoices->map(fn (FeeInvoice $i) => [
                'id' => $i->id, 'invoice_no' => $i->invoice_no, 'title' => $i->title, 'period' => $i->period, 'due_date' => $i->due_date?->toDateString(), 'total' => (float) $i->total, 'paid' => (float) $i->paid,
                'balance' => $i->balance(), 'status' => $i->balance() > 0 && $i->due_date && $i->due_date->toDateString() < $today ? 'overdue' : $i->status,
                'items' => $i->items->map(fn ($x) => ['name' => $x->description, 'amount' => (float) $x->net])->values(),
            ]),
            'receipts' => $payments->groupBy('receipt_group')->map(fn ($g) => ['group' => $g->first()->receipt_group, 'receipt_no' => $g->first()->receipt_no, 'paid_on' => $g->first()->paid_on?->toDateString(), 'amount' => round($g->sum('amount'), 2), 'method' => FeePayment::METHODS[$g->first()->method] ?? $g->first()->method])->values(),
        ]);
    }

    /** A receipt of the selected child (print or ?pdf=1). */
    public function receipt(Request $request, string $group, CollectionController $collection, InstitutionSettings $settings, BranchContext $branch): View|HttpResponse
    {
        abort_unless($this->tenant->require()->hasModule('fees'), 404);
        $child = $this->requireChild($request);
        $payment = FeePayment::query()->withoutGlobalScope('branch')->where('receipt_group', $group)->where('status', 'valid')->first();
        abort_unless($payment && $payment->student_id === $child->id, 404);
        // A family receipt may cover siblings: only allow it if every child on it is the user's.
        $mine = $this->portal->children($request->user())->pluck('id');
        abort_if(FeePayment::query()->withoutGlobalScope('branch')->where('receipt_group', $group)->pluck('student_id')->diff($mine)->isNotEmpty(), 404);

        $previous = $branch->get();
        $branch->set(Branch::query()->find($child->branch_id));
        try {
            $data = $collection->receiptData($group, $settings, $request->query('size', 'a5'));
        } finally {
            $branch->set($previous);
        }
        if (! $request->boolean('pdf')) {
            return view('print.fee-receipt', $data);
        }
        $html = view('print.fee-receipt', [...$data, 'pdf' => true])->render();
        $dir = storage_path('app/mpdf');
        is_dir($dir) || mkdir($dir, 0775, true);
        $thermal = $data['size'] === 'thermal';
        $m = new Mpdf(['tempDir' => $dir, 'format' => $thermal ? [80, 230] : strtoupper($data['size']), 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 6, 'margin_bottom' => 6, 'default_font' => 'dejavusans']);
        $m->WriteHTML($html);

        return response($m->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="receipt-'.preg_replace('/[^A-Za-z0-9-]/', '', $group).'.pdf"']);
    }

    public function notices(Request $request): Response
    {
        abort_unless($this->tenant->require()->hasModule('communication'), 404);
        $child = $this->portal->child($request);

        return $this->page($request, 'portal/notices', $child, ['notices' => $this->noticeRows($request, $this->portal->children($request->user()), 50)]);
    }

    public function profile(Request $request): Response
    {
        $child = $this->requireChild($request);
        $child->load('guardians');
        $e = $child->currentEnrollment;

        return $this->page($request, 'portal/profile', $child, [
            'profile' => [
                'name' => $child->name, 'admission_no' => $child->admission_no, 'class' => $e?->schoolClass?->name, 'section' => $e?->section?->name, 'roll_no' => $e?->roll_no,
                'date_of_birth' => $child->date_of_birth?->toDateString(), 'gender' => $child->gender, 'father_name' => $child->father_name, 'admission_date' => $child->admission_date?->toDateString(),
                'blood_group' => $child->blood_group, 'address' => trim(collect([$child->address, $child->city])->filter()->implode(', ')) ?: null, 'photo' => $child->photoUrl(), 'status' => $child->status,
                'guardians' => $child->guardians->map(fn ($g) => ['name' => $g->name, 'relation' => $g->pivot->relation ?? $g->relation, 'phone' => PhoneNumber::display($g->phone), 'primary' => (bool) $g->pivot->is_primary])->values(),
            ],
            'school' => ['name' => $this->tenant->require()->name, 'phone' => PhoneNumber::display($this->tenant->require()->phone), 'address' => $this->tenant->require()->address],
        ]);
    }

    /* ---------------------------------------------------------------- helpers */

    private function summary(Student $child): array
    {
        $inst = $this->tenant->require();
        $today = LocalDate::today();
        $att = app(AttendanceService::class)->studentTotals($child->id, $today->startOfMonth()->toDateString(), $today->toDateString());
        $latest = $inst->hasModule('exams') ? $this->publishedResults($child)->first() : null;

        return [
            'attendance' => $att + ['today' => StudentAttendance::query()->where('student_id', $child->id)->whereDate('date', $today->toDateString())->value('status')],
            'fees' => $inst->hasModule('fees') ? $this->feeTotals($child) : null,
            'result' => $latest ? ['exam' => $latest->exam->name, 'percentage' => $latest->percentage, 'grade' => $latest->grade, 'result' => $latest->result, 'position' => $latest->position_class] : null,
        ];
    }

    private function feeTotals(Student $child): array
    {
        $open = FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $child->id)->open()->orderBy('due_date')->get();
        $today = LocalDate::today()->toDateString();

        return [
            'balance' => round($open->sum(fn ($i) => $i->balance()), 2),
            'overdue' => round($open->filter(fn ($i) => $i->due_date && $i->due_date->toDateString() < $today)->sum(fn ($i) => $i->balance()), 2),
            'next_due' => $open->first()?->due_date?->toDateString(),
            'last_paid' => FeePayment::query()->withoutGlobalScope('branch')->where('student_id', $child->id)->where('status', 'valid')->latest('paid_on')->first()?->only(['paid_on', 'amount']),
        ];
    }

    /** @return Collection<int, ExamResult> */
    private function publishedResults(Student $child): Collection
    {
        return ExamResult::query()->where('student_id', $child->id)
            ->whereHas('exam', fn ($q) => $q->withoutGlobalScope('branch')->whereNotNull('published_at'))
            ->with(['exam' => fn ($q) => $q->withoutGlobalScope('branch')->with('session:id,name')])->get()
            ->sortByDesc(fn ($r) => ($r->exam->published_at?->timestamp ?? 0))->values();
    }

    private function homeworkRows(Student $child, string $from, int $limit, ?string $to = null): array
    {
        $e = $child->currentEnrollment;
        if (! $e) {
            return [];
        }
        $rows = Homework::query()->withoutGlobalScope('branch')->where('class_id', $e->class_id)->where(fn ($q) => $q->whereNull('section_id')->orWhere('section_id', $e->section_id))
            ->where('due_on', '>=', $from)->when($to, fn ($q) => $q->where('due_on', '<=', $to))
            ->with('subject:id,name')->orderBy($to ? 'due_on' : 'due_on', $to ? 'desc' : 'asc')->limit($limit)->get();
        $checks = HomeworkCheck::query()->whereIn('homework_id', $rows->pluck('id'))->where('student_id', $child->id)->pluck('status', 'homework_id');
        $files = StoredFile::query()->whereIn('uuid', $rows->flatMap(fn ($h) => $h->attachments ?? [])->unique())->where('institution_id', $this->tenant->id())->get(['uuid', 'original_name'])->keyBy('uuid');

        return $rows->map(fn ($h) => ['id' => $h->id, 'title' => $h->title, 'description' => $h->description, 'subject' => $h->subject?->name, 'assigned_on' => $h->assigned_on->toDateString(), 'due_on' => $h->due_on->toDateString(), 'check' => $checks[$h->id] ?? null,
            'attachments' => collect($h->attachments ?? [])->map(fn ($u) => $files->get($u))->filter()->map(fn ($f) => ['name' => $f->original_name, 'url' => route('files.show', ['uuid' => $f->uuid])])->values()])->all();
    }

    private function noticeRows(Request $request, Collection $children, int $limit = 10): array
    {
        if (! $this->tenant->require()->hasModule('communication')) {
            return [];
        }
        $session = AcademicSession::current();
        $enr = $session && $children->isNotEmpty() ? StudentEnrollment::query()->where('session_id', $session->id)->whereIn('student_id', $children->pluck('id'))->get(['class_id']) : collect();
        $classIds = $enr->pluck('class_id')->map(fn ($i) => (int) $i)->unique()->values()->all();
        $branchIds = $children->pluck('branch_id')->unique()->values()->all();

        return Notice::query()->live()->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branchIds ?: [0]))->with('attachment:id,uuid,original_name')
            ->orderByDesc('is_pinned')->orderByDesc('publish_on')->orderByDesc('id')->limit($limit * 3)->get()
            ->filter(fn ($n) => NotificationService::canSee($request->user(), $n, $classIds))->take($limit)->values()
            ->map(fn ($n) => ['id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'publish_on' => $n->publish_on->toDateString(), 'is_pinned' => $n->is_pinned, 'attachment' => $n->attachment ? ['name' => $n->attachment->original_name, 'url' => route('files.show', ['uuid' => $n->attachment->uuid])] : null])->all();
    }
}
