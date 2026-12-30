<?php

namespace App\Modules\Communication;

use App\Core\Phone\PhoneNumber;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Communication\MessageTemplate;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamResult;
use App\Models\Institution;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Result SMS to parents: one SMS per student (two children = two SMS), worded by the result
 * (top 3 position, passed, did not pass). Sent by the scheduler a while after publishing, so a
 * mistake can still be unpublished; nobody needs to keep the website open.
 */
class ResultMessages
{
    public const DELAYS = [0 => 'Straight away', 15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours'];

    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings, private MessagingService $messaging) {}

    /** Result SMS is on and can be sent (SMS switched on, a gateway active, the setting on). */
    public function enabled(): bool
    {
        $inst = $this->tenant->require();

        return app(AutoMessages::class)->enabled() && (bool) $this->settings->get($inst, 'notifications.result_sms', true);
    }

    public function delayMinutes(): int
    {
        return (int) $this->settings->get($this->tenant->require(), 'notifications.result_sms_delay', 30);
    }

    /** Called when results are published: plan the SMS. */
    public function schedule(Exam $exam): ?\DateTimeInterface
    {
        if (! $this->enabled()) {
            return null;
        }
        $at = now()->addMinutes($this->delayMinutes());
        $exam->forceFill(['results_sms_at' => $at])->save();

        return $at;
    }

    /** Called when results are unpublished, or the school says "don't send". */
    public function cancel(Exam $exam): void
    {
        $exam->forceFill(['results_sms_at' => null])->save();
    }

    /**
     * Queue the SMS for every published result whose parents were not sent it yet
     * ($again = send to everyone again, e.g. after a correction). Returns how many SMS were queued.
     */
    public function send(Exam $exam, ?User $by = null, bool $again = false): int
    {
        $exam->forceFill(['results_sms_at' => null])->save();
        if (! $exam->published_at || ! $this->enabled()) {
            return 0;
        }
        $instId = $this->tenant->id(); // read now: a queued job run in-line may reset the tenant afterwards
        $done = $again ? collect() : DB::table('exam_result_sms')->where('exam_id', $exam->id)->whereIn('outcome', ['queued', 'no_phone'])->pluck('student_id')->flip();
        $corrected = DB::table('exam_result_sms')->where('exam_id', $exam->id)->where('outcome', 'changed')->pluck('student_id')->flip();
        $results = ExamResult::query()->where('exam_id', $exam->id)->with('schoolClass:id,name', 'section:id,name')->get()
            ->reject(fn ($r) => isset($done[$r->student_id]));
        if ($results->isEmpty()) {
            return 0;
        }
        $students = Student::query()->withoutGlobalScope('branch')->whereIn('id', $results->pluck('student_id'))->with('guardians')->get()->keyBy('id');
        $templates = $this->templates();
        $school = $this->tenant->require()->name;
        $rows = [];
        $noPhone = [];
        foreach ($results as $r) {
            $s = $students[$r->student_id] ?? null;
            if (! $s) {
                continue;
            }
            $g = $s->primaryGuardian();
            $to = PhoneNumber::normalize($g?->phone) ?? PhoneNumber::normalize($s->phone);
            if (! $to) {
                $noPhone[] = $s->id;

                continue;
            }
            $key = self::templateFor($r);
            $rows[] = ['to' => $to, 'name' => $g?->name ?? $s->name, 'type' => $g ? 'guardian' : 'student', 'id' => $g?->id ?? $s->id, 'student_id' => $s->id,
                'body' => (isset($corrected[$s->id]) ? 'Corrected result: ' : '').MessagingService::render($templates[$key] ?? $templates['result_published'], self::vars($r, $s, $g?->name, $exam, $school))];
        }
        $now = now();
        $batchId = null;
        if ($rows) {
            try {
                $batchId = $this->messaging->queue('Result: '.$exam->name, 'sms', $rows, $by, 'result')->id;
            } catch (ValidationException $e) {
                Log::warning('Result SMS not sent', ['exam' => $exam->id, 'error' => $e->getMessage()]);

                return 0;
            }
        }
        $mark = array_merge(
            array_map(fn ($r) => ['student_id' => $r['student_id'], 'outcome' => 'queued'], $rows),
            array_map(fn ($id) => ['student_id' => $id, 'outcome' => 'no_phone'], $noPhone),
        );
        foreach (array_chunk($mark, 200) as $chunk) {
            DB::table('exam_result_sms')->upsert(
                array_map(fn ($m) => $m + ['institution_id' => $instId, 'exam_id' => $exam->id, 'batch_id' => $batchId, 'queued_at' => $now], $chunk),
                ['exam_id', 'student_id'], ['outcome', 'batch_id', 'queued_at'],
            );
        }

        return count($rows);
    }

    /** What the exam page shows about the result SMS. */
    public function status(Exam $exam): array
    {
        $sent = DB::table('exam_result_sms')->where('exam_id', $exam->id);
        $batchIds = (clone $sent)->whereNotNull('batch_id')->distinct()->pluck('batch_id');

        return [
            'enabled' => $this->enabled(),
            'sms_on' => app(AutoMessages::class)->enabled(),
            'due_at' => $exam->results_sms_at?->toIso8601String(),
            'queued' => (clone $sent)->whereIn('outcome', ['queued', 'changed'])->count(),
            'changed' => (clone $sent)->where('outcome', 'changed')->count(),
            'no_phone' => (clone $sent)->where('outcome', 'no_phone')->count(),
            'last_at' => (clone $sent)->max('queued_at'),
            'delivered' => $batchIds->isEmpty() ? 0 : (int) DB::table('messages')->whereIn('batch_id', $batchIds)->whereIn('status', ['sent', 'delivered'])->count(),
            'failed' => $batchIds->isEmpty() ? 0 : (int) DB::table('messages')->whereIn('batch_id', $batchIds)->whereIn('status', ['failed', 'expired'])->count(),
            'students' => $students = ExamResult::query()->where('exam_id', $exam->id)->count(),
            // Said before publishing; the parts are an estimate from the template.
            'slow' => SmsPace::warning($this->messaging->activeSms(), $students, $students * MessagingService::segments($this->templates()['result_pass'])),
            'delay' => $this->delayMinutes(),
        ];
    }

    /** Every minute (scheduler): send result SMS that are due, school by school. */
    public static function sendDue(): int
    {
        $due = Exam::query()->withoutGlobalScopes()->whereNotNull('results_sms_at')->where('results_sms_at', '<=', now())->whereNotNull('published_at')
            ->orderBy('results_sms_at')->limit(20)->get(['id', 'institution_id']);
        $sent = 0;
        foreach ($due as $e) {
            $inst = Institution::query()->find($e->institution_id);
            if (! $inst || ! $inst->isActive()) {
                continue;
            }
            // One school context per exam (a queued job run in-line may reset it afterwards).
            app(TenantContext::class)->runAs($inst, function () use ($e, &$sent) {
                $exam = Exam::query()->withoutGlobalScope('branch')->find($e->id);
                if (! $exam) {
                    return;
                }
                try {
                    $sent += app(self::class)->send($exam);
                } catch (\Throwable $ex) {
                    $exam->forceFill(['results_sms_at' => null])->save(); // never retry a broken one every minute
                    report($ex);
                }
            });
        }

        return $sent;
    }

    /** Template key for a result: top 3 in class, passed, did not pass (incomplete gets the plain "result published"). */
    public static function templateFor(ExamResult $r): string
    {
        return match (true) {
            $r->result === 'pass' && $r->position_class !== null && $r->position_class <= 3 => 'result_top',
            $r->result === 'pass' => 'result_pass',
            $r->result === 'fail' => 'result_fail',
            default => 'result_published',
        };
    }

    public static function vars(ExamResult $r, Student $s, ?string $guardian, Exam $exam, string $school): array
    {
        $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $subjects = collect($r->subjects ?? []);
        $ordinal = fn (?int $n) => $n === null ? '' : $n.(in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th'));

        return [
            'guardian_name' => $guardian ?: 'Parent', 'student_name' => $s->name, 'father_name' => $s->father_name ?? '', 'admission_no' => $s->admission_no ?? '',
            'class' => trim(($r->schoolClass?->name ?? '').($r->section ? ' '.$r->section->name : '')), 'exam_name' => $exam->name,
            'obtained' => $num($r->obtained), 'total' => $num($r->total), 'percentage' => $num($r->percentage), 'grade' => $r->grade,
            'position' => $ordinal($r->position_class), 'result' => match ($r->result) {
                'pass' => 'Pass', 'fail' => 'Fail', default => 'Incomplete'
            },
            'failed_list' => $subjects->filter(fn ($x) => ($x['pass'] ?? true) === false)->pluck('subject')->implode(', ') ?: '-',
            'subject_marks' => $subjects->map(fn ($x) => ($x['subject'] ?? '').' '.(($x['absent'] ?? false) ? 'Abs' : $num($x['obtained'] ?? 0).'/'.$num($x['total'] ?? 0)))->implode(', '),
            'school_name' => $school, 'date' => now()->format('d M Y'),
        ];
    }

    /** The school's result templates in its SMS language. */
    private function templates(): array
    {
        $lang = $this->settings->get($this->tenant->require(), 'notifications.sms_language', 'en');
        $out = [];
        foreach (['result_top', 'result_pass', 'result_fail', 'result_published'] as $key) {
            $t = MessageTemplate::forKey($key);
            $out[$key] = ($lang === 'ur' ? ($t?->body_ur ?: $t?->body_en) : ($t?->body_en ?: $t?->body_ur)) ?: MessageTemplate::SYSTEM[$key]['en'];
        }

        return $out;
    }
}
