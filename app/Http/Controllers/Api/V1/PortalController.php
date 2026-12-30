<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithEtag;
use App\Http\Controllers\Controller;
use App\Models\Extras\Event;
use App\Models\Extras\LibraryIssue;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Diary\DiaryService;
use App\Modules\Portal\PortalData;
use App\Modules\Portal\PortalService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Parent / student app: everything about the signed-in user's own children.
 * The child id in the URL is only accepted if it is one of the user's
 * children (otherwise 404) — the same rule as the website portal, using the
 * same PortalData service so the numbers always match.
 */
class PortalController extends Controller
{
    use RespondsWithEtag;

    private const FILES = 'api.v1.files.show';

    public function __construct(private TenantContext $tenant, private PortalService $portal, private PortalData $data) {}

    private function child(Request $request, int $child): Student
    {
        $found = $this->portal->children($request->user())->firstWhere('id', $child);
        abort_if($found === null, 404, 'Student not found.');

        return $found;
    }

    private function modules(): array
    {
        $i = $this->tenant->require();

        return ['fees' => $i->hasModule('fees'), 'exams' => $i->hasModule('exams'), 'homework' => $i->hasModule('homework'), 'notices' => $i->hasModule('communication')];
    }

    /** Home screen of one child: today, pending homework, latest diary, fees, latest result, notices. */
    public function summary(Request $request, int $child, DiaryService $diary): JsonResponse
    {
        $c = $this->child($request, $child);
        $m = $this->modules();
        $today = LocalDate::today();
        $homework = $m['homework'] ? $this->data->homeworkRows($c, $today->toDateString(), 20, null, self::FILES) : [];

        return $this->etagJson($request, [
            'child' => ['id' => $c->id, 'name' => $c->name, 'admission_no' => $c->admission_no, 'class' => $c->currentEnrollment?->label(), 'status' => $c->status, 'photo_url' => $c->photo ? route(self::FILES, ['uuid' => $c->photo->uuid]) : null],
            'modules' => $m,
            'today' => $today->toDateString(),
            'summary' => $this->data->summary($c),
            'timetable_today' => $c->currentEnrollment ? $this->data->timetable($c, (int) $today->isoWeekday()) : [],
            'homework_due' => array_slice($homework, 0, 5),
            'homework_due_count' => count($homework),
            'diary' => $diary->forStudent($c, 3, null, null, self::FILES)->values(),
            'notices' => $m['notices'] ? $this->data->noticeRows($request->user(), collect([$c]), 3, self::FILES) : [],
        ]);
    }

    /** Diary, newest first. ?before=YYYY-MM-DD for older pages. */
    public function diary(Request $request, int $child, DiaryService $diary): JsonResponse
    {
        $c = $this->child($request, $child);
        $before = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('before')) ? $request->query('before') : null;
        $rows = $diary->forStudent($c, 30, $before, null, self::FILES)->values();

        return $this->etagJson($request, ['data' => $rows, 'next_before' => $rows->count() === 30 ? $rows->last()['date'] : null]);
    }

    public function homework(Request $request, int $child): JsonResponse
    {
        abort_unless($this->tenant->require()->hasModule('homework'), 404, 'Homework is not included in this school’s plan.');
        $c = $this->child($request, $child);
        $today = LocalDate::today();

        return $this->etagJson($request, [
            'today' => $today->toDateString(),
            'upcoming' => $this->data->homeworkRows($c, $today->toDateString(), 50, null, self::FILES),
            'past' => $this->data->homeworkRows($c, $today->subDays(30)->toDateString(), 50, $today->subDay()->toDateString(), self::FILES),
        ]);
    }

    public function attendance(Request $request, int $child): JsonResponse
    {
        $c = $this->child($request, $child);
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? CarbonImmutable::createFromFormat('!Y-m', $request->query('month')) : LocalDate::today()->startOfMonth();

        return $this->etagJson($request, $this->data->attendanceMonth($c, $month));
    }

    public function results(Request $request, int $child): JsonResponse
    {
        abort_unless($this->tenant->require()->hasModule('exams'), 404, 'Results are not included in this school’s plan.');

        return $this->etagJson($request, ['data' => $this->data->resultRows($this->child($request, $child))]);
    }

    public function fees(Request $request, int $child): JsonResponse
    {
        abort_unless($this->tenant->require()->hasModule('fees'), 404, 'Fees are not included in this school’s plan.');

        return $this->etagJson($request, $this->data->feesData($this->child($request, $child)));
    }

    public function timetable(Request $request, int $child): JsonResponse
    {
        return $this->etagJson($request, ['data' => $this->data->timetable($this->child($request, $child))]);
    }

    /** Notices for the whole family (all of the user's children). */
    public function notices(Request $request): JsonResponse
    {
        abort_unless($this->tenant->require()->hasModule('communication'), 404, 'Notices are not included in this school’s plan.');

        return $this->etagJson($request, ['data' => $this->data->noticeRows($request->user(), $this->portal->children($request->user()), 50, self::FILES)]);
    }

    /** Library books the child has now (and recent returns), with due dates and fines. */
    public function library(Request $request, int $child): JsonResponse
    {
        abort_unless($this->tenant->require()->hasModule('library'), 404, 'The library is not included in this school’s plan.');
        $c = $this->child($request, $child);
        $today = LocalDate::today();
        $rows = LibraryIssue::query()->withoutGlobalScope('branch')->where('borrower_type', 'student')->where('borrower_id', $c->id)
            ->where(fn ($q) => $q->whereNull('returned_on')->orWhere('returned_on', '>=', $today->subDays(90)->toDateString()))
            ->with(['book' => fn ($q) => $q->withoutGlobalScope('branch')->select('id', 'title', 'author')])->orderByRaw('returned_on is not null')->orderBy('due_on')->limit(30)->get();

        return $this->etagJson($request, ['today' => $today->toDateString(), 'data' => $rows->map(fn ($i) => [
            'id' => $i->id, 'title' => $i->book?->title, 'author' => $i->book?->author,
            'issued_on' => $i->issued_on->toDateString(), 'due_on' => $i->due_on->toDateString(), 'returned_on' => $i->returned_on?->toDateString(),
            'overdue' => $i->returned_on === null && $i->due_on->lt($today), 'fine' => (float) $i->fine,
        ])->values()]);
    }

    /** School calendar for families: events for everyone, parents or students, and holidays, for the children's campuses. */
    public function events(Request $request): JsonResponse
    {
        abort_unless($this->tenant->require()->hasModule('events'), 404, 'The calendar is not included in this school’s plan.');
        $u = $request->user();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? CarbonImmutable::createFromFormat('!Y-m', $request->query('month')) : LocalDate::today()->startOfMonth();
        $branches = $this->portal->children($u)->pluck('branch_id')->filter()->unique();
        $audiences = $u->user_type === User::TYPE_STUDENT ? ['everyone', 'students'] : ['everyone', 'parents', 'students'];
        $events = Event::query()->withoutGlobalScope('branch')
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branches))
            ->where(fn ($q) => $q->whereIn('audience', $audiences)->orWhere('type', 'holiday'))
            ->where('ends_on', '>=', $month->startOfMonth()->toDateString())->where('starts_on', '<=', $month->endOfMonth()->toDateString())
            ->orderBy('starts_on')->get();

        return $this->etagJson($request, [
            'month' => $month->format('Y-m'), 'today' => LocalDate::today()->toDateString(),
            'types' => Event::TYPES,
            'events' => $events->map(fn ($e) => ['id' => $e->id, 'title' => $e->title, 'type' => $e->type, 'description' => $e->description, 'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on->toDateString(),
                'start_time' => $e->start_time ? substr($e->start_time, 0, 5) : null, 'end_time' => $e->end_time ? substr($e->end_time, 0, 5) : null, 'location' => $e->location])->values(),
        ]);
    }
}
