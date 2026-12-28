<?php

namespace App\Modules\Students;

use App\Models\Academics\AcademicSession;
use App\Models\Academics\Section;
use App\Models\Branch;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\Students\StudentStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Status changes, transfers and promotion — every change keeps history. */
class StudentLifecycle
{
    public function __construct(private RollNumbers $rolls) {}

    public function setInactive(Student $s, string $reason, string $date, User $by): void
    {
        $this->change($s, 'inactive', 'inactive', $reason, $date, $by);
    }

    /** Back from "inactive": the place in the class was kept. A student who left is re-admitted (Readmission). */
    public function reactivate(Student $s, string $reason, string $date, User $by): void
    {
        if ($s->status !== 'inactive' || ! $s->enrollments()->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['action' => 'This student has left the class. Use “Re-admit” and choose the class.']);
        }
        $this->change($s, 'reactivated', 'active', $reason, $date, $by);
        $s->forceFill(['left_on' => null])->save();
    }

    public function withdraw(Student $s, string $reason, string $date, User $by): void
    {
        DB::transaction(function () use ($s, $reason, $date, $by) {
            $this->change($s, 'withdrawn', 'withdrawn', $reason, $date, $by);
            $s->forceFill(['left_on' => $date])->save();
            $s->enrollments()->where('status', 'active')->update(['status' => 'left', 'left_on' => $date]); // also last session's, when not promoted yet
        });
    }

    public function transferOut(Student $s, string $school, string $reason, string $date, User $by): void
    {
        DB::transaction(function () use ($s, $school, $reason, $date, $by) {
            $this->change($s, 'transferred_out', 'transferred', $reason, $date, $by, 'To: '.$school);
            $s->forceFill(['left_on' => $date])->save();
            $s->enrollments()->where('status', 'active')->update(['status' => 'left', 'left_on' => $date]); // also last session's, when not promoted yet
        });
    }

    /** Move to a section in another branch of the same institution. */
    public function transferBranch(Student $s, Section $to, string $reason, string $date, User $by): void
    {
        $session = AcademicSession::current() ?? throw ValidationException::withMessages(['section_id' => 'Set a current session first.']);
        $this->assertStillHere($s);
        $to->loadMissing('schoolClass');
        $fromBranch = Branch::query()->find($s->branch_id)?->name;

        DB::transaction(function () use ($s, $to, $reason, $date, $by, $session, $fromBranch) {
            $enrollment = StudentEnrollment::query()->where('student_id', $s->id)->where('session_id', $session->id)->first();
            $roll = $this->rolls->next($session->id, $to->id);
            if ($enrollment) {
                $enrollment->update(['class_id' => $to->class_id, 'section_id' => $to->id, 'roll_no' => $roll]);
            } else {
                StudentEnrollment::query()->create(['student_id' => $s->id, 'session_id' => $session->id, 'class_id' => $to->class_id, 'section_id' => $to->id, 'roll_no' => $roll, 'status' => 'active', 'enrolled_on' => $date]);
            }
            $s->forceFill(['branch_id' => $to->schoolClass->branch_id])->save();
            StudentStatusHistory::query()->create([
                'student_id' => $s->id, 'action' => 'transferred_branch', 'from_status' => $s->status, 'to_status' => $s->status,
                'details' => ($fromBranch ? "From {$fromBranch} " : '').'to '.Branch::query()->find($to->schoolClass->branch_id)?->name.' · '.$to->label(), 'reason' => $reason, 'effective_on' => $date, 'changed_by' => $by->id,
            ]);
        });
    }

    /** Change class/section within the current session (keeps roll if free). */
    public function changeSection(Student $s, Section $to, ?int $roll, User $by): void
    {
        $session = AcademicSession::current() ?? throw ValidationException::withMessages(['section_id' => 'Set a current session first.']);
        $this->assertStillHere($s);
        DB::transaction(function () use ($s, $to, $roll, $by, $session) {
            $enrollment = StudentEnrollment::query()->where('student_id', $s->id)->where('session_id', $session->id)->lockForUpdate()->first();
            $from = $enrollment?->label();
            if ($roll && $this->rolls->taken($session->id, $to->id, $roll, $enrollment?->id)) {
                throw ValidationException::withMessages(['roll_no' => "Roll number {$roll} is already used in this section."]);
            }
            $roll = $roll ?: ($enrollment && $enrollment->section_id === $to->id ? $enrollment->roll_no : $this->rolls->next($session->id, $to->id));
            $attrs = ['class_id' => $to->class_id, 'section_id' => $to->id, 'roll_no' => $roll];
            $enrollment ? $enrollment->update($attrs) : StudentEnrollment::query()->create([...$attrs, 'student_id' => $s->id, 'session_id' => $session->id, 'status' => 'active', 'enrolled_on' => now()->toDateString()]);
            StudentStatusHistory::query()->create(['student_id' => $s->id, 'action' => 'class_changed', 'from_status' => $s->status, 'to_status' => $s->status, 'details' => trim(($from ? "{$from} → " : '').$to->label().", roll {$roll}"), 'effective_on' => now()->toDateString(), 'changed_by' => $by->id]);
        });
    }

    /**
     * Promote a class into a new session.
     *
     * @param  array<int, array{action: string, section_id?: int|null}>  $decisions  student_id => promote|repeat|leave|graduate
     * @return array{promoted: int, repeated: int, left: int, graduated: int}
     */
    public function promote(int $fromSessionId, int $toSessionId, int $toClassId, array $decisions, ?int $defaultSectionId, ?int $repeatSectionId, User $by, string $date): array
    {
        $counts = ['promoted' => 0, 'repeated' => 0, 'left' => 0, 'graduated' => 0];

        DB::transaction(function () use ($fromSessionId, $toSessionId, $toClassId, $decisions, $defaultSectionId, $repeatSectionId, $by, $date, &$counts) {
            $current = StudentEnrollment::query()->where('session_id', $fromSessionId)->whereIn('student_id', array_keys($decisions))->where('status', 'active')
                ->with(['student', 'schoolClass', 'section'])->orderBy('roll_no')->get()->keyBy('student_id');

            foreach ($decisions as $studentId => $d) {
                $enrollment = $current->get($studentId);
                if (! $enrollment || ! $enrollment->student) {
                    continue;
                }
                if (StudentEnrollment::query()->where('student_id', $studentId)->where('session_id', $toSessionId)->exists()) {
                    continue; // already placed in the new session
                }
                $student = $enrollment->student;
                $from = $enrollment->label();

                if ($d['action'] === 'leave' || $d['action'] === 'graduate') {
                    $enrollment->update(['status' => 'left', 'left_on' => $date]);
                    $status = $d['action'] === 'graduate' ? 'graduated' : 'withdrawn';
                    $this->change($student, $d['action'] === 'graduate' ? 'graduated' : 'withdrawn', $status, $d['action'] === 'graduate' ? 'Completed final class' : 'Left at end of session', $date, $by, $from);
                    $student->forceFill(['left_on' => $date])->save();
                    $counts[$d['action'] === 'graduate' ? 'graduated' : 'left']++;

                    continue;
                }

                $repeat = $d['action'] === 'repeat';
                $classId = $repeat ? $enrollment->class_id : $toClassId;
                $sectionId = (int) ($d['section_id'] ?? ($repeat ? ($repeatSectionId ?? $enrollment->section_id) : $defaultSectionId));
                $section = Section::query()->where('class_id', $classId)->findOrFail($sectionId);

                $enrollment->update(['status' => $repeat ? 'repeated' : 'promoted', 'left_on' => $date]);
                StudentEnrollment::query()->create([
                    'student_id' => $studentId, 'session_id' => $toSessionId, 'class_id' => $classId, 'section_id' => $section->id,
                    'roll_no' => $this->rolls->next($toSessionId, $section->id), 'status' => 'active', 'enrolled_on' => $date,
                ]);
                StudentStatusHistory::query()->create([
                    'student_id' => $studentId, 'action' => $repeat ? 'repeated' : 'promoted', 'from_status' => $student->status, 'to_status' => $student->status,
                    'details' => "{$from} → ".$section->load('schoolClass')->label(), 'effective_on' => $date, 'changed_by' => $by->id,
                ]);
                $counts[$repeat ? 'repeated' : 'promoted']++;
            }
        });

        return $counts;
    }

    /** A class or branch change never brings someone back who left. */
    private function assertStillHere(Student $s): void
    {
        if (! in_array($s->status, ['active', 'inactive'], true)) {
            throw ValidationException::withMessages(['section_id' => 'This student has left the school. Use “Re-admit”.']);
        }
    }

    private function change(Student $s, string $action, string $to, string $reason, string $date, User $by, ?string $details = null): void
    {
        $from = $s->status;
        $s->forceFill(['status' => $to])->save();
        StudentStatusHistory::query()->create(['student_id' => $s->id, 'action' => $action, 'from_status' => $from, 'to_status' => $to, 'details' => $details, 'reason' => $reason, 'effective_on' => $date, 'changed_by' => $by->id]);
    }
}
