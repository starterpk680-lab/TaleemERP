<?php

namespace App\Http\Controllers\Tenant\Extras;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamPaper;
use App\Models\Extras\Event;
use App\Models\Institution;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Response;

/** Events calendar: school events and holidays plus exam papers from the Examinations module; private iCal feed. */
class EventController extends Controller
{
    public function __construct(private TenantContext $tenant, private BranchContext $branch) {}

    public static function feedToken(Institution $i): string
    {
        return substr(hash_hmac('sha256', 'calendar:'.$i->id, (string) config('app.key')), 0, 40);
    }

    public function index(Request $request): Response|JsonResponse
    {
        $u = $request->user();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? CarbonImmutable::createFromFormat('!Y-m', $request->query('month')) : LocalDate::today()->startOfMonth();
        $from = $month->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY);
        $to = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);
        $inst = $this->tenant->require();

        return $this->respondPage($request, 'tenant/events/index', [
            'month' => $month->format('Y-m'),
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'events' => $this->events($from, $to)->values(),
            'exams' => $inst->hasModule('exams') ? $this->examDays($from, $to) : [],
            'upcoming' => Event::query()->forBranch($this->branch->id())->where('ends_on', '>=', LocalDate::today()->toDateString())->orderBy('starts_on')->limit(8)->get()->map(fn ($e) => $this->row($e)),
            'types' => Event::TYPES,
            'audiences' => Event::AUDIENCES,
            'today' => LocalDate::today()->toDateString(),
            'feedUrl' => route('calendar.feed', ['institution' => $inst->slug, 'token' => self::feedToken($inst)]),
            'can' => ['create' => $u->is_owner || $u->hasPermission('events.create'), 'edit' => $u->is_owner || $u->hasPermission('events.edit'), 'delete' => $u->is_owner || $u->hasPermission('events.delete')],
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $e = Event::query()->create($this->validated($request) + ['created_by' => $request->user()->id]);

        return $this->respondDone($request, 'Added to the calendar.', ['id' => $e->id], status: 201);
    }

    public function update(Request $request, Event $event): RedirectResponse|JsonResponse
    {
        $this->own($event);
        $event->update($this->validated($request));

        return $this->respondDone($request, 'Event updated.');
    }

    public function destroy(Request $request, Event $event): RedirectResponse|JsonResponse
    {
        $this->own($event);
        $event->delete();

        return $this->respondDone($request, 'Event removed.');
    }

    /** Private iCal feed (Google Calendar / phone "subscribe by URL"). */
    public function feed(string $institution, string $token): \Illuminate\Http\Response
    {
        $inst = Institution::query()->where('slug', $institution)->where('status', 'active')->first();
        abort_unless($inst && hash_equals(self::feedToken($inst), $token), 404);

        return $this->tenant->runAs($inst, function () use ($inst) {
            $from = LocalDate::today()->subMonths(2);
            $to = LocalDate::today()->addMonths(12);
            $esc = fn ($s) => str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], (string) $s);
            $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//TaleemERP//Calendar//EN', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:'.$esc($inst->name), 'X-WR-TIMEZONE:Asia/Karachi'];
            $stamp = now()->utc()->format('Ymd\THis\Z');
            foreach (Event::query()->where('audience', '!=', 'staff')->where('ends_on', '>=', $from->toDateString())->where('starts_on', '<=', $to->toDateString())->get() as $e) {
                $lines = array_merge($lines, ['BEGIN:VEVENT', 'UID:event-'.$e->id.'@taleemerp', 'DTSTAMP:'.$stamp, 'DTSTART;VALUE=DATE:'.$e->starts_on->format('Ymd'), 'DTEND;VALUE=DATE:'.$e->ends_on->addDay()->format('Ymd'), 'SUMMARY:'.$esc((Event::TYPES[$e->type] ?? '').': '.$e->title), 'DESCRIPTION:'.$esc($e->description), 'LOCATION:'.$esc($e->location), 'END:VEVENT']);
            }
            if ($inst->hasModule('exams')) {
                foreach ($this->examDays($from, $to, false) as $d) {
                    $lines = array_merge($lines, ['BEGIN:VEVENT', 'UID:exam-'.$d['exam_id'].'-'.$d['date'].'@taleemerp', 'DTSTAMP:'.$stamp, 'DTSTART;VALUE=DATE:'.str_replace('-', '', $d['date']), 'DTEND;VALUE=DATE:'.CarbonImmutable::parse($d['date'])->addDay()->format('Ymd'), 'SUMMARY:'.$esc($d['title']), 'DESCRIPTION:'.$esc(implode("\n", $d['papers'])), 'END:VEVENT']);
                }
            }
            $lines[] = 'END:VCALENDAR';

            return response(implode("\r\n", array_map(fn ($l) => mb_strcut($l, 0, 900), $lines))."\r\n", 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Cache-Control' => 'private, max-age=900']);
        });
    }

    private function events(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Event::query()->forBranch($this->branch->id())->where('ends_on', '>=', $from->toDateString())->where('starts_on', '<=', $to->toDateString())->orderBy('starts_on')->get()->map(fn ($e) => $this->row($e));
    }

    /** One entry per exam per day, listing the papers. */
    private function examDays(CarbonImmutable $from, CarbonImmutable $to, bool $branchOnly = true): array
    {
        $exams = ($branchOnly ? Exam::query() : Exam::query()->withoutGlobalScope('branch'))->pluck('name', 'id');
        $papers = ExamPaper::query()->whereIn('exam_id', $exams->keys())->whereBetween('date', [$from->toDateString(), $to->toDateString()])->with(['subject:id,name', 'schoolClass:id,name'])->orderBy('date')->orderBy('start_time')->get();

        return $papers->groupBy(fn ($p) => $p->exam_id.'|'.$p->date->toDateString())->map(fn ($g) => [
            'exam_id' => $g->first()->exam_id, 'date' => $g->first()->date->toDateString(), 'title' => $exams[$g->first()->exam_id] ?? 'Exam',
            'papers' => $g->map(fn ($p) => ($p->schoolClass?->name ?? '').': '.($p->subject?->name ?? ''))->unique()->values()->all(),
        ])->values()->all();
    }

    private function row(Event $e): array
    {
        return ['id' => $e->id, 'title' => $e->title, 'type' => $e->type, 'description' => $e->description, 'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on->toDateString(),
            'start_time' => $e->start_time ? substr($e->start_time, 0, 5) : null, 'end_time' => $e->end_time ? substr($e->end_time, 0, 5) : null, 'location' => $e->location, 'audience' => $e->audience, 'all_branches' => $e->branch_id === null];
    }

    private function own(Event $e): void
    {
        abort_if($e->branch_id !== null && $this->branch->id() !== null && $e->branch_id !== $this->branch->id(), 404);
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'type' => ['required', Rule::in(array_keys(Event::TYPES))], 'description' => ['nullable', 'string', 'max:2000'],
            'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'start_time' => ['nullable', 'date_format:H:i'], 'end_time' => ['nullable', 'date_format:H:i'], 'location' => ['nullable', 'string', 'max:120'],
            'audience' => ['required', Rule::in(array_keys(Event::AUDIENCES))], 'all_branches' => ['boolean'],
        ]);
        $d['branch_id'] = ! empty($d['all_branches']) ? null : $this->branch->id();
        unset($d['all_branches']);

        return $d;
    }
}
