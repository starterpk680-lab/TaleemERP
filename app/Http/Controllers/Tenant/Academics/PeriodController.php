<?php

namespace App\Http\Controllers\Tenant\Academics;

use App\Core\Tenancy\BranchContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\Period;
use App\Models\Academics\TimetableEntry;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The bell schedule of the active branch. */
class PeriodController extends Controller
{
    public function index(Request $request, BranchContext $branch): Response
    {
        $used = TimetableEntry::query()->selectRaw('period_id, count(*) as c')->groupBy('period_id')->pluck('c', 'period_id');

        return Inertia::render('tenant/academics/periods', [
            'periods' => Period::query()->orderBy('sort_order')->orderBy('starts_at')->get()->map(fn (Period $p) => [
                'id' => $p->id, 'name' => $p->name, 'starts_at' => substr($p->starts_at, 0, 5), 'ends_at' => substr($p->ends_at, 0, 5), 'is_break' => $p->is_break, 'entries' => (int) ($used[$p->id] ?? 0),
            ]),
            'branch' => $branch->get()?->only(['id', 'name']),
            'canEdit' => $request->user()->hasPermission('timetable.edit'),
        ]);
    }

    public function store(Request $request, BranchContext $branch): RedirectResponse
    {
        abort_if($branch->id() === null, 422);
        Period::query()->create($this->validated($request) + ['sort_order' => (int) Period::query()->max('sort_order') + 1]);
        $this->resort();
        $this->toast('Period added.');

        return back();
    }

    /** Create a standard day in one go: N periods of M minutes with an optional break. */
    public function generate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'starts_at' => ['required', 'date_format:H:i'],
            'count' => ['required', 'integer', 'between:1,12'],
            'minutes' => ['required', 'integer', 'between:20,120'],
            'break_after' => ['nullable', 'integer', 'min:1', 'lt:count'],
            'break_minutes' => ['nullable', 'integer', 'between:5,90'],
        ]);
        if (Period::query()->exists()) {
            return back()->withErrors(['count' => 'This branch already has periods. Edit them, or delete them first.']);
        }

        DB::transaction(function () use ($data) {
            $t = CarbonImmutable::createFromFormat('H:i', $data['starts_at']);
            $order = 0;
            for ($i = 1; $i <= $data['count']; $i++) {
                $end = $t->addMinutes($data['minutes']);
                Period::query()->create(['name' => "Period {$i}", 'starts_at' => $t->format('H:i'), 'ends_at' => $end->format('H:i'), 'sort_order' => $order++, 'is_break' => false]);
                $t = $end;
                if (($data['break_after'] ?? null) === $i && ($data['break_minutes'] ?? 0) > 0) {
                    $end = $t->addMinutes($data['break_minutes']);
                    Period::query()->create(['name' => 'Break', 'starts_at' => $t->format('H:i'), 'ends_at' => $end->format('H:i'), 'sort_order' => $order++, 'is_break' => true]);
                    $t = $end;
                }
            }
        });
        $this->toast('School day created.');

        return back();
    }

    public function update(Request $request, Period $period): RedirectResponse
    {
        $data = $this->validated($request);
        if ($data['is_break'] && TimetableEntry::query()->where('period_id', $period->id)->exists()) {
            return back()->withErrors(['is_break' => 'This period has lessons in the timetable, so it cannot become a break.']);
        }
        $period->update($data);
        $this->resort();
        $this->toast('Period saved.');

        return back();
    }

    public function destroy(Period $period): RedirectResponse
    {
        $count = TimetableEntry::query()->where('period_id', $period->id)->count();
        if ($count > 0) {
            return back()->withErrors(['period' => "{$count} lessons use this period. Clear them from the timetable first."]);
        }
        $period->delete();
        $this->toast('Period deleted.');

        return back();
    }

    /** Keep the order matching the start times. */
    private function resort(): void
    {
        foreach (Period::query()->orderBy('starts_at')->get() as $i => $p) {
            if ($p->sort_order !== $i) {
                $p->forceFill(['sort_order' => $i])->saveQuietly();
            }
        }
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'is_break' => ['boolean'],
        ]);
    }
}
