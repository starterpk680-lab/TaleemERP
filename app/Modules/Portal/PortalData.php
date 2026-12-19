<?php

namespace App\Modules\Portal;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\TimetableEntry;
use App\Models\Attendance\PeriodAttendance;
use App\Models\Attendance\StudentAttendance;
use App\Models\Communication\Notice;
use App\Models\Exams\ExamResult;
use App\Models\Extras\Homework;
use App\Models\Extras\HomeworkCheck;
use App\Models\Extras\HomeworkSubmission;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\StoredFile;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Attendance\PeriodAttendanceService;
use App\Modules\Communication\NotificationService;
use App\Modules\Homework\SubmissionService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a parent or student sees about one child: shared by the website portal
 * and the mobile app API, so both always show the same numbers.
 * $fileRoute is "files.show" for the website or "api.v1.files.show" for the app.
 */
class PortalData
{
    public function __construct(private TenantContext $tenant) {}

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

    public function summary(Student $child): array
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

    public function feeTotals(Student $child): array
    {
        $open = FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $child->id)->open()->orderBy('due_date')->get();
        $today = LocalDate::today()->toDateString();

        return [
            'balance' => round($open->sum(fn ($i) => $i->balance()), 2),
            'overdue' => round($open->filter(fn ($i) => $i->due_date && $i->due_date->toDateString() < $today)->sum(fn ($i) => $i->balance()), 2),
            'next_due' => $open->first()?->due_date?->toDateString(),
            'last_paid' => ($p = FeePayment::query()->withoutGlobalScope('branch')->where('student_id', $child->id)->where('status', 'valid')->latest('paid_on')->first())
                ? ['paid_on' => $p->paid_on?->toDateString(), 'amount' => (float) $p->amount] : null,
        ];
    }

    /** @return Collection<int, ExamResult> */
    public function publishedResults(Student $child): Collection
    {
        return ExamResult::query()->where('student_id', $child->id)
            ->whereHas('exam', fn ($q) => $q->withoutGlobalScope('branch')->whereNotNull('published_at'))
            ->with(['exam' => fn ($q) => $q->withoutGlobalScope('branch')->with('session:id,name')])->get()
            ->sortByDesc(fn ($r) => ($r->exam->published_at?->timestamp ?? 0))->values();
    }

    public function homeworkRows(Student $child, string $from, int $limit, ?string $to = null, string $fileRoute = 'files.show'): array
    {
        $e = $child->currentEnrollment;
        if (! $e) {
            return [];
        }
        $rows = Homework::query()->withoutGlobalScope('branch')->where('class_id', $e->class_id)->where(fn ($q) => $q->whereNull('section_id')->orWhere('section_id', $e->section_id))
            ->where('due_on', '>=', $from)->when($to, fn ($q) => $q->where('due_on', '<=', $to))
            ->with('subject:id,name')->orderBy($to ? 'due_on' : 'due_on', $to ? 'desc' : 'asc')->limit($limit)->get();
        $checks = HomeworkCheck::query()->whereIn('homework_id', $rows->pluck('id'))->where('student_id', $child->id)->pluck('status', 'homework_id');
        $subs = HomeworkSubmission::query()->whereIn('homework_id', $rows->pluck('id'))->where('student_id', $child->id)->get()->keyBy('homework_id');
        $subFiles = app(SubmissionService::class)->filesFor($subs->values());
        $files = StoredFile::query()->whereIn('uuid', $rows->flatMap(fn ($h) => $h->attachments ?? [])->unique())->where('institution_id', $this->tenant->id())->get(['uuid', 'original_name'])->keyBy('uuid');

        return $rows->map(fn ($h) => ['id' => $h->id, 'title' => $h->title, 'description' => $h->description, 'subject' => $h->subject?->name, 'assigned_on' => $h->assigned_on->toDateString(), 'due_on' => $h->due_on->toDateString(), 'check' => $checks[$h->id] ?? null,
            'submission_type' => $h->submission_type ?: 'none', 'allow_resubmit' => (bool) $h->allow_resubmit, 'submission' => SubmissionService::row($subs->get($h->id), $fileRoute, $subFiles),
            'attachments' => collect($h->attachments ?? [])->map(fn ($u) => $files->get($u))->filter()->map(fn ($f) => ['name' => $f->original_name, 'url' => route($fileRoute, ['uuid' => $f->uuid])])->values()])->all();
    }

    public function noticeRows(User $user, Collection $children, int $limit = 10, string $fileRoute = 'files.show'): array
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
            ->filter(fn ($n) => NotificationService::canSee($user, $n, $classIds))->take($limit)->values()
            ->map(fn ($n) => ['id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'publish_on' => $n->publish_on->toDateString(), 'is_pinned' => $n->is_pinned, 'attachment' => $n->attachment ? ['name' => $n->attachment->original_name, 'url' => route($fileRoute, ['uuid' => $n->attachment->uuid])] : null])->all();
    }

    /** Attendance of one month (YYYY-MM) with totals and, in period mode, classes missed. */
    public function attendanceMonth(Student $child, CarbonImmutable $month): array
    {
        $records = StudentAttendance::query()->where('student_id', $child->id)->whereBetween('date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])->get(['date', 'status', 'remark']);
        $session = AcademicSession::current();
        $service = app(AttendanceService::class);

        return [
            'month' => $month->format('Y-m'),
            // Always a JSON object (date => mark), even when the month is empty.
            'days' => (object) $records->mapWithKeys(fn ($r) => [$r->date->toDateString() => ['status' => $r->status, 'remark' => $r->remark]])->all(),
            'monthTotals' => $service->studentTotals($child->id, $month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()),
            'sessionTotals' => $session ? $service->studentTotals($child->id, $session->starts_on->toDateString(), LocalDate::today()->toDateString()) : null,
            'session' => $session?->name,
            'today' => LocalDate::today()->toDateString(),
            'missedPeriods' => app(PeriodAttendanceService::class)->enabled()
                ? PeriodAttendance::query()->where('student_id', $child->id)->whereBetween('date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])->where('status', 'absent')
                    ->with(['sheet' => fn ($q) => $q->withoutGlobalScope('branch')->with(['period', 'subject:id,name'])])->orderBy('date')->get()
                    ->map(fn ($r) => ['date' => $r->date->toDateString(), 'period' => $r->sheet?->period?->name, 'subject' => $r->sheet?->subject?->name])->values()
                : null,
        ];
    }

    /** Published results of the child, newest first, with subject marks. */
    public function resultRows(Student $child): array
    {
        return $this->publishedResults($child)->map(fn (ExamResult $r) => [
            'exam_id' => $r->exam_id, 'exam' => $r->exam->name, 'session' => $r->exam->session?->name, 'date' => $r->exam->start_date?->toDateString(),
            'obtained' => $r->obtained, 'total' => $r->total, 'percentage' => $r->percentage, 'grade' => $r->grade, 'result' => $r->result,
            'position_class' => $r->position_class, 'position_section' => $r->position_section, 'attendance' => $r->attendance, 'remarks' => $r->remarks,
            'subjects' => collect($r->subjects)->map(fn ($s) => ['subject' => $s['subject'], 'total' => $s['total'], 'obtained' => $s['obtained'], 'absent' => $s['absent'], 'grade' => $s['grade'], 'pass' => $s['pass'], 'entered' => $s['entered']])->values(),
        ])->values()->all();
    }

    /** Fee totals, invoices (with lines) and receipts of the child. */
    public function feesData(Student $child): array
    {
        $invoices = FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $child->id)->where('status', '!=', 'cancelled')->with('items')->orderByDesc('due_date')->orderByDesc('id')->limit(36)->get();
        $payments = FeePayment::query()->withoutGlobalScope('branch')->where('student_id', $child->id)->where('status', 'valid')->orderByDesc('paid_on')->orderByDesc('id')->limit(50)->get();
        $today = LocalDate::today()->toDateString();

        return [
            'totals' => $this->feeTotals($child),
            'invoices' => $invoices->map(fn (FeeInvoice $i) => [
                'id' => $i->id, 'invoice_no' => $i->invoice_no, 'title' => $i->title, 'period' => $i->period, 'due_date' => $i->due_date?->toDateString(), 'total' => (float) $i->total, 'paid' => (float) $i->paid,
                'balance' => $i->balance(), 'status' => $i->balance() > 0 && $i->due_date && $i->due_date->toDateString() < $today ? 'overdue' : $i->status,
                'items' => $i->items->map(fn ($x) => ['name' => $x->description, 'amount' => (float) $x->net])->values(),
            ])->values()->all(),
            'receipts' => $payments->groupBy('receipt_group')->map(fn ($g) => ['group' => $g->first()->receipt_group, 'receipt_no' => $g->first()->receipt_no, 'paid_on' => $g->first()->paid_on?->toDateString(), 'amount' => round($g->sum('amount'), 2), 'method' => FeePayment::METHODS[$g->first()->method] ?? $g->first()->method])->values()->all(),
        ];
    }
}
