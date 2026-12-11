<?php

namespace App\Http\Controllers\Tenant\Reports;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Exams\ExamController;
use App\Models\Academics\SchoolClass;
use App\Models\Exams\Exam;
use App\Modules\Reports\ReportCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reports hub: one place for every report, with table/chart, filters and exports. */
class ReportController extends Controller
{
    public function __construct(private TenantContext $tenant, private ReportCatalog $catalog) {}

    public function index(Request $request): Response|JsonResponse
    {
        $u = $request->user();
        $list = collect(ReportCatalog::definitions())->filter(fn ($d, $k) => ReportCatalog::allowed($u, $k))
            ->map(fn ($d, $k) => ['key' => $k, 'title' => $d['title'], 'description' => $d['description'], 'group' => $d['group']])->values();

        return $this->respondPage($request, 'tenant/reports/index', [
            'groups' => collect(ReportCatalog::GROUPS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'reports' => $list->where('group', $key)->values()])->filter(fn ($g) => $g['reports']->isNotEmpty())->values(),
            'canExport' => $u->is_owner || $u->hasPermission('reports.export'),
        ]);
    }

    public function show(Request $request, string $report): Response|JsonResponse
    {
        abort_unless(ReportCatalog::allowed($request->user(), $report), 404);
        $def = ReportCatalog::definitions()[$report];
        $f = ReportCatalog::filters($request->query());
        $u = $request->user();

        return $this->respondPage($request, 'tenant/reports/show', [
            'report' => ['key' => $report, 'title' => $def['title'], 'description' => $def['description'], 'group' => ReportCatalog::GROUPS[$def['group']], 'filters' => $def['filters']],
            'filters' => $f,
            'result' => $this->catalog->run($report, $f),
            'options' => [
                'classes' => in_array('class', $def['filters'], true) ? SchoolClass::query()->ordered()->get(['id', 'name']) : [],
                'exams' => in_array('exam', $def['filters'], true) ? Exam::query()->latest('id')->limit(30)->get(['id', 'name']) : [],
            ],
            'canExport' => $u->is_owner || $u->hasPermission('reports.export') || $u->hasAnyPermission(['fees.reports', 'accounts.reports', 'attendance.reports']),
        ]);
    }

    public function export(Request $request, string $report): View|HttpResponse|StreamedResponse
    {
        $u = $request->user();
        abort_unless(ReportCatalog::allowed($u, $report), 404);
        abort_unless($u->is_owner || $u->hasPermission('reports.export') || $u->hasAnyPermission(['fees.reports', 'accounts.reports', 'attendance.reports']), 403);
        $def = ReportCatalog::definitions()[$report];
        $f = ReportCatalog::filters($request->query());
        $r = $this->catalog->run($report, $f);
        $format = in_array($request->query('format'), ['xlsx', 'csv', 'pdf', 'print'], true) ? $request->query('format') : 'xlsx';
        $name = $report.'-'.now()->format('Ymd');
        $plain = fn ($row) => array_map(fn ($c) => $row[$c['key']] ?? '', $r['columns']);

        if (in_array($format, ['xlsx', 'csv'], true)) {
            return response()->streamDownload(function () use ($r, $format, $plain) {
                $w = $format === 'csv' ? new CsvWriter : new XlsxWriter;
                $w->openToFile('php://output');
                $w->addRow(Row::fromValues(array_column($r['columns'], 'label')));
                foreach ($r['rows'] as $row) {
                    $w->addRow(Row::fromValues($plain($row)));
                }
                if (! empty($r['totals'])) {
                    $w->addRow(Row::fromValues($plain($r['totals'])));
                }
                $w->close();
            }, "{$name}.{$format}");
        }
        $inst = $this->tenant->require();
        $data = ['institution' => $inst, 'phone' => PhoneNumber::display($inst->phone), 'title' => $def['title'], 'r' => $r, 'f' => $f, 'filtersUsed' => $def['filters'], 'pdf' => $format === 'pdf'];
        if ($format === 'print') {
            return view('print.report', $data);
        }
        $m = ExamController::mpdf(count($r['columns']) > 6 ? 'L' : 'P');
        $m->SetTitle($def['title']);
        $m->WriteHTML(view('print.report', $data)->render());

        return response($m->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'.pdf"']);
    }
}
