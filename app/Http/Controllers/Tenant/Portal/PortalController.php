<?php

namespace App\Http\Controllers\Tenant\Portal;

use App\Core\Phone\PhoneNumber;
use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Exams\ResultController;
use App\Http\Controllers\Tenant\Fees\CollectionController;
use App\Models\Academics\Period;
use App\Models\Branch;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamResult;
use App\Models\Fees\FeePayment;
use App\Models\Students\Student;
use App\Modules\Diary\DiaryService;
use App\Modules\Homework\SubmissionService;
use App\Modules\Portal\PortalData;
use App\Modules\Portal\PortalService;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    public function __construct(private TenantContext $tenant, private PortalService $portal, private PortalData $data) {}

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
            return $this->page($request, 'portal/home', null, ['summary' => null, 'notices' => $this->data->noticeRows($request->user(), collect()), 'today' => [], 'homework' => []]);
        }
        $inst = $this->tenant->require();
        $today = LocalDate::today();
        $e = $child->currentEnrollment;
        $children = $this->portal->children($request->user());

        return $this->page($request, 'portal/home', $child, [
            'summary' => $this->data->summary($child),
            // Every child of the family at a glance (parents with more than one child).
            'family' => $children->count() > 1 ? $children->map(fn ($c) => PortalService::childRow($c) + $this->data->summary($c) + ['homework_due' => $inst->hasModule('homework') ? count($this->data->homeworkRows($c, $today->toDateString(), 50)) : null])->values() : [],
            'today' => $e ? $this->data->timetable($child, (int) $today->isoWeekday()) : [],
            'homework' => $inst->hasModule('homework') ? $this->data->homeworkRows($child, $today->toDateString(), 5) : [],
            'notices' => $this->data->noticeRows($request->user(), collect([$child]), 3),
        ]);
    }

    public function timetablePage(Request $request, InstitutionSettings $settings): Response
    {
        $child = $this->requireChild($request);
        $periods = Period::query()->withoutGlobalScope('branch')->where('branch_id', $child->branch_id)->orderBy('sort_order')->get(['id', 'name', 'starts_at', 'ends_at', 'is_break']);

        return $this->page($request, 'portal/timetable', $child, [
            'entries' => $this->data->timetable($child),
            'periods' => $periods->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'time' => substr((string) $p->starts_at, 0, 5).'–'.substr((string) $p->ends_at, 0, 5), 'is_break' => (bool) $p->is_break]),
            'days' => array_values(array_map('intval', $settings->get($this->tenant->require(), 'academic.working_days', [1, 2, 3, 4, 5, 6]))),
            'today' => (int) LocalDate::today()->isoWeekday(),
        ]);
    }

    public function attendance(Request $request): Response
    {
        $child = $this->requireChild($request);
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? CarbonImmutable::createFromFormat('!Y-m', $request->query('month')) : LocalDate::today()->startOfMonth();

        return $this->page($request, 'portal/attendance', $child, $this->data->attendanceMonth($child, $month));
    }

    public function homework(Request $request): Response
    {
        abort_unless($this->tenant->require()->hasModule('homework'), 404);
        $child = $this->requireChild($request);

        return $this->page($request, 'portal/homework', $child, [
            'upcoming' => $this->data->homeworkRows($child, LocalDate::today()->toDateString(), 50),
            'past' => $this->data->homeworkRows($child, LocalDate::today()->subDays(30)->toDateString(), 50, LocalDate::today()->subDay()->toDateString()),
            'today' => LocalDate::today()->toDateString(),
        ]);
    }

    /** Parent/student hands in homework from the website (same rules as the app). */
    public function submitHomework(Request $request, int $homework, SubmissionService $submissions): RedirectResponse
    {
        abort_unless($this->tenant->require()->hasModule('homework'), 404);
        $child = $this->requireChild($request);
        $h = $submissions->homeworkForChild($child, $homework);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'files' => ['nullable', 'array', 'max:'.SubmissionService::MAX_FILES],
            'files.*' => ['file', 'max:8192'],
        ]);
        $s = $submissions->submit($h, $child, $request->user(), $data['body'] ?? null, (array) $request->file('files', []));
        $this->toast($s->version > 1 ? 'Corrected work sent to the teacher.' : 'Homework handed in. The teacher will check it.');

        return back();
    }

    public function results(Request $request): Response
    {
        abort_unless($this->tenant->require()->hasModule('exams'), 404);
        $child = $this->requireChild($request);

        return $this->page($request, 'portal/results', $child, ['results' => $this->data->resultRows($child)]);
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

        return $this->page($request, 'portal/fees', $child, $this->data->feesData($child));
    }

    /** Daily diary / classwork of the selected child's class. */
    public function diary(Request $request, DiaryService $diary): Response
    {
        $child = $this->requireChild($request);

        return $this->page($request, 'portal/diary', $child, ['entries' => $diary->forStudent($child, 60)->values()]);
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

        return $this->page($request, 'portal/notices', $child, ['notices' => $this->data->noticeRows($request->user(), $this->portal->children($request->user()), 50)]);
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
}
