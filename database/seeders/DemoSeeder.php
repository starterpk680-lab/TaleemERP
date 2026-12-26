<?php

namespace Database\Seeders;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\Period;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Academics\TimetableEntry;
use App\Models\Accounts\Expense;
use App\Models\Accounts\ExpenseCategory;
use App\Models\Accounts\Income;
use App\Models\Accounts\IncomeCategory;
use App\Models\Attendance\StaffAttendance;
use App\Models\Branch;
use App\Models\Communication\MessageTemplate;
use App\Models\Communication\Notice;
use App\Models\Employee;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamMark;
use App\Models\Exams\ExamPaper;
use App\Models\Exams\ExamResult;
use App\Models\Exams\QuestionPaper;
use App\Models\Extras\CertificateTemplate;
use App\Models\Extras\Event;
use App\Models\Extras\Homework;
use App\Models\Extras\InventoryItem;
use App\Models\Extras\InventoryMovement;
use App\Models\Extras\LibraryBook;
use App\Models\Extras\LibraryIssue;
use App\Models\Fees\ClassFeeDefault;
use App\Models\Fees\FeeHead;
use App\Models\Fees\FeeInvoice;
use App\Models\Hr\LeaveType;
use App\Models\Hr\SalaryAdvance;
use App\Models\Hr\SalaryComponent;
use App\Models\Institution;
use App\Models\Role;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Attendance\AttendanceService;
use App\Modules\Exams\ExamService;
use App\Modules\Exams\QuestionPaperContent;
use App\Modules\Fees\InvoiceService;
use App\Modules\Fees\PaymentService;
use App\Modules\Hr\LeaveService;
use App\Modules\Hr\PayrollService;
use App\Modules\Hr\SalaryService;
use App\Modules\Platform\Services\InstitutionProvisioner;
use App\Modules\Students\AdmissionService;
use App\Support\LocalDate;
use Illuminate\Database\Seeder;

/**
 * Two sample institutions for local/staging testing (never production).
 * Default password for every demo account: "password".
 */
class DemoSeeder extends Seeder
{
    public function run(InstitutionProvisioner $provisioner, TenantContext $tenant): void
    {
        if (! User::query()->where('email', 'superadmin@taleemerp.test')->exists()) {
            $admin = new User(['name' => 'Platform Admin', 'email' => 'superadmin@taleemerp.test', 'password' => 'password', 'status' => 'active']);
            $admin->user_type = User::TYPE_SUPER_ADMIN;
            $admin->email_verified_at = now();
            $admin->save();
        }

        $schools = [
            ['name' => 'Al-Noor Public School', 'slug' => 'al-noor', 'type' => 'school', 'city' => 'Lahore', 'phone' => '0300-1234567', 'owner' => 'Ayesha Khan', 'email' => 'owner@alnoor.test'],
            ['name' => 'Bright Future Academy', 'slug' => 'bright-future', 'type' => 'academy', 'city' => 'Karachi', 'phone' => '+92 321 7654321', 'owner' => 'Imran Siddiqui', 'email' => 'owner@brightfuture.test'],
        ];

        foreach ($schools as $data) {
            if (Institution::query()->where('slug', $data['slug'])->exists()) {
                continue;
            }

            $result = $provisioner->provision(
                ['name' => $data['name'], 'slug' => $data['slug'], 'type' => $data['type'], 'city' => $data['city'], 'phone' => $data['phone'], 'email' => $data['email']],
                ['name' => $data['owner'], 'email' => $data['email'], 'phone' => $data['phone'], 'password' => 'password'],
            );

            $institution = $result['institution'];

            $tenant->runAs($institution, function () use ($institution) {
                Branch::query()->create(['name' => 'City Campus', 'code' => 'CITY', 'status' => 'active']);

                $accountant = Role::query()->inCurrentTenant()->where('key', 'accountant')->first();
                $teacherRole = Role::query()->inCurrentTenant()->where('key', 'teacher')->first();
                $main = $institution->mainBranch();

                $staff = [
                    ['name' => 'Bilal Ahmed', 'username' => 'bilal', 'type' => User::TYPE_STAFF, 'role' => $accountant],
                    ['name' => 'Sana Malik', 'username' => 'sana', 'type' => User::TYPE_TEACHER, 'role' => $teacherRole],
                ];

                $users = [];
                foreach ($staff as $s) {
                    $user = new User(['name' => $s['name'], 'username' => $s['username'], 'password' => 'password', 'user_type' => $s['type'], 'status' => 'active']);
                    $user->institution_id = $institution->id;
                    $user->save();
                    $user->roles()->attach($s['role']);
                    $user->branches()->attach($main);
                    $users[$s['username']] = $user;
                }

                $this->academics($main, $users);
                $this->students($institution);
                $this->attendance();
                $this->fees();
                $this->hr();
                $this->exams($main);
                $this->schoolLife($main);
                $this->portalLogins($institution);
            });
        }

        $this->command?->info('Demo data ready. Super Admin: superadmin@taleemerp.test / password · School: /app/al-noor/login (owner@alnoor.test or username "bilal") / password');
    }

    /** Sample academic structure so every Phase 4 screen has something to show locally. */
    private function academics(Branch $main, array $users): void
    {
        app(BranchContext::class)->set($main);

        $session = AcademicSession::query()->create(['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31']);
        $session->forceFill(['is_current' => true])->save();

        $emp = fn (string $no, string $name, string $designation, bool $teacher, ?User $user = null) => Employee::query()->create([
            'employee_no' => $no, 'name' => $name, 'designation' => $designation, 'is_teacher' => $teacher, 'employment_type' => 'permanent',
            'status' => 'active', 'joining_date' => '2024-04-01', 'phone' => '+92300'.random_int(1000000, 9999999), 'user_id' => $user?->id,
        ]);
        $sana = $emp('EMP-0001', 'Sana Malik', 'Senior Teacher', true, $users['sana'] ?? null);
        $imran = $emp('EMP-0002', 'Imran Qureshi', 'Mathematics Teacher', true);
        $hina = $emp('EMP-0003', 'Hina Shah', 'English Teacher', true);
        $emp('EMP-0004', 'Bilal Ahmed', 'Accountant', false, $users['bilal'] ?? null);

        $subjects = collect([['English', 'ENG', $hina], ['Urdu', 'URD', $sana], ['Mathematics', 'MATH', $imran], ['General Science', 'SCI', $imran], ['Islamiyat', 'ISL', $sana]])
            ->map(fn ($s) => [Subject::query()->create(['name' => $s[0], 'code' => $s[1], 'type' => 'theory']), $s[2]]);

        $sections = [];
        foreach (range(1, 5) as $n) {
            $class = SchoolClass::query()->create(['name' => "Class {$n}", 'numeric_level' => $n, 'sort_order' => $n]);
            foreach ($n === 5 ? ['A'] : ['A', 'B'] as $i => $name) {
                $sections["{$n}{$name}"] = $class->sections()->create(['name' => $name, 'capacity' => 35, 'class_teacher_id' => [$sana, $hina, $imran][($n + $i) % 3]->id]);
            }
            foreach ($subjects as [$subject, $teacher]) {
                ClassSubject::query()->create(['session_id' => $session->id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id, 'total_marks_default' => 100, 'periods_per_week' => 6]);
            }
        }

        $periods = [];
        foreach ([['Period 1', '08:00', '08:40'], ['Period 2', '08:40', '09:20'], ['Period 3', '09:20', '10:00'], ['Break', '10:00', '10:20', true], ['Period 4', '10:20', '11:00'], ['Period 5', '11:00', '11:40'], ['Period 6', '11:40', '12:20']] as $i => $p) {
            $periods[] = Period::query()->create(['name' => $p[0], 'starts_at' => $p[1], 'ends_at' => $p[2], 'is_break' => $p[3] ?? false, 'sort_order' => $i]);
        }
        $lessons = array_values(array_filter($periods, fn ($p) => ! $p->is_break));
        foreach (range(1, 6) as $day) {
            foreach ($lessons as $i => $period) {
                [$subject, $teacher] = $subjects[($day + $i) % $subjects->count()];
                TimetableEntry::query()->create(['session_id' => $session->id, 'section_id' => $sections['5A']->id, 'day_of_week' => $day, 'period_id' => $period->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id]);
            }
        }
    }

    /**
     * Local demo students only (never run in production). Several families have
     * two or three children so sibling linking and parent logins can be tried.
     */
    private function students(Institution $institution): void
    {
        $owner = User::query()->inCurrentTenant()->where('is_owner', true)->first();
        $session = AcademicSession::current();
        if (! $owner || ! $session) {
            return;
        }
        FeeHead::ensureDefaults();
        $heads = FeeHead::query()->pluck('id', 'code');
        $classes = SchoolClass::query()->ordered()->with('sections')->get();
        foreach ($classes as $class) {
            ClassFeeDefault::query()->create(['session_id' => $session->id, 'class_id' => $class->id, 'fee_head_id' => $heads['TUITION'], 'amount' => 2500 + $class->numeric_level * 250]);
            ClassFeeDefault::query()->create(['session_id' => $session->id, 'class_id' => $class->id, 'fee_head_id' => $heads['ADMISSION'], 'amount' => 5000]);
        }

        // [father, father mobile, mother, children: [name, gender, class level]]
        $families = [
            ['Muhammad Raza', '03001112201', 'Ayesha Raza', [['Ahmed Raza', 'male', 5], ['Fatima Raza', 'female', 3], ['Ali Raza', 'male', 1]]],
            ['Tariq Mehmood', '03211112202', 'Saima Tariq', [['Hamza Tariq', 'male', 4], ['Zainab Tariq', 'female', 2]]],
            ['Khalid Hussain', '03331112203', 'Nadia Khalid', [['Usman Khalid', 'male', 3]]],
            ['Shahid Iqbal', '03451112204', 'Rubina Shahid', [['Maryam Shahid', 'female', 5], ['Hassan Shahid', 'male', 2]]],
            ['Naveed Akhtar', '03011112205', 'Farah Naveed', [['Aliza Naveed', 'female', 1]]],
            ['Asif Javed', '03121112206', 'Sadia Asif', [['Abdullah Asif', 'male', 4]]],
            ['Imtiaz Ali', '03061112207', 'Shazia Imtiaz', [['Hira Imtiaz', 'female', 3], ['Saad Imtiaz', 'male', 3]]],
            ['Rashid Mahmood', '03151112208', 'Uzma Rashid', [['Ibrahim Rashid', 'male', 2]]],
            ['Sajid Anwar', '03221112209', 'Kiran Sajid', [['Eman Sajid', 'female', 4], ['Musa Sajid', 'male', 1]]],
            ['Waqar Younis', '03341112210', 'Amna Waqar', [['Areeba Waqar', 'female', 5]]],
        ];
        $admissions = app(AdmissionService::class);
        $i = 0;
        foreach ($families as [$father, $phone, $mother, $children]) {
            foreach ($children as [$name, $gender, $level]) {
                $class = $classes->firstWhere('numeric_level', $level);
                $section = $class->sections[$i++ % $class->sections->count()];
                $admissions->admit([
                    'name' => $name, 'gender' => $gender, 'date_of_birth' => now()->subYears(5 + $level)->subDays(random_int(0, 300))->toDateString(),
                    'religion' => 'Islam', 'address' => 'House '.random_int(1, 300).', Block '.chr(65 + random_int(0, 6)).', Model Town', 'city' => 'Lahore',
                    'admission_date' => '2026-04-0'.random_int(1, 9), 'session_id' => $session->id, 'section_id' => $section->id,
                    'father' => ['name' => $father, 'phone' => $phone, 'occupation' => 'Business'], 'mother' => ['name' => $mother],
                    'fees' => [['fee_head_id' => $heads['TUITION'], 'amount' => 2500 + $level * 250, 'discount_type' => count($children) > 1 && $level < 3 ? 'percent' : 'none', 'discount_value' => 10, 'discount_reason' => 'Sibling discount']],
                ], $owner);
            }
        }
    }

    /** Local demo only: the last 12 school days of attendance (today left for you to mark). */
    private function attendance(): void
    {
        $owner = User::query()->inCurrentTenant()->where('is_owner', true)->first();
        $session = AcademicSession::current();
        if (! $owner || ! $session) {
            return;
        }
        $service = app(AttendanceService::class);
        $sections = Section::query()->whereIn('class_id', SchoolClass::query()->pluck('id'))->get();
        $day = LocalDate::today();
        $done = 0;
        mt_srand(42);
        while ($done < 12) {
            $day = $day->subDay();
            if (! $service->isWorkingDay($day)) {
                continue;
            }
            foreach ($sections as $section) {
                $roster = $service->roster($section, $session, $day);
                if ($roster->isEmpty()) {
                    continue;
                }
                $marks = [];
                foreach ($roster as $e) {
                    $r = mt_rand(1, 100);
                    $marks[$e->student_id] = ['status' => $r <= 84 ? 'present' : ($r <= 92 ? 'absent' : ($r <= 96 ? 'late' : 'leave'))];
                }
                $service->save($section, $session, $day, $marks, $owner);
            }
            foreach (Employee::query()->where('status', 'active')->get() as $e) {
                $r = mt_rand(1, 100);
                StaffAttendance::query()->create(['employee_id' => $e->id, 'date' => $day->toDateString(), 'status' => $r <= 88 ? 'present' : ($r <= 94 ? 'late' : 'leave'), 'check_in' => $r <= 88 ? '07:50' : '08:20', 'check_out' => '13:40', 'marked_by' => $owner->id]);
            }
            $done++;
        }
    }

    /** Local demo only: last month (mostly paid) and this month's fees, a few expenses and other income. */
    private function fees(): void
    {
        $owner = User::query()->inCurrentTenant()->where('is_owner', true)->first();
        $session = AcademicSession::current();
        if (! $owner || ! $session) {
            return;
        }
        $invoices = app(InvoiceService::class);
        $payments = app(PaymentService::class);
        $today = LocalDate::today();
        foreach ([$today->subMonthNoOverflow()->startOfMonth(), $today->startOfMonth()] as $month) {
            $run = $invoices->createRun(['kind' => 'monthly', 'period' => $month->format('Y-m'), 'title' => 'Monthly fee · '.$month->format('F Y'), 'scope' => 'all', 'issue_date' => $month->toDateString(), 'due_date' => $month->day(10)->toDateString()], $session, $owner);
            $invoices->processRun($run);
        }
        mt_srand(7);
        $last = $today->subMonthNoOverflow()->format('Y-m');
        foreach (FeeInvoice::query()->where('period', $last)->get() as $i => $inv) {
            if (mt_rand(1, 100) <= 80) {
                $payments->collect([$inv->id => ['amount' => $inv->balance()]], ['paid_on' => $today->subMonthNoOverflow()->day(min(8 + $i % 10, 28))->toDateString(), 'method' => $i % 4 === 0 ? 'jazzcash' : 'cash', 'reference' => $i % 4 === 0 ? 'JC'.(100200 + $i) : null], $owner);
            }
        }
        $cat = fn (string $model, string $name) => $model::query()->firstOrCreate(['name' => $name]);
        foreach ([['Electricity', 18500, 'LESCO'], ['Stationery', 4200, 'Al-Fatah Stationers'], ['Repairs & maintenance', 6500, 'Plumber']] as $k => [$c, $amt, $payee]) {
            Expense::query()->create(['category_id' => $cat(ExpenseCategory::class, $c)->id, 'spent_on' => $today->subDays(3 + $k * 4)->toDateString(), 'amount' => $amt, 'payee' => $payee, 'method' => 'cash', 'status' => 'approved', 'created_by' => $owner->id]);
        }
        Income::query()->create(['category_id' => $cat(IncomeCategory::class, 'Canteen / tuck shop')->id, 'received_on' => $today->subDays(5)->toDateString(), 'amount' => 15000, 'payer' => 'Canteen contractor', 'method' => 'cash', 'created_by' => $owner->id]);
    }

    /** Local demo only: salaries, an advance, leave, and last month's payroll (finalized and paid). */
    private function hr(): void
    {
        $owner = User::query()->inCurrentTenant()->where('is_owner', true)->first();
        if (! $owner) {
            return;
        }
        SalaryComponent::ensureDefaults();
        LeaveType::ensureDefaults();
        $hra = SalaryComponent::query()->where('name', 'House rent allowance')->value('id');
        $conv = SalaryComponent::query()->where('name', 'Conveyance allowance')->value('id');
        $salary = app(SalaryService::class);
        $today = LocalDate::today();
        foreach (Employee::query()->where('status', 'active')->orderBy('id')->get() as $i => $e) {
            $basic = $e->is_teacher ? 35000 + ($i % 4) * 5000 : 22000;
            $salary->update($e, $basic, [$hra => 10, $conv => 3000], $today->subMonths(3)->startOfMonth()->toDateString(), 'Joining salary', $owner);
            if ($i === 0) {
                SalaryAdvance::query()->create(['employee_id' => $e->id, 'amount' => 30000, 'given_on' => $today->subMonthNoOverflow()->startOfMonth()->addDays(2)->toDateString(), 'method' => 'cash', 'reason' => 'Family wedding', 'installment' => 10000, 'start_period' => $today->subMonthNoOverflow()->format('Y-m'), 'status' => 'active', 'created_by' => $owner->id]);
            }
            if ($i === 1) {
                $leave = app(LeaveService::class);
                $casual = LeaveType::query()->where('name', 'Casual leave')->value('id');
                $app = $leave->apply($e, ['leave_type_id' => $casual, 'from_date' => $today->addDays(3)->toDateString(), 'to_date' => $today->addDays(4)->toDateString(), 'reason' => 'Sister’s wedding'], $owner);
            }
        }
        $payroll = app(PayrollService::class);
        ['run' => $run] = $payroll->generate($today->subMonthNoOverflow()->format('Y-m'), $owner);
        $payroll->finalize($run, $owner);
        $payroll->pay($run->fresh(), $run->payslips()->pluck('id')->mapWithKeys(fn ($id) => [$id => null])->all(), ['paid_on' => $today->subMonthNoOverflow()->endOfMonth()->toDateString(), 'method' => 'bank', 'reference' => 'Salary transfer'], $owner);
    }

    /** Local demo only: a published term exam with marks and results, an open monthly test, and a sample question paper. */
    private function exams(Branch $main): void
    {
        $owner = User::query()->inCurrentTenant()->where('is_owner', true)->first();
        $session = AcademicSession::current();
        if (! $owner || ! $session) {
            return;
        }
        $service = app(ExamService::class);
        $today = LocalDate::today();
        $term = new Exam(['session_id' => $session->id, 'name' => 'First term exam', 'type' => 'term', 'start_date' => $today->subDays(40)->toDateString(), 'end_date' => $today->subDays(33)->toDateString(), 'instructions' => 'Reach school 15 minutes before each paper. Bring your own stationery.', 'created_by' => $owner->id]);
        $term->forceFill(['branch_id' => $main->id])->save();
        mt_srand(7);
        foreach (SchoolClass::query()->withoutGlobalScope('branch')->where('branch_id', $main->id)->ordered()->get() as $class) {
            $day = $today->subDays(40);
            foreach ($service->classSubjects($term, $class->id) as $s) {
                $paper = ExamPaper::query()->create(['exam_id' => $term->id, 'class_id' => $class->id, 'subject_id' => $s['subject_id'], 'total_marks' => $s['total'], 'date' => $day->toDateString(), 'start_time' => '08:30', 'end_time' => '11:00']);
                $day = $day->addDay();
                foreach ($service->roster($term, $class->id) as $i => $e) {
                    $absent = mt_rand(1, 100) <= 3;
                    $ability = 45 + ($e->student_id * 37) % 50;
                    ExamMark::query()->create(['paper_id' => $paper->id, 'student_id' => $e->student_id, 'is_absent' => $absent, 'marks' => $absent ? null : max(0, min($s['total'], round($s['total'] * ($ability + mt_rand(-15, 12)) / 100))), 'entered_by' => $owner->id]);
                }
            }
        }
        $service->calculate($term);
        ExamResult::query()->where('exam_id', $term->id)->where('result', 'pass')->orderByDesc('percentage')->limit(3)->update(['remarks' => 'Excellent work. Keep it up!']);
        $service->publish($term, $owner);

        $monthly = new Exam(['session_id' => $session->id, 'name' => 'Monthly test', 'type' => 'monthly', 'start_date' => $today->addDays(10)->toDateString(), 'end_date' => $today->addDays(12)->toDateString(), 'created_by' => $owner->id]);
        $monthly->forceFill(['branch_id' => $main->id])->save();
        if ($first = SchoolClass::query()->withoutGlobalScope('branch')->where('branch_id', $main->id)->ordered()->first()) {
            foreach ($service->classSubjects($monthly, $first->id)->take(3) as $i => $s) {
                ExamPaper::query()->create(['exam_id' => $monthly->id, 'class_id' => $first->id, 'subject_id' => $s['subject_id'], 'total_marks' => 25, 'date' => $today->addDays(10 + $i)->toDateString(), 'start_time' => '09:00', 'end_time' => '10:00']);
            }
        }

        $class = SchoolClass::query()->withoutGlobalScope('branch')->where('branch_id', $main->id)->ordered()->first();
        $subject = Subject::query()->where('name', 'like', '%Science%')->first() ?? Subject::query()->first();
        $c = new QuestionPaperContent($main->institution_id);
        ['content' => $content, 'total' => $total] = $c->content(['sections' => [
            ['title' => 'Section A — Objective', 'title_ur' => 'حصہ اول — معروضی', 'instructions' => 'Choose the correct answer.', 'questions' => [
                ['type' => 'mcq', 'marks' => 1, 'text' => 'Which gas do plants take in from the air?', 'text_ur' => 'پودے ہوا سے کون سی گیس لیتے ہیں؟', 'options' => [['text' => 'Oxygen', 'text_ur' => 'آکسیجن'], ['text' => 'Carbon dioxide', 'text_ur' => 'کاربن ڈائی آکسائیڈ'], ['text' => 'Nitrogen', 'text_ur' => 'نائٹروجن'], ['text' => 'Hydrogen', 'text_ur' => 'ہائیڈروجن']]],
                ['type' => 'mcq', 'marks' => 1, 'text' => 'Water boils at ____ °C at sea level.', 'options' => [['text' => '90'], ['text' => '100'], ['text' => '110'], ['text' => '120']]],
                ['type' => 'true_false', 'marks' => 1, 'text' => 'The Sun is a star.', 'text_ur' => 'سورج ایک ستارہ ہے۔'],
                ['type' => 'fill_blank', 'marks' => 1, 'text' => 'The chemical formula of water is H<sub>2</sub>O and it is made of ______ and oxygen.'],
            ]],
            ['title' => 'Section B — Short questions', 'title_ur' => 'حصہ دوم — مختصر سوالات', 'attempt' => 'Attempt any three questions.', 'questions' => [
                ['type' => 'short', 'marks' => 3, 'text' => 'What is photosynthesis? Write its word equation.', 'text_ur' => 'ضیائی تالیف کیا ہے؟ اس کی لفظی مساوات لکھیں۔', 'lines' => 4],
                ['type' => 'short', 'marks' => 3, 'text' => 'Name the three states of matter with one example of each.', 'lines' => 4],
                ['type' => 'short', 'marks' => 3, 'text' => 'Why do we see lightning before we hear thunder?', 'lines' => 4],
                ['type' => 'matching', 'marks' => 4, 'text' => 'Match column A with column B.', 'pairs' => [['left' => 'Heart', 'right' => 'Breathing'], ['left' => 'Lungs', 'right' => 'Pumps blood'], ['left' => 'Stomach', 'right' => 'Thinking'], ['left' => 'Brain', 'right' => 'Digests food']]],
            ]],
            ['title' => 'Section C — Long question', 'title_ur' => 'حصہ سوم — تفصیلی سوال', 'questions' => [
                ['type' => 'long', 'marks' => 8, 'text' => 'Describe the water cycle. Draw a labelled diagram.', 'text_ur' => 'آبی چکر بیان کریں اور نامزد شکل بنائیں۔', 'lines' => 10],
            ]],
        ]]);
        $qp = new QuestionPaper([
            'title' => ($class?->name ? $class->name.' ' : '').($subject?->name ?? 'Science').' — Monthly test', 'class_id' => $class?->id, 'subject_id' => $subject?->id, 'exam_id' => $monthly->id,
            'header' => $c->header(['exam_title' => 'Monthly Test', 'time_allowed' => '1 hour', 'show_logo' => true, 'show_student_fields' => true, 'instructions' => 'Attempt all questions in Sections A and C. Write neatly.', 'instructions_ur' => 'حصہ اول اور سوم کے تمام سوالات حل کریں۔ صاف لکھیں۔']),
            'content' => $content, 'total_marks' => $total, 'status' => 'draft', 'created_by' => $owner->id, 'updated_by' => $owner->id,
        ]);
        $qp->forceFill(['branch_id' => $main->id])->save();
    }

    /** Local demo only: notices, homework, calendar, library, inventory and certificate templates. No SMS gateway is configured. */
    private function schoolLife(Branch $main): void
    {
        $owner = User::query()->inCurrentTenant()->where('is_owner', true)->first();
        $session = AcademicSession::current();
        if (! $owner || ! $session) {
            return;
        }
        $today = LocalDate::today();
        MessageTemplate::ensureDefaults();
        CertificateTemplate::ensureDefaults();
        foreach ([
            ['title' => 'Winter vacation', 'body' => "The school will remain closed from 22 December to 31 December for winter vacation.\nClasses resume on 1 January.", 'audience' => 'everyone', 'is_pinned' => true],
            ['title' => 'Staff meeting on Monday', 'body' => 'All teachers please attend the staff meeting in the library at 1:45 pm.', 'audience' => 'staff', 'is_pinned' => false],
        ] as $n) {
            Notice::query()->create($n + ['publish_on' => $today->toDateString(), 'created_by' => $owner->id]);
        }
        $classes = SchoolClass::query()->withoutGlobalScope('branch')->where('branch_id', $main->id)->ordered()->take(2)->get();
        $subject = Subject::query()->first();
        foreach ($classes as $i => $class) {
            $h = new Homework(['session_id' => $session->id, 'class_id' => $class->id, 'subject_id' => $subject?->id, 'title' => $i ? 'Write a paragraph on “My School”' : 'Learn table of 7 and write it twice', 'description' => 'Bring the notebook tomorrow.', 'assigned_on' => $today->toDateString(), 'due_on' => $today->addDay()->toDateString(), 'attachments' => [], 'created_by' => $owner->id]);
            $h->forceFill(['branch_id' => $main->id])->save();
        }
        foreach ([
            ['title' => 'Annual sports day', 'type' => 'sports', 'starts_on' => $today->addDays(8), 'ends_on' => $today->addDays(8), 'location' => 'School ground', 'audience' => 'everyone'],
            ['title' => 'Parent-teacher meeting', 'type' => 'ptm', 'starts_on' => $today->addDays(3), 'ends_on' => $today->addDays(3), 'start_time' => '09:00', 'end_time' => '12:00', 'audience' => 'parents'],
            ['title' => 'Winter vacation', 'type' => 'holiday', 'starts_on' => $today->addDays(12), 'ends_on' => $today->addDays(21), 'audience' => 'everyone'],
        ] as $e) {
            Event::query()->create(array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $e) + ['created_by' => $owner->id]);
        }
        foreach ([['Umro Ayyar Aur Jadu Ki Duniya', 'Ishtiaq Ahmed', 'Urdu stories', 2], ['Oxford Junior Dictionary', 'Oxford', 'Reference', 3], ['Science for Kids', 'DK', 'Science', 2], ['Seerat-un-Nabi for Children', null, 'Islamic studies', 4]] as $k => [$title, $author, $cat, $copies]) {
            $b = new LibraryBook(['accession_no' => 'LIB-'.str_pad((string) ($k + 1), 4, '0', STR_PAD_LEFT), 'title' => $title, 'author' => $author, 'category' => $cat, 'rack' => 'R'.($k + 1), 'copies' => $copies]);
            $b->forceFill(['branch_id' => $main->id])->save();
            if ($k === 0 && ($sid = Student::query()->withoutGlobalScope('branch')->where('branch_id', $main->id)->value('id'))) {
                LibraryIssue::query()->create(['book_id' => $b->id, 'borrower_type' => 'student', 'borrower_id' => $sid, 'issued_on' => $today->subDays(20)->toDateString(), 'due_on' => $today->subDays(6)->toDateString(), 'issued_by' => $owner->id]);
            }
        }
        foreach ([['A4 paper', 'Stationery', 'ream', 10, 24], ['Whiteboard markers', 'Stationery', 'box', 5, 3], ['Student chairs', 'Furniture', 'pcs', 0, 180], ['Floor cleaner', 'Cleaning', 'bottle', 4, 6]] as [$name, $cat, $unit, $min, $stock]) {
            $item = new InventoryItem(['name' => $name, 'category' => $cat, 'unit' => $unit, 'min_stock' => $min, 'location' => 'Store room']);
            $item->forceFill(['branch_id' => $main->id, 'stock' => $stock])->save();
            InventoryMovement::query()->create(['item_id' => $item->id, 'type' => 'in', 'quantity' => $stock, 'date' => $today->subDays(30)->toDateString(), 'note' => 'Opening stock', 'created_by' => $owner->id]);
        }
    }

    /** Local demo only: a parent login (mobile 0300-1112201) covering every child of that family, and one student login. */
    private function portalLogins(Institution $institution): void
    {
        $guardian = Guardian::query()->whereHas('students')->withCount('students')->orderByDesc('students_count')->orderBy('id')->first();
        if ($guardian && ! $guardian->user_id && $guardian->phone) {
            $u = new User(['name' => $guardian->name, 'phone' => $guardian->phone, 'password' => 'password', 'user_type' => User::TYPE_PARENT, 'status' => 'active']);
            $u->institution_id = $institution->id;
            $u->save();
            $guardian->forceFill(['user_id' => $u->id])->save();
        }
        $student = Student::query()->withoutGlobalScope('branch')->whereNull('user_id')->orderBy('id')->first();
        if ($student) {
            $u = new User(['name' => $student->name, 'username' => strtolower(preg_replace('/[^A-Za-z0-9]/', '', $student->admission_no)), 'password' => 'password', 'user_type' => User::TYPE_STUDENT, 'status' => 'active']);
            $u->institution_id = $institution->id;
            $u->save();
            $student->forceFill(['user_id' => $u->id])->save();
        }
    }
}
