<?php

namespace App\Modules\Students;

use App\Core\Settings\InstitutionSettings;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\Section;
use App\Models\Branch;
use App\Models\Fees\FeeInvoice;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\Students\StudentStatusHistory;
use App\Models\User;
use App\Support\LocalDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A student who left the school comes back, always on his own record: results, fees, family and login stay.
 *
 *  - Back soon (Settings → Students, 30 days unless changed): same admission number, and in the same
 *    section the same roll number, which nobody else can get while he is away.
 *  - Back after a long time, or after passing out: a new admission, with a new admission number, date
 *    and roll number. The old number is kept, finds him, and is never given to anyone else.
 *
 * The school may choose the other one. Old unpaid fees are shown and stay as they are.
 */
class Readmission
{
    public function __construct(private RollNumbers $rolls, private PlanLimits $limits, private TenantContext $tenant, private AdmissionPrefix $prefix, private InstitutionSettings $settings) {}

    /** He left, or is active without a place in any class. */
    public function needed(Student $s): bool
    {
        return $this->hasLeft($s) || ! $s->enrollments()->where('status', 'active')->exists();
    }

    public function hasLeft(Student $s): bool
    {
        return ! in_array($s->status, ['active', 'inactive'], true);
    }

    /**
     * For the student page; null when there is nothing to do.
     *
     * @return array<string, mixed>|null
     */
    public function state(Student $s, bool $seesFees): ?array
    {
        if (! $this->needed($s)) {
            return null;
        }
        $days = $s->left_on ? (int) $s->left_on->diffInDays(LocalDate::today()) : null;
        $limit = (int) $this->settings->get($this->tenant->require(), 'students.readmit_days', 30);
        $last = $s->enrollments()->with(['schoolClass:id,name', 'section:id,name'])->first();
        $owes = $this->owes($s);

        return [
            'left' => $this->hasLeft($s),
            'left_on' => $s->left_on?->toDateString(),
            'days' => $days,
            'limit' => $limit,
            'suggested' => $s->status === 'graduated' || ($days !== null && $days > $limit) ? 'new' : 'same',
            'last' => $last ? ['label' => $last->label(), 'class_id' => $last->class_id, 'section_id' => $last->section_id, 'roll_no' => $last->roll_no, 'this_session' => $last->session_id === AcademicSession::current()?->id] : null,
            'owes' => $owes > 0,
            'balance' => $seesFees ? $owes : null,
        ];
    }

    /**
     * @param  'same'|'new'  $number  keep the admission number, or admit as new
     */
    public function readmit(Student $student, Section $to, string $number, ?int $roll, string $reason, string $date, User $by): Student
    {
        $session = AcademicSession::current() ?? throw ValidationException::withMessages(['section_id' => 'Set a current session first.']);
        $to->loadMissing('schoolClass');

        return DB::transaction(function () use ($student, $to, $number, $roll, $reason, $date, $by, $session) {
            $s = Student::query()->withoutGlobalScope('branch')->lockForUpdate()->findOrFail($student->id);
            if (! $this->needed($s)) {
                throw ValidationException::withMessages(['student' => "{$s->name} is already in a class."]);
            }
            if ($s->left_on && $date < $s->left_on->toDateString()) {
                throw ValidationException::withMessages(['date' => 'This is before the day he or she left ('.$s->left_on->format('j M Y').').']);
            }
            if ($this->hasLeft($s)) {
                $this->limits->assertCanAdd($this->tenant->require(), 'students');
            }

            $place = StudentEnrollment::query()->where('student_id', $s->id)->where('session_id', $session->id)->lockForUpdate()->first();
            if ($roll && $this->rolls->taken($session->id, $to->id, $roll, $place?->id)) {
                throw ValidationException::withMessages(['roll_no' => "Roll number {$roll} is already used in this section."]);
            }
            $sameSeat = $number === 'same' && $place?->section_id === $to->id;
            $roll = $roll ?: ($sameSeat ? $place->roll_no : $this->rolls->next($session->id, $to->id));
            $attributes = ['class_id' => $to->class_id, 'section_id' => $to->id, 'roll_no' => $roll, 'status' => 'active', 'left_on' => null];
            $place
                ? $place->update($number === 'new' ? [...$attributes, 'enrolled_on' => $date] : $attributes)
                : StudentEnrollment::query()->create([...$attributes, 'student_id' => $s->id, 'session_id' => $session->id, 'enrolled_on' => $date]);

            $from = $s->status;
            $details = $to->label().", roll {$roll}";
            if ($number === 'new') {
                $old = $s->admission_no;
                $s->forceFill(['old_admission_nos' => [...($s->old_admission_nos ?? []), $old], 'admission_no' => $this->prefix->nextNumber($this->tenant->require()), 'admission_date' => $date]);
                $details .= " · new admission no. {$old} → {$s->admission_no}";
            }
            if (($owes = $this->owes($s)) > 0) {
                $details .= ' · old unpaid fee Rs '.number_format($owes);
            }
            $s->forceFill(['status' => 'active', 'left_on' => null, 'branch_id' => $to->schoolClass->branch_id])->save();
            StudentStatusHistory::query()->create(['student_id' => $s->id, 'action' => 'readmitted', 'from_status' => $from, 'to_status' => 'active', 'details' => $details, 'reason' => $reason, 'effective_on' => $date, 'changed_by' => $by->id]);

            return $s;
        });
    }

    /**
     * The student this name and father's name (and date of birth, when both are known) already
     * belong to: one who is here first, else one who left.
     */
    public function sameChild(string $name, string $father, ?string $birth): ?Student
    {
        if (trim($father) === '') {
            return null;
        }

        return Student::query()->withoutGlobalScope('branch')
            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))])->whereRaw('LOWER(TRIM(father_name)) = ?', [mb_strtolower(trim($father))])
            ->when($birth, fn ($q) => $q->where(fn ($w) => $w->whereDate('date_of_birth', $birth)->orWhereNull('date_of_birth')))
            ->orderByRaw("status in ('active', 'inactive') desc")->orderByDesc('left_on')->orderByDesc('id')->first();
    }

    /** "Ali (admission no. ANS-00001) left the school on 1 Jun 2026. Old unpaid fee: Rs 5,000." */
    public function describeLeft(Student $s, bool $seesFees): string
    {
        $text = "{$s->name} (admission no. {$s->admission_no}) was already a student here and ".($s->status === 'graduated' ? 'passed out' : 'left the school').($s->left_on ? ' on '.$s->left_on->format('j M Y') : '').'.';
        $owes = $this->owes($s);
        if ($owes > 0) {
            $text .= $seesFees ? ' Old unpaid fee: Rs '.number_format($owes).'.' : ' An old fee is still unpaid.';
        }

        if (! $this->isInThisBranch($s)) {
            return $text.' That record is in the branch “'.Branch::query()->whereKey($s->branch_id)->value('name').'”: switch to it and choose “Re-admit” to keep the results and fee history.';
        }

        return $text.' Open that record and choose “Re-admit” to keep the results and fee history.';
    }

    /** Only then the record can be opened from here. */
    public function isInThisBranch(Student $s): bool
    {
        $open = app(BranchContext::class)->id();

        return $open === null || $open === (int) $s->branch_id;
    }

    public function owes(Student $s): float
    {
        return round(FeeInvoice::query()->withoutGlobalScope('branch')->where('student_id', $s->id)->open()->get()->sum(fn (FeeInvoice $i) => $i->balance()), 2);
    }
}
