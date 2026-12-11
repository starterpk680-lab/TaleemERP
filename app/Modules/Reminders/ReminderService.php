<?php

namespace App\Modules\Reminders;

use App\Core\Push\PushService;
use App\Core\Settings\InstitutionSettings;
use App\Core\Subscription\SubscriptionService;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Extras\Homework;
use App\Models\Extras\HomeworkSubmission;
use App\Models\Institution;
use App\Models\User;
use App\Modules\Communication\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Homework reminders, at times each school chooses (default 8 PM and 6 AM):
 *
 * - Evening: families get the homework due tomorrow; teachers get how many
 *   hand-ins are waiting to be checked.
 * - Morning: families get what is due today.
 *
 * Only real, unfinished work is mentioned. Work that was handed in or marked
 * complete is left out, and work returned for correction is pointed out. No
 * homework means no message (nobody gets an empty reminder). Nothing is sent
 * for a day that is not a school working day, when the school's plan is
 * locked, or to people who turned reminders off. Each one goes once a day.
 */
class ReminderService
{
    public const KINDS = ['evening', 'morning'];

    /** How long after the set time a late cron may still send (then the day is skipped). */
    private const LATE_WINDOW_MINUTES = 180;

    public function __construct(
        private TenantContext $tenant,
        private InstitutionSettings $settings,
        private NotificationService $notifications,
        private SubscriptionService $subscriptions,
    ) {}

    /** Every-minute cron: sends what is due for each school. Returns messages sent. */
    public function runDue(?CarbonImmutable $now = null): int
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(config('taleem.timezone', 'Asia/Karachi'));
        $sent = 0;
        $schools = Institution::query()->where('status', 'active')->get();
        foreach ($schools as $school) {
            $cfg = $this->settings->all($school)['reminders'];
            foreach (self::KINDS as $kind) {
                if (! $cfg[$kind]) {
                    continue;
                }
                [$h, $m] = array_map('intval', explode(':', $cfg["{$kind}_time"]));
                $at = $now->setTime($h, $m);
                if ($now->lessThan($at) || $now->diffInMinutes($at, true) > self::LATE_WINDOW_MINUTES) {
                    continue;
                }
                $sent += $this->send($school, $kind, $now);
            }
        }
        if ($sent > 0) {
            app(PushService::class)->flush();
        }

        return $sent;
    }

    /** Sends one school's reminder of this kind for today, once. Returns messages sent. */
    public function send(Institution $school, string $kind, CarbonImmutable $now): int
    {
        $due = $kind === 'evening' ? $now->addDay()->startOfDay() : $now->startOfDay();
        // Claim today's run first, so two overlapping crons never both send.
        $claimed = DB::table('reminder_runs')->insertOrIgnore(['institution_id' => $school->id, 'kind' => $kind, 'for_date' => $due->toDateString(), 'ran_at' => now()]);
        if ($claimed === 0) {
            return 0;
        }
        if ($this->subscriptions->stateFor($school)->isBlocked() || ! $school->hasModule('homework')) {
            return 0;
        }
        $working = $this->settings->all($school)['academic']['working_days'];
        if (! in_array($due->dayOfWeekIso, array_map('intval', $working), true)) {
            return 0;
        }

        $sent = $this->tenant->runAs($school, function () use ($school, $kind, $due) {
            $n = $this->families($school, $kind, $due);
            if ($kind === 'evening' && $this->settings->all($school)['reminders']['teachers']) {
                $n += $this->teachers($school);
            }

            return $n;
        });
        DB::table('reminder_runs')->where('institution_id', $school->id)->where('kind', $kind)->where('for_date', $due->toDateString())->update(['sent' => $sent]);

        return $sent;
    }

    /** One message per parent/student, listing each child's unfinished homework. */
    private function families(Institution $school, string $kind, CarbonImmutable $due): int
    {
        $session = AcademicSession::current();
        if (! $session) {
            return 0;
        }
        $homework = Homework::query()->withoutGlobalScope('branch')->with('subject:id,name')
            ->where('session_id', $session->id)->whereDate('due_on', $due->toDateString())->get();
        if ($homework->isEmpty()) {
            return 0;
        }

        $enrolled = DB::table('student_enrollments')->join('students', 'students.id', '=', 'student_enrollments.student_id')
            ->where('student_enrollments.institution_id', $school->id)->where('student_enrollments.session_id', $session->id)
            ->where('student_enrollments.status', 'active')->where('students.status', 'active')->whereNull('students.deleted_at')
            ->whereIn('student_enrollments.class_id', $homework->pluck('class_id')->unique())
            ->get(['students.id', 'students.name', 'students.user_id', 'student_enrollments.class_id', 'student_enrollments.section_id']);

        $subs = HomeworkSubmission::query()->whereIn('homework_id', $homework->pluck('id'))->get(['homework_id', 'student_id', 'status'])
            ->keyBy(fn ($s) => $s->homework_id.'-'.$s->student_id);

        // Each child's list of lines.
        $perChild = [];
        foreach ($enrolled as $st) {
            $lines = [];
            foreach ($homework as $h) {
                if ($h->class_id !== $st->class_id || ($h->section_id !== null && $h->section_id !== $st->section_id)) {
                    continue;
                }
                $status = $subs->get($h->id.'-'.$st->id)?->status;
                if (in_array($status, [HomeworkSubmission::SUBMITTED, HomeworkSubmission::RESUBMITTED, HomeworkSubmission::COMPLETED], true)) {
                    continue; // already handed in or done
                }
                $lines[] = trim(($h->subject?->name ? $h->subject->name.': ' : '').Str::limit($h->title, 50)).($status === HomeworkSubmission::RETURNED ? ' (returned — please correct)' : '');
            }
            if ($lines) {
                $perChild[$st->id] = ['name' => Str::of($st->name)->before(' ')->value() ?: $st->name, 'user_id' => $st->user_id, 'lines' => $lines];
            }
        }
        if (! $perChild) {
            return 0;
        }

        // Who should hear about which child: the student and their parents.
        $recipients = [];
        foreach ($perChild as $sid => $c) {
            if ($c['user_id']) {
                $recipients[$c['user_id']][] = $sid;
            }
        }
        DB::table('guardians')->join('guardian_student', 'guardian_student.guardian_id', '=', 'guardians.id')
            ->whereIn('guardian_student.student_id', array_keys($perChild))->whereNotNull('guardians.user_id')
            ->get(['guardians.user_id', 'guardian_student.student_id'])
            ->each(function ($r) use (&$recipients) {
                $recipients[$r->user_id][] = $r->student_id;
            });

        $pref = $kind === 'evening' ? 'reminders_evening' : 'reminders_morning';
        $users = User::query()->whereIn('id', array_keys($recipients))->where('status', 'active')->get(['id', 'preferences'])
            ->filter(fn (User $u) => $u->prefers($pref));

        $title = $kind === 'evening' ? 'Homework for tomorrow' : 'Homework due today';
        $n = 0;
        foreach ($users as $u) {
            $children = array_values(array_unique($recipients[$u->id]));
            $body = $this->body($children, $perChild);
            $this->notifications->notify([$u->id], 'reminder', $title, $body,
                route('tenant.portal.homework', ['institution' => $school->slug, 'child' => count($children) === 1 ? $children[0] : null]));
            $n++;
        }

        return $n;
    }

    /** "Ahmed: Maths: Ex 4.2 · English: 5 sentences" — one child per line, kept short for the lock screen. */
    private function body(array $children, array $perChild): string
    {
        $parts = [];
        foreach ($children as $sid) {
            $c = $perChild[$sid];
            $parts[] = (count($children) > 1 ? $c['name'].' — ' : '').implode(' · ', $c['lines']);
        }

        return Str::limit(implode("\n", $parts), 290);
    }

    /** Teachers who set homework with hand-ins still to check. */
    private function teachers(Institution $school): int
    {
        $waiting = HomeworkSubmission::query()->join('homework', 'homework.id', '=', 'homework_submissions.homework_id')
            ->whereIn('homework_submissions.status', [HomeworkSubmission::SUBMITTED, HomeworkSubmission::RESUBMITTED])
            ->whereNotNull('homework.created_by')
            ->selectRaw('homework.created_by as user_id, count(*) as n')->groupBy('homework.created_by')->pluck('n', 'user_id');
        if ($waiting->isEmpty()) {
            return 0;
        }
        $users = User::query()->whereIn('id', $waiting->keys())->where('status', 'active')->get(['id', 'preferences'])
            ->filter(fn (User $u) => $u->prefers('reminders_evening'));
        foreach ($users as $u) {
            $n = (int) $waiting[$u->id];
            $this->notifications->notify([$u->id], 'reminder', $n === 1 ? '1 hand-in to check' : "{$n} hand-ins to check",
                'Homework handed in by students is waiting for you on the Homework page.',
                route('tenant.homework.index', ['institution' => $school->slug]));
        }

        return $users->count();
    }

    /** For the settings page: what the last runs did. */
    public static function lastRuns(int $institutionId): Collection
    {
        return DB::table('reminder_runs')->where('institution_id', $institutionId)->orderByDesc('id')->limit(6)
            ->get(['kind', 'for_date', 'sent', 'ran_at']);
    }
}
