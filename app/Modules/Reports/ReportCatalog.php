<?php

namespace App\Modules\Reports;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Accounts\Expense;
use App\Models\Accounts\Income;
use App\Models\Attendance\AttendanceSheet;
use App\Models\Attendance\StaffAttendance;
use App\Models\Attendance\StudentAttendance;
use App\Models\Communication\Message;
use App\Models\Communication\MessageProvider;
use App\Models\Employee;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamResult;
use App\Models\Extras\InventoryItem;
use App\Models\Extras\LibraryBook;
use App\Models\Extras\LibraryIssue;
use App\Models\Fees\FeeInvoice;
use App\Models\Fees\FeePayment;
use App\Models\Hr\LeaveApplication;
use App\Models\Hr\PayrollRun;
use App\Models\Hr\SalaryPayment;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every report in the Reports hub. A report declares its filters, the permission
 * and module it needs, and returns columns + rows (+ an optional chart). The
 * same data drives the screen (table or chart), print, PDF, Excel and CSV.
 *
 * Column types: text, number, money, percent, date.
 */
class ReportCatalog
{
    public const GROUPS = ['students' => 'Students', 'attendance' => 'Attendance', 'fees' => 'Fees', 'accounts' => 'Accounts', 'exams' => 'Examinations', 'hr' => 'HR & payroll', 'communication' => 'Communication', 'library' => 'Library & inventory'];

    public function __construct(private TenantContext $tenant, private BranchContext $branch) {}

    /** @return array<string, array{title: string, group: string, description: string, module: string, permissions: list<string>, filters: list<string>}> */
    public static function definitions(): array
    {
        return [
            'class-strength' => ['title' => 'Class strength', 'group' => 'students', 'description' => 'Active students in each class and section, boys and girls.', 'module' => 'students', 'permissions' => ['students.view', 'reports.view'], 'filters' => []],
            'admissions' => ['title' => 'Admissions by month', 'group' => 'students', 'description' => 'New admissions in a date range, month by month.', 'module' => 'students', 'permissions' => ['students.view', 'reports.view'], 'filters' => ['range']],
            'student-list' => ['title' => 'Student list', 'group' => 'students', 'description' => 'Students with class, guardian and contact, filtered by class and status.', 'module' => 'students', 'permissions' => ['students.view'], 'filters' => ['class', 'status']],
            'attendance-daily' => ['title' => 'Daily attendance summary', 'group' => 'attendance', 'description' => 'Present, absent, late and leave for each school day.', 'module' => 'attendance', 'permissions' => ['attendance.reports'], 'filters' => ['range', 'class']],
            'attendance-low' => ['title' => 'Low attendance', 'group' => 'attendance', 'description' => 'Students whose attendance is below a percentage in a date range.', 'module' => 'attendance', 'permissions' => ['attendance.reports'], 'filters' => ['range', 'class', 'threshold']],
            'staff-attendance' => ['title' => 'Staff attendance', 'group' => 'attendance', 'description' => 'Each staff member’s attendance in a date range.', 'module' => 'attendance', 'permissions' => ['staff_attendance.view'], 'filters' => ['range']],
            'fee-collection' => ['title' => 'Fee collection', 'group' => 'fees', 'description' => 'Fees received per day (or month for long ranges), by payment method.', 'module' => 'fees', 'permissions' => ['fees.reports'], 'filters' => ['range']],
            'fee-defaulters' => ['title' => 'Fee defaulters', 'group' => 'fees', 'description' => 'Students with unpaid fees past the due date.', 'module' => 'fees', 'permissions' => ['fees.reports'], 'filters' => ['class', 'min_due']],
            'fee-class-outstanding' => ['title' => 'Billed vs collected by class', 'group' => 'fees', 'description' => 'Fees billed, collected and outstanding for each class, for invoices due in a date range.', 'module' => 'fees', 'permissions' => ['fees.reports'], 'filters' => ['range']],
            'expenses-category' => ['title' => 'Expenses by category', 'group' => 'accounts', 'description' => 'Approved expenses in a date range, by category.', 'module' => 'fees', 'permissions' => ['accounts.reports'], 'filters' => ['range']],
            'income-expense' => ['title' => 'Income and expenses by month', 'group' => 'accounts', 'description' => 'Fees and other income against expenses and salaries, month by month.', 'module' => 'fees', 'permissions' => ['accounts.reports'], 'filters' => ['range']],
            'exam-class-summary' => ['title' => 'Exam result summary', 'group' => 'exams', 'description' => 'Pass rate, average and highest percentage for each class in an exam.', 'module' => 'exams', 'permissions' => ['results.calculate', 'report_cards.print', 'exams.view'], 'filters' => ['exam']],
            'exam-subject-average' => ['title' => 'Subject averages', 'group' => 'exams', 'description' => 'Average, highest and lowest marks and pass rate per subject.', 'module' => 'exams', 'permissions' => ['results.calculate', 'report_cards.print', 'exams.view'], 'filters' => ['exam', 'class']],
            'exam-toppers' => ['title' => 'Position holders', 'group' => 'exams', 'description' => 'First three positions in each class.', 'module' => 'exams', 'permissions' => ['results.calculate', 'report_cards.print', 'exams.view'], 'filters' => ['exam']],
            'payroll-summary' => ['title' => 'Payroll by month', 'group' => 'hr', 'description' => 'Gross, deductions, net and paid salaries for each payroll month.', 'module' => 'payroll', 'permissions' => ['payroll.view'], 'filters' => ['range']],
            'leave-summary' => ['title' => 'Leave taken', 'group' => 'hr', 'description' => 'Approved leave days per staff member in a date range.', 'module' => 'payroll', 'permissions' => ['leave.approve', 'leave.view'], 'filters' => ['range']],
            'sms-usage' => ['title' => 'SMS usage', 'group' => 'communication', 'description' => 'Messages and SMS parts sent each month, delivered and failed.', 'module' => 'communication', 'permissions' => ['messages.send', 'messages.bulk'], 'filters' => ['range']],
            'library-overdue' => ['title' => 'Overdue library books', 'group' => 'library', 'description' => 'Books not returned by their due date.', 'module' => 'library', 'permissions' => ['library.view', 'library.issue'], 'filters' => []],
            'inventory-stock' => ['title' => 'Inventory stock', 'group' => 'library', 'description' => 'Stock in hand per item with the value at average purchase cost.', 'module' => 'inventory', 'permissions' => ['inventory.view'], 'filters' => []],
        ];
    }

    public static function allowed(User $u, string $key): bool
    {
        $d = self::definitions()[$key] ?? null;
        if (! $d || ! $u->institution?->hasModule($d['module'])) {
            return false;
        }

        return $u->is_owner || $u->hasAnyPermission($d['permissions']);
    }

    /** Normalised filters with defaults. */
    public static function filters(array $q): array
    {
        $today = LocalDate::today();
        $date = fn ($v, $d) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $d;
        $from = $date($q['from'] ?? null, $today->startOfMonth()->toDateString());
        $to = $date($q['to'] ?? null, $today->toDateString());
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'from' => $from, 'to' => $to,
            'class' => isset($q['class']) && ctype_digit((string) $q['class']) ? (int) $q['class'] : null,
            'status' => in_array($q['status'] ?? null, ['active', 'withdrawn', 'transferred', 'graduated', 'all'], true) ? $q['status'] : 'active',
            'exam' => isset($q['exam']) && ctype_digit((string) $q['exam']) ? (int) $q['exam'] : null,
            'threshold' => isset($q['threshold']) && is_numeric($q['threshold']) ? max(1, min(100, (float) $q['threshold'])) : 75.0,
            'min_due' => isset($q['min_due']) && is_numeric($q['min_due']) ? max(0, (float) $q['min_due']) : 1.0,
        ];
    }

    /** @return array{columns: list<array{key: string, label: string, type: string}>, rows: list<array<string, mixed>>, totals?: array<string, mixed>, chart?: array{type: string, x: string, series: list<array{key: string, label: string}>}, note?: string} */
    public function run(string $key, array $f): array
    {
        $method = 'r'.str_replace(' ', '', ucwords(str_replace('-', ' ', $key)));

        return $this->{$method}($f);
    }

    private static function col(string $key, string $label, string $type = 'text'): array
    {
        return compact('key', 'label', 'type');
    }

    private function classIds(?int $only = null): Collection
    {
        return SchoolClass::query()->when($only, fn ($q) => $q->whereKey($only))->pluck('id');
    }

    private function totals(array $rows, array $keys, string $labelKey, string $label = 'Total'): array
    {
        $t = [$labelKey => $label];
        foreach ($keys as $k) {
            $t[$k] = round(array_sum(array_column($rows, $k)), 2);
        }

        return $t;
    }

    /** Months between two dates as Y-m. */
    private static function months(string $from, string $to): array
    {
        $out = [];
        for ($m = CarbonImmutable::parse($from)->startOfMonth(); $m->lte(CarbonImmutable::parse($to)); $m = $m->addMonth()) {
            $out[] = $m->format('Y-m');
        }

        return $out;
    }

    private static function monthLabel(string $ym): string
    {
        return CarbonImmutable::createFromFormat('!Y-m', $ym)->format('M Y');
    }

    /* ------------------------------------------------------------ students */

    private function rClassStrength(array $f): array
    {
        $session = AcademicSession::current();
        $rows = [];
        if ($session) {
            $counts = StudentEnrollment::query()->where('student_enrollments.session_id', $session->id)->where('student_enrollments.status', 'active')
                ->join('students', 'students.id', '=', 'student_enrollments.student_id')->where('students.status', 'active')->whereNull('students.deleted_at')
                ->selectRaw('student_enrollments.section_id, students.gender, count(*) c')->groupBy('student_enrollments.section_id', 'students.gender')->get();
            foreach (SchoolClass::query()->ordered()->with('sections')->get() as $class) {
                foreach ($class->sections->sortBy('name') as $s) {
                    $b = (int) $counts->where('section_id', $s->id)->where('gender', 'male')->sum('c');
                    $g = (int) $counts->where('section_id', $s->id)->where('gender', '!=', 'male')->sum('c');
                    $rows[] = ['class' => $class->name, 'section' => $s->name, 'label' => $class->name.' – '.$s->name, 'boys' => $b, 'girls' => $g, 'total' => $b + $g, 'capacity' => $s->capacity ?? null];
                }
            }
        }

        return [
            'columns' => [self::col('class', 'Class'), self::col('section', 'Section'), self::col('boys', 'Boys', 'number'), self::col('girls', 'Girls', 'number'), self::col('total', 'Total', 'number')],
            'rows' => $rows, 'totals' => $this->totals($rows, ['boys', 'girls', 'total'], 'class'),
            'chart' => ['type' => 'bar', 'x' => 'label', 'series' => [['key' => 'boys', 'label' => 'Boys'], ['key' => 'girls', 'label' => 'Girls']]],
        ];
    }

    private function rAdmissions(array $f): array
    {
        $by = Student::query()->whereBetween('admission_date', [$f['from'], $f['to']])->get(['admission_date', 'gender'])->groupBy(fn ($s) => $s->admission_date->format('Y-m'));
        $rows = array_map(fn ($m) => ['month' => self::monthLabel($m), 'boys' => ($by[$m] ?? collect())->where('gender', 'male')->count(), 'girls' => ($by[$m] ?? collect())->where('gender', '!=', 'male')->count(), 'total' => ($by[$m] ?? collect())->count()], self::months($f['from'], $f['to']));

        return [
            'columns' => [self::col('month', 'Month'), self::col('boys', 'Boys', 'number'), self::col('girls', 'Girls', 'number'), self::col('total', 'Admissions', 'number')],
            'rows' => $rows, 'totals' => $this->totals($rows, ['boys', 'girls', 'total'], 'month'),
            'chart' => ['type' => 'bar', 'x' => 'month', 'series' => [['key' => 'total', 'label' => 'Admissions']]],
        ];
    }

    private function rStudentList(array $f): array
    {
        $session = AcademicSession::current();
        $q = Student::query()->with(['guardians', 'currentEnrollment.schoolClass', 'currentEnrollment.section'])->orderBy('name');
        if ($f['status'] !== 'all') {
            $q->where('status', $f['status']);
        }
        if ($f['class'] && $session) {
            $q->whereIn('id', StudentEnrollment::query()->where('session_id', $session->id)->where('class_id', $f['class'])->select('student_id'));
        }
        $rows = $q->limit(5000)->get()->map(function (Student $s) {
            $g = $s->primaryGuardian();

            return ['admission_no' => $s->admission_no, 'name' => $s->name, 'father_name' => $s->father_name, 'class' => $s->currentEnrollment?->label(), 'roll_no' => $s->currentEnrollment?->roll_no,
                'gender' => ucfirst((string) $s->gender), 'guardian' => $g?->name, 'phone' => PhoneNumber::display($g?->phone ?? $s->phone), 'admission_date' => $s->admission_date?->toDateString(), 'status' => ucfirst($s->status)];
        })->all();

        return ['columns' => [self::col('admission_no', 'Adm. no.'), self::col('name', 'Name'), self::col('father_name', 'Father'), self::col('class', 'Class'), self::col('roll_no', 'Roll', 'number'), self::col('gender', 'Gender'), self::col('guardian', 'Guardian'), self::col('phone', 'Mobile'), self::col('admission_date', 'Admitted', 'date'), self::col('status', 'Status')], 'rows' => $rows];
    }

    /* ---------------------------------------------------------- attendance */

    private function rAttendanceDaily(array $f): array
    {
        $sheets = AttendanceSheet::query()->whereBetween('date', [$f['from'], $f['to']])->whereIn('class_id', $this->classIds($f['class']))->get()->groupBy(fn ($s) => $s->date->toDateString());
        $rows = $sheets->sortKeys()->map(function ($g, $d) {
            $p = $g->sum('present') + $g->sum('late');
            $t = $p + $g->sum('absent') + $g->sum('leave');

            return ['date' => $d, 'sections' => $g->count(), 'present' => (int) $g->sum('present'), 'late' => (int) $g->sum('late'), 'absent' => (int) $g->sum('absent'), 'leave' => (int) $g->sum('leave'), 'percent' => $t ? round($p * 100 / $t, 1) : null];
        })->values()->all();

        return [
            'columns' => [self::col('date', 'Date', 'date'), self::col('sections', 'Sections marked', 'number'), self::col('present', 'Present', 'number'), self::col('late', 'Late', 'number'), self::col('absent', 'Absent', 'number'), self::col('leave', 'Leave', 'number'), self::col('percent', 'Attendance', 'percent')],
            'rows' => $rows, 'chart' => ['type' => 'bar', 'x' => 'date', 'series' => [['key' => 'present', 'label' => 'Present'], ['key' => 'absent', 'label' => 'Absent']]],
        ];
    }

    private function rAttendanceLow(array $f): array
    {
        $session = AcademicSession::current();
        if (! $session) {
            return ['columns' => [], 'rows' => [], 'note' => 'No current session.'];
        }
        $enr = StudentEnrollment::query()->where('session_id', $session->id)->where('status', 'active')->whereIn('class_id', $this->classIds($f['class']))
            ->with(['student' => fn ($q) => $q->withoutGlobalScope('branch')->with('guardians'), 'schoolClass', 'section'])->get()->filter(fn ($e) => $e->student?->status === 'active')->keyBy('student_id');
        $c = StudentAttendance::query()->whereIn('student_id', $enr->keys())->whereBetween('date', [$f['from'], $f['to']])->selectRaw('student_id, status, count(*) c')->groupBy('student_id', 'status')->get()->groupBy('student_id');
        $rows = [];
        foreach ($c as $sid => $g) {
            $by = $g->pluck('c', 'status');
            $present = (int) ($by['present'] ?? 0) + (int) ($by['late'] ?? 0);
            $total = $present + (int) ($by['absent'] ?? 0) + (int) ($by['leave'] ?? 0);
            $pct = $total ? round($present * 100 / $total, 1) : null;
            if ($pct !== null && $pct < $f['threshold']) {
                $e = $enr[$sid];
                $rows[] = ['admission_no' => $e->student->admission_no, 'name' => $e->student->name, 'class' => $e->label(), 'present' => $present, 'absent' => (int) ($by['absent'] ?? 0), 'leave' => (int) ($by['leave'] ?? 0), 'days' => $total, 'percent' => $pct, 'phone' => PhoneNumber::display($e->student->primaryGuardian()?->phone)];
            }
        }
        usort($rows, fn ($a, $b) => $a['percent'] <=> $b['percent']);

        return ['columns' => [self::col('admission_no', 'Adm. no.'), self::col('name', 'Name'), self::col('class', 'Class'), self::col('present', 'Present', 'number'), self::col('absent', 'Absent', 'number'), self::col('leave', 'Leave', 'number'), self::col('days', 'Days', 'number'), self::col('percent', 'Attendance', 'percent'), self::col('phone', 'Parent mobile')], 'rows' => $rows, 'note' => 'Below '.$f['threshold'].'%.'];
    }

    private function rStaffAttendance(array $f): array
    {
        $staff = Employee::query()->where('status', 'active')->orderBy('name')->get(['id', 'name', 'employee_no', 'designation']);
        $c = StaffAttendance::query()->whereIn('employee_id', $staff->pluck('id'))->whereBetween('date', [$f['from'], $f['to']])->selectRaw('employee_id, status, count(*) c')->groupBy('employee_id', 'status')->get()->groupBy('employee_id');
        $rows = $staff->map(function ($e) use ($c) {
            $by = ($c[$e->id] ?? collect())->pluck('c', 'status');
            $present = (int) ($by['present'] ?? 0) + (int) ($by['late'] ?? 0) + (int) ($by['half_day'] ?? 0);
            $total = $present + (int) ($by['absent'] ?? 0) + (int) ($by['leave'] ?? 0);

            return ['employee_no' => $e->employee_no, 'name' => $e->name, 'designation' => $e->designation, 'present' => $present, 'late' => (int) ($by['late'] ?? 0), 'absent' => (int) ($by['absent'] ?? 0), 'leave' => (int) ($by['leave'] ?? 0), 'percent' => $total ? round($present * 100 / $total, 1) : null];
        })->all();

        return ['columns' => [self::col('employee_no', 'Emp. no.'), self::col('name', 'Name'), self::col('designation', 'Designation'), self::col('present', 'Present', 'number'), self::col('late', 'Late', 'number'), self::col('absent', 'Absent', 'number'), self::col('leave', 'Leave', 'number'), self::col('percent', 'Attendance', 'percent')], 'rows' => $rows,
            'chart' => ['type' => 'bar', 'x' => 'name', 'series' => [['key' => 'present', 'label' => 'Present'], ['key' => 'absent', 'label' => 'Absent']]]];
    }

    /* ---------------------------------------------------------------- fees */

    private function rFeeCollection(array $f): array
    {
        $monthly = CarbonImmutable::parse($f['from'])->diffInDays(CarbonImmutable::parse($f['to'])) > 62;
        $pay = FeePayment::query()->where('status', 'valid')->whereBetween('paid_on', [$f['from'], $f['to']])->get(['paid_on', 'amount', 'method', 'receipt_group']);
        $methods = $pay->pluck('method')->unique()->sort()->values();
        $rows = $pay->groupBy(fn ($p) => $monthly ? $p->paid_on->format('Y-m') : $p->paid_on->toDateString())->sortKeys()->map(function ($g, $k) use ($methods, $monthly) {
            $r = ['period' => $monthly ? self::monthLabel($k) : $k, 'receipts' => $g->pluck('receipt_group')->unique()->count(), 'amount' => round($g->sum('amount'), 2)];
            foreach ($methods as $m) {
                $r['m_'.$m] = round($g->where('method', $m)->sum('amount'), 2);
            }

            return $r;
        })->values()->all();
        $cols = [self::col('period', $monthly ? 'Month' : 'Date', $monthly ? 'text' : 'date'), self::col('receipts', 'Receipts', 'number')];
        foreach ($methods as $m) {
            $cols[] = self::col('m_'.$m, FeePayment::METHODS[$m] ?? ucfirst($m), 'money');
        }
        $cols[] = self::col('amount', 'Total', 'money');

        return ['columns' => $cols, 'rows' => $rows, 'totals' => $this->totals($rows, array_merge(['receipts', 'amount'], $methods->map(fn ($m) => 'm_'.$m)->all()), 'period'),
            'chart' => ['type' => 'bar', 'x' => 'period', 'series' => [['key' => 'amount', 'label' => 'Collected']]]];
    }

    private function rFeeDefaulters(array $f): array
    {
        $today = LocalDate::today()->toDateString();
        $q = FeeInvoice::query()->open()->where('due_date', '<', $today);
        if ($f['class']) {
            $q->where('class_id', $f['class']);
        }
        $inv = $q->get(['student_id', 'total', 'paid', 'due_date', 'period', 'title'])->groupBy('student_id');
        $students = Student::query()->withoutGlobalScope('branch')->whereIn('id', $inv->keys())->with(['guardians', 'currentEnrollment.schoolClass', 'currentEnrollment.section'])->get()->keyBy('id');
        $rows = [];
        foreach ($inv as $sid => $g) {
            $due = round($g->sum(fn ($i) => (float) $i->total - (float) $i->paid), 2);
            $s = $students[$sid] ?? null;
            if (! $s || $due < $f['min_due']) {
                continue;
            }
            $rows[] = ['admission_no' => $s->admission_no, 'name' => $s->name, 'class' => $s->currentEnrollment?->label(), 'guardian' => $s->primaryGuardian()?->name, 'phone' => PhoneNumber::display($s->primaryGuardian()?->phone),
                'invoices' => $g->count(), 'oldest' => $g->min('due_date')?->toDateString(), 'days' => (int) CarbonImmutable::parse($g->min('due_date'))->diffInDays(LocalDate::today()), 'due' => $due];
        }
        usort($rows, fn ($a, $b) => $b['due'] <=> $a['due']);

        return ['columns' => [self::col('admission_no', 'Adm. no.'), self::col('name', 'Student'), self::col('class', 'Class'), self::col('guardian', 'Guardian'), self::col('phone', 'Mobile'), self::col('invoices', 'Unpaid invoices', 'number'), self::col('oldest', 'Oldest due', 'date'), self::col('days', 'Days overdue', 'number'), self::col('due', 'Amount due', 'money')],
            'rows' => $rows, 'totals' => $this->totals($rows, ['invoices', 'due'], 'admission_no')];
    }

    private function rFeeClassOutstanding(array $f): array
    {
        $inv = FeeInvoice::query()->where('status', '!=', 'cancelled')->whereBetween('due_date', [$f['from'], $f['to']])->selectRaw('class_id, count(*) n, sum(total) billed, sum(paid) paid')->groupBy('class_id')->get()->keyBy('class_id');
        $rows = SchoolClass::query()->ordered()->get(['id', 'name'])->filter(fn ($c) => isset($inv[$c->id]))->map(fn ($c) => [
            'class' => $c->name, 'invoices' => (int) $inv[$c->id]->n, 'billed' => round((float) $inv[$c->id]->billed, 2), 'collected' => round((float) $inv[$c->id]->paid, 2),
            'outstanding' => round((float) $inv[$c->id]->billed - (float) $inv[$c->id]->paid, 2), 'percent' => (float) $inv[$c->id]->billed > 0 ? round((float) $inv[$c->id]->paid * 100 / (float) $inv[$c->id]->billed, 1) : null,
        ])->values()->all();

        return ['columns' => [self::col('class', 'Class'), self::col('invoices', 'Invoices', 'number'), self::col('billed', 'Billed', 'money'), self::col('collected', 'Collected', 'money'), self::col('outstanding', 'Outstanding', 'money'), self::col('percent', 'Recovered', 'percent')],
            'rows' => $rows, 'totals' => $this->totals($rows, ['invoices', 'billed', 'collected', 'outstanding'], 'class'),
            'chart' => ['type' => 'bar', 'x' => 'class', 'series' => [['key' => 'collected', 'label' => 'Collected'], ['key' => 'outstanding', 'label' => 'Outstanding']]]];
    }

    /* ------------------------------------------------------------ accounts */

    private function rExpensesCategory(array $f): array
    {
        $rows = Expense::query()->where('status', 'approved')->whereBetween('spent_on', [$f['from'], $f['to']])->with('category:id,name')->get()->groupBy('category_id')
            ->map(fn ($g) => ['category' => $g->first()->category?->name ?? '—', 'entries' => $g->count(), 'amount' => round($g->sum('amount'), 2)])->sortByDesc('amount')->values()->all();

        return ['columns' => [self::col('category', 'Category'), self::col('entries', 'Entries', 'number'), self::col('amount', 'Amount', 'money')], 'rows' => $rows, 'totals' => $this->totals($rows, ['entries', 'amount'], 'category'),
            'chart' => ['type' => 'bar', 'x' => 'category', 'series' => [['key' => 'amount', 'label' => 'Spent']]]];
    }

    private function rIncomeExpense(array $f): array
    {
        $ym = fn ($d) => $d->format('Y-m');
        $fees = FeePayment::query()->where('status', 'valid')->whereBetween('paid_on', [$f['from'], $f['to']])->get(['paid_on', 'amount'])->groupBy(fn ($p) => $ym($p->paid_on))->map->sum('amount');
        $other = Income::query()->whereBetween('received_on', [$f['from'], $f['to']])->get(['received_on', 'amount'])->groupBy(fn ($p) => $ym($p->received_on))->map->sum('amount');
        $exp = Expense::query()->where('status', 'approved')->whereBetween('spent_on', [$f['from'], $f['to']])->get(['spent_on', 'amount'])->groupBy(fn ($p) => $ym($p->spent_on))->map->sum('amount');
        $sal = $this->tenant->require()->hasModule('payroll') ? SalaryPayment::query()->where('status', 'valid')->whereBetween('paid_on', [$f['from'], $f['to']])->get(['paid_on', 'amount'])->groupBy(fn ($p) => $ym($p->paid_on))->map->sum('amount') : collect();
        $rows = array_map(function ($m) use ($fees, $other, $exp, $sal) {
            $in = (float) ($fees[$m] ?? 0) + (float) ($other[$m] ?? 0);
            $out = (float) ($exp[$m] ?? 0) + (float) ($sal[$m] ?? 0);

            return ['month' => self::monthLabel($m), 'fees' => round((float) ($fees[$m] ?? 0), 2), 'other' => round((float) ($other[$m] ?? 0), 2), 'expenses' => round((float) ($exp[$m] ?? 0), 2), 'salaries' => round((float) ($sal[$m] ?? 0), 2), 'income' => round($in, 2), 'spending' => round($out, 2), 'net' => round($in - $out, 2)];
        }, self::months($f['from'], $f['to']));

        return ['columns' => [self::col('month', 'Month'), self::col('fees', 'Fees', 'money'), self::col('other', 'Other income', 'money'), self::col('expenses', 'Expenses', 'money'), self::col('salaries', 'Salaries', 'money'), self::col('net', 'Net', 'money')],
            'rows' => $rows, 'totals' => $this->totals($rows, ['fees', 'other', 'expenses', 'salaries', 'net'], 'month'),
            'chart' => ['type' => 'bar', 'x' => 'month', 'series' => [['key' => 'income', 'label' => 'Income'], ['key' => 'spending', 'label' => 'Spending']]]];
    }

    /* --------------------------------------------------------------- exams */

    private function exam(array $f): ?Exam
    {
        // Default: the latest exam that has results (a re-exam is only a part of a class).
        return $f['exam'] ? Exam::query()->find($f['exam']) : (Exam::query()->has('results')->where('type', '!=', Exam::REEXAM)->latest('id')->first() ?? Exam::query()->latest('id')->first());
    }

    private function rExamClassSummary(array $f): array
    {
        $exam = $this->exam($f);
        if (! $exam) {
            return ['columns' => [], 'rows' => [], 'note' => 'No exams yet.'];
        }
        $res = ExamResult::query()->where('exam_id', $exam->id)->get()->groupBy('class_id');
        $rows = SchoolClass::query()->ordered()->get(['id', 'name'])->filter(fn ($c) => isset($res[$c->id]))->map(function ($c) use ($res) {
            $g = $res[$c->id];
            $done = $g->where('result', '!=', 'incomplete');

            return ['class' => $c->name, 'students' => $g->count(), 'pass' => $g->where('result', 'pass')->count(), 'fail' => $g->where('result', 'fail')->count(), 'incomplete' => $g->where('result', 'incomplete')->count(),
                'pass_rate' => $done->count() ? round($g->where('result', 'pass')->count() * 100 / $done->count(), 1) : null, 'average' => $done->count() ? round($done->avg('percentage'), 1) : null, 'highest' => $g->max('percentage')];
        })->values()->all();

        return ['columns' => [self::col('class', 'Class'), self::col('students', 'Students', 'number'), self::col('pass', 'Passed', 'number'), self::col('fail', 'Failed', 'number'), self::col('incomplete', 'Incomplete', 'number'), self::col('pass_rate', 'Pass rate', 'percent'), self::col('average', 'Average', 'percent'), self::col('highest', 'Highest', 'percent')],
            'rows' => $rows, 'note' => $exam->name.($exam->published_at ? '' : ' (not published)'),
            'chart' => ['type' => 'bar', 'x' => 'class', 'series' => [['key' => 'pass_rate', 'label' => 'Pass rate %'], ['key' => 'average', 'label' => 'Average %']]]];
    }

    private function rExamSubjectAverage(array $f): array
    {
        $exam = $this->exam($f);
        if (! $exam) {
            return ['columns' => [], 'rows' => [], 'note' => 'No exams yet.'];
        }
        $res = ExamResult::query()->where('exam_id', $exam->id)->when($f['class'], fn ($q) => $q->where('class_id', $f['class']))->get(['subjects']);
        $by = [];
        foreach ($res as $r) {
            foreach ($r->subjects as $s) {
                if (! $s['entered']) {
                    continue;
                }
                $pct = $s['total'] > 0 ? (($s['obtained'] ?? 0) * 100 / $s['total']) : 0;
                $by[$s['subject']][] = ['pct' => $pct, 'pass' => $s['pass']];
            }
        }
        ksort($by);
        $rows = [];
        foreach ($by as $subject => $list) {
            $p = array_column($list, 'pct');
            $rows[] = ['subject' => $subject, 'students' => count($list), 'average' => round(array_sum($p) / count($p), 1), 'highest' => round(max($p), 1), 'lowest' => round(min($p), 1), 'pass_rate' => round(count(array_filter(array_column($list, 'pass'))) * 100 / count($list), 1)];
        }

        return ['columns' => [self::col('subject', 'Subject'), self::col('students', 'Students', 'number'), self::col('average', 'Average', 'percent'), self::col('highest', 'Highest', 'percent'), self::col('lowest', 'Lowest', 'percent'), self::col('pass_rate', 'Pass rate', 'percent')],
            'rows' => $rows, 'note' => $exam->name, 'chart' => ['type' => 'bar', 'x' => 'subject', 'series' => [['key' => 'average', 'label' => 'Average %']]]];
    }

    private function rExamToppers(array $f): array
    {
        $exam = $this->exam($f);
        if (! $exam) {
            return ['columns' => [], 'rows' => [], 'note' => 'No exams yet.'];
        }
        $classes = SchoolClass::query()->withoutGlobalScope('branch')->pluck('name', 'id');
        $order = SchoolClass::query()->ordered()->pluck('id')->flip();
        $rows = ExamResult::query()->where('exam_id', $exam->id)->whereBetween('position_class', [1, 3])->with('student:id,name,admission_no')->get()
            ->sortBy(fn ($r) => [$order[$r->class_id] ?? 999, $r->position_class])->values()
            ->map(fn ($r) => ['class' => $classes[$r->class_id] ?? '', 'position' => $r->position_class, 'admission_no' => $r->student?->admission_no, 'name' => $r->student?->name, 'obtained' => $r->obtained, 'total' => $r->total, 'percentage' => $r->percentage, 'grade' => $r->grade])->all();

        return ['columns' => [self::col('class', 'Class'), self::col('position', 'Position', 'number'), self::col('admission_no', 'Adm. no.'), self::col('name', 'Name'), self::col('obtained', 'Marks', 'number'), self::col('total', 'Out of', 'number'), self::col('percentage', '%', 'percent'), self::col('grade', 'Grade')], 'rows' => $rows, 'note' => $exam->name];
    }

    /* ------------------------------------------------------------------ hr */

    private function rPayrollSummary(array $f): array
    {
        $runs = PayrollRun::query()->whereBetween('period', [substr($f['from'], 0, 7), substr($f['to'], 0, 7)])->withCount('payslips')->withSum('payslips as gross', 'gross')->withSum('payslips as deductions', 'total_deductions')->withSum('payslips as net', 'net')->withSum('payslips as paid', 'paid')->orderBy('period')->get();
        $rows = $runs->map(fn ($r) => ['month' => self::monthLabel($r->period), 'status' => ucfirst($r->status), 'staff' => $r->payslips_count, 'gross' => round((float) $r->gross, 2), 'deductions' => round((float) $r->deductions, 2), 'net' => round((float) $r->net, 2), 'paid' => round((float) $r->paid, 2), 'unpaid' => round((float) $r->net - (float) $r->paid, 2)])->all();

        return ['columns' => [self::col('month', 'Month'), self::col('status', 'Status'), self::col('staff', 'Staff', 'number'), self::col('gross', 'Gross', 'money'), self::col('deductions', 'Deductions', 'money'), self::col('net', 'Net', 'money'), self::col('paid', 'Paid', 'money'), self::col('unpaid', 'Unpaid', 'money')],
            'rows' => $rows, 'totals' => $this->totals($rows, ['gross', 'deductions', 'net', 'paid', 'unpaid'], 'month'), 'chart' => ['type' => 'bar', 'x' => 'month', 'series' => [['key' => 'net', 'label' => 'Net salary'], ['key' => 'paid', 'label' => 'Paid']]]];
    }

    private function rLeaveSummary(array $f): array
    {
        $staff = Employee::query()->orderBy('name')->get(['id', 'name', 'employee_no'])->keyBy('id');
        $apps = LeaveApplication::query()->whereIn('employee_id', $staff->keys())->where('status', 'approved')->where('from_date', '<=', $f['to'])->where('to_date', '>=', $f['from'])->with('type:id,name')->get();
        $types = $apps->pluck('type.name')->filter()->unique()->sort()->values();
        $rows = $apps->groupBy('employee_id')->map(function ($g, $eid) use ($staff, $types) {
            $r = ['employee_no' => $staff[$eid]->employee_no ?? '', 'name' => $staff[$eid]->name ?? '', 'applications' => $g->count(), 'days' => (float) $g->sum('days')];
            foreach ($types as $i => $t) {
                $r['t'.$i] = (float) $g->where('type.name', $t)->sum('days');
            }

            return $r;
        })->sortByDesc('days')->values()->all();
        $cols = [self::col('employee_no', 'Emp. no.'), self::col('name', 'Name'), self::col('applications', 'Applications', 'number')];
        foreach ($types as $i => $t) {
            $cols[] = self::col('t'.$i, $t, 'number');
        }
        $cols[] = self::col('days', 'Total days', 'number');

        return ['columns' => $cols, 'rows' => $rows];
    }

    /* ------------------------------------------------------- communication */

    private function rSmsUsage(array $f): array
    {
        $msgs = Message::query()->whereBetween('created_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get(['created_at', 'channel', 'segments', 'status', 'provider_id']);
        $costs = MessageProvider::query()->pluck('cost_per_sms', 'id');
        $rows = array_map(function ($m) use ($msgs, $costs) {
            $g = $msgs->filter(fn ($x) => $x->created_at->format('Y-m') === $m);
            $sms = $g->where('channel', 'sms');

            return ['month' => self::monthLabel($m), 'sms' => $sms->count(), 'parts' => (int) $sms->sum('segments'), 'delivered' => $sms->where('status', 'delivered')->count(), 'failed' => $sms->whereIn('status', ['failed', 'expired'])->count(), 'whatsapp' => $g->where('channel', 'whatsapp')->count(),
                'cost' => round($sms->whereNotIn('status', ['failed', 'expired'])->sum(fn ($x) => $x->segments * (float) ($costs[$x->provider_id] ?? 0)), 2)];
        }, self::months($f['from'], $f['to']));

        return ['columns' => [self::col('month', 'Month'), self::col('sms', 'SMS', 'number'), self::col('parts', 'SMS parts', 'number'), self::col('delivered', 'Delivered', 'number'), self::col('failed', 'Failed', 'number'), self::col('whatsapp', 'WhatsApp', 'number'), self::col('cost', 'Est. cost', 'money')],
            'rows' => $rows, 'totals' => $this->totals($rows, ['sms', 'parts', 'delivered', 'failed', 'whatsapp', 'cost'], 'month'), 'chart' => ['type' => 'bar', 'x' => 'month', 'series' => [['key' => 'parts', 'label' => 'SMS parts']]]];
    }

    /* -------------------------------------------------- library, inventory */

    private function rLibraryOverdue(array $f): array
    {
        $today = LocalDate::today();
        $issues = LibraryIssue::query()->whereIn('book_id', LibraryBook::query()->select('id'))->whereNull('returned_on')->where('due_on', '<', $today->toDateString())->with('book:id,title,accession_no')->orderBy('due_on')->get();
        $students = Student::query()->withoutGlobalScope('branch')->whereIn('id', $issues->where('borrower_type', 'student')->pluck('borrower_id'))->get(['id', 'name', 'admission_no'])->keyBy('id');
        $staff = Employee::query()->withoutGlobalScope('branch')->whereIn('id', $issues->where('borrower_type', 'employee')->pluck('borrower_id'))->pluck('name', 'id');
        $rows = $issues->map(fn ($i) => ['book' => $i->book?->title, 'accession_no' => $i->book?->accession_no, 'borrower' => $i->borrower_type === 'student' ? ($students[$i->borrower_id]->name ?? '') : ($staff[$i->borrower_id] ?? ''), 'type' => $i->borrower_type === 'student' ? 'Student' : 'Staff', 'issued_on' => $i->issued_on->toDateString(), 'due_on' => $i->due_on->toDateString(), 'days' => (int) $i->due_on->diffInDays($today)])->all();

        return ['columns' => [self::col('book', 'Book'), self::col('accession_no', 'Acc. no.'), self::col('borrower', 'Borrower'), self::col('type', 'Type'), self::col('issued_on', 'Issued', 'date'), self::col('due_on', 'Due', 'date'), self::col('days', 'Days late', 'number')], 'rows' => $rows];
    }

    private function rInventoryStock(array $f): array
    {
        $items = InventoryItem::query()->orderBy('category')->orderBy('name')->get();
        $avg = DB::table('inventory_movements')->whereIn('item_id', $items->pluck('id'))->where('type', 'in')->whereNotNull('unit_cost')->selectRaw('item_id, sum(quantity * unit_cost) / nullif(sum(quantity), 0) avg_cost')->groupBy('item_id')->pluck('avg_cost', 'item_id');
        $rows = $items->map(fn ($i) => ['name' => $i->name, 'category' => $i->category, 'location' => $i->location, 'stock' => $i->stock, 'unit' => $i->unit, 'min_stock' => $i->min_stock, 'low' => $i->isLow() ? 'Low' : '', 'value' => isset($avg[$i->id]) ? round($i->stock * (float) $avg[$i->id], 2) : null])->all();

        return ['columns' => [self::col('name', 'Item'), self::col('category', 'Category'), self::col('location', 'Kept at'), self::col('stock', 'In stock', 'number'), self::col('unit', 'Unit'), self::col('min_stock', 'Warn below', 'number'), self::col('low', 'Status'), self::col('value', 'Value', 'money')], 'rows' => $rows, 'totals' => $this->totals($rows, ['value'], 'name')];
    }
}
