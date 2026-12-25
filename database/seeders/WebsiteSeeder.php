<?php

namespace Database\Seeders;

use App\Models\Cms\CmsFaq;
use App\Models\Cms\CmsMenuItem;
use App\Models\Cms\CmsPage;
use App\Modules\Cms\AppShowcase;
use App\Modules\Cms\SectionTypes;
use App\Support\Marketing\HomeContent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Starting content for the public website. Everything here is editable in
 * Super Admin → Website. Pages that already exist are never overwritten, so
 * running this again (it runs on every deploy) only adds what is missing.
 *
 * Honesty rules: no customer counts, testimonials, awards or statistics.
 */
class WebsiteSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach ($this->pages() as $slug => $page) {
                if (CmsPage::query()->where('slug', $slug)->exists()) {
                    continue;
                }
                $model = new CmsPage(['slug' => $slug, 'title' => $page['title'], 'meta_title' => $page['meta_title'] ?? null, 'meta_description' => $page['meta_description'], 'status' => CmsPage::PUBLISHED, 'in_sitemap' => true]);
                $model->is_system = true;
                $model->save();

                foreach ($page['sections'] as $i => $section) {
                    [$type, $content] = $section;
                    $model->sections()->create(['type' => $type, 'content' => SectionTypes::sanitize($type, $content), 'sort_order' => $i, 'is_visible' => $section[2] ?? true]);
                }
            }

            if (! CmsFaq::query()->exists()) {
                foreach ($this->faqs() as $i => [$category, $q, $a, $home]) {
                    CmsFaq::query()->create(['category' => $category, 'question' => $q, 'answer' => $a, 'on_home' => $home, 'sort_order' => $i]);
                }
            }

            if (! CmsMenuItem::query()->exists()) {
                $this->menus();
            }
        });
    }

    private function cta(string $title = 'Bring your school management into one organised system.', ?string $text = null): array
    {
        return ['cta', [
            'title' => $title,
            'text' => $text ?? 'Spend less time managing paperwork and more time focusing on education. Discover a simpler way to manage your institution with TaleemERP.',
            'show_wordmark' => true, 'show_register' => true, 'show_contact' => true, 'show_whatsapp' => true, 'show_login' => true,
        ]];
    }

    private function header(string $eyebrow, string $title, string $text, ?array $primary = null, ?array $secondary = null): array
    {
        return ['page_header', ['eyebrow' => $eyebrow, 'title' => $title, 'text' => $text, 'primary' => $primary ?? ['label' => 'Get Started', 'url' => '/register'], 'secondary' => $secondary ?? ['label' => 'Request a Quote', 'url' => '/pricing']]];
    }

    /** @return array<string, array<string, mixed>> */
    private function pages(): array
    {
        $c = HomeContent::all();
        $features = ['feature_grid', [
            'eyebrow' => 'Features', 'title' => 'Everything you need to manage your institution',
            'text' => 'Twelve connected modules cover the work of a school day — from the admission desk to the accounts office and the exam hall. Use the ones you need; they all share the same student and staff records.',
            'items' => $c['features'], 'button' => ['label' => 'Explore all features in detail', 'url' => '/features'],
        ]];
        $showcases = ['showcases', [
            'eyebrow' => 'A closer look', 'title' => 'Built around the work your staff do every day', 'text' => 'Here is how the most-used modules work in practice, and what they replace.',
            'items' => array_map(fn ($s) => ['anchor' => $s['id'], 'icon' => $s['icon'], 'eyebrow' => $s['eyebrow'], 'title' => $s['title'], 'text' => $s['text'], 'points' => $s['points'], 'visual' => $s['mock']], $c['showcases']),
        ]];
        $solutions = ['solutions', [
            'eyebrow' => 'Solutions', 'title' => 'Designed for the way educational institutions work',
            'text' => 'A primary school, a subject academy and a two-room tuition centre all work differently. TaleemERP adapts to each — without turning into a complicated enterprise system.',
            'items' => array_map(fn ($s) => ['anchor' => $s['id'], ...array_intersect_key($s, array_flip(['icon', 'title', 'lead', 'text', 'points']))], $c['solutions']),
        ]];
        $steps = fn (string $style = 'dark') => ['steps', [
            'eyebrow' => 'How it works', 'title' => 'Get your institution organised in a few simple steps',
            'text' => 'Every institution is reviewed personally, so you get a properly configured account from the first day.', 'style' => $style, 'items' => $c['steps'],
        ]];
        $plans = ['plans', [
            'eyebrow' => 'Plans', 'title' => 'A plan for every size of institution',
            'text' => 'Every institution is different, so we prepare a quote that fits your number of students, staff and branches. Choose a plan to request yours — there is no obligation.',
            'note' => 'Every plan starts with a free trial after your account is approved. Payments are accepted by JazzCash, Easypaisa or bank transfer.',
            'button_label' => 'Request a Quote',
        ]];
        $faqHome = ['faq', ['eyebrow' => 'FAQ', 'title' => 'Frequently asked questions', 'text' => 'Answers to what school owners and administrators usually ask before getting started.', 'source' => 'home', 'show_contact' => true]];
        $contact = ['contact', [
            'eyebrow' => 'Contact', 'title' => 'Talk to the TaleemERP team',
            'text' => 'Tell us about your institution and what you would like to organise. We will get back to you, usually within one working day.',
            'form_title' => 'Send us a message', 'success' => 'Thank you — your message has been received. We will contact you soon.',
        ]];
        $testimonials = ['testimonials', ['eyebrow' => 'Testimonials', 'title' => 'What institutions say', 'text' => '', 'limit' => 6]];

        return [
            'home' => [
                'title' => 'Home',
                'meta_title' => 'School Management Software & System in Pakistan | TaleemERP',
                'meta_description' => 'Online school management system for Pakistan: fee vouchers and defaulter lists, attendance with SMS to parents, result cards, staff payroll and an Android app.',
                'sections' => [
                    ['hero', [
                        'badge' => 'For schools, academies, coaching & tuition centres',
                        'title' => 'The simple school management system', 'highlight' => 'built for Pakistan.',
                        'text' => 'Admissions, attendance with SMS to parents, fee vouchers and defaulter lists, exams and result cards, staff payroll and everyday school work, in one online system. TaleemERP helps schools and academies reduce paperwork and stay organised.',
                        'bullets' => ['Simplify daily school administration', 'Manage students and finances efficiently', 'Cloud based: works in any browser and on Android, nothing to install'],
                        'primary' => ['label' => 'Get Started', 'url' => '/register'], 'secondary' => ['label' => 'Explore Features', 'url' => '#features'],
                        'show_signin' => true, 'visual' => 'app',
                        'modules' => [['icon' => 'graduation-cap', 'label' => 'Students'], ['icon' => 'calendar-check', 'label' => 'Attendance'], ['icon' => 'wallet', 'label' => 'Fees'], ['icon' => 'file-text', 'label' => 'Exams'], ['icon' => 'banknote', 'label' => 'Payroll'], ['icon' => 'house', 'label' => 'Parent portal']],
                    ]],
                    ['app_showcase', AppShowcase::content(), false], // hidden: the hero shows its slides
                    ['problems', [
                        'eyebrow' => 'Why TaleemERP exists', 'title' => 'Less paperwork. Better organisation. Smarter school management.',
                        'text' => 'Most small schools and academies in Pakistan run on dedicated people, a few registers and a lot of spreadsheets. It works — until the institution grows, a register goes missing, or someone asks how much fee is still outstanding.',
                        'text2' => 'TaleemERP was built to bring those everyday tasks together. Information is entered once and used everywhere: a student admitted today appears in attendance, fee collection and examinations without being typed again.',
                        'callout_title' => 'Built for smaller institutions', 'callout_text' => 'No expensive enterprise features you will never use. Start with the essentials and switch on more as you need them.',
                        'list_title' => 'Challenges we hear about every day', 'items' => $c['problems'],
                        'solution_title' => 'One organised platform instead', 'solution_text' => 'Students, attendance, fees, exams, staff and payroll live in one connected system — with reports that are always up to date and permissions that keep each person to their own work.',
                    ]],
                    $features, $showcases, $solutions, $steps(),
                    ['benefits', ['eyebrow' => 'Benefits', 'title' => 'What changes when everything is in one place', 'text' => 'The value is not in having more software. It is in the hours your administrator gets back, the fees that no longer slip through, and the answers you can find without opening a single register.', 'show_sample' => true, 'items' => $c['benefits']]],
                    ['dashboard_preview', ['eyebrow' => 'Reports & analytics', 'title' => 'One dashboard. Complete control.', 'text' => 'Enrolment, attendance and fee collection are calculated from your everyday records, so the figures are always current. Switch any report between a chart and a table, filter it, and export it when you need to share it.', 'items' => [['icon' => 'file-spreadsheet', 'title' => 'Export anywhere', 'text' => 'PDF for printing, Excel and CSV for your own analysis.'], ['icon' => 'search', 'title' => 'Filter what matters', 'text' => 'By date range, class, section or branch.'], ['icon' => 'printer', 'title' => 'Print-ready', 'text' => 'Registers, defaulter lists and summaries formatted for paper.']]]],
                    ['reasons', ['eyebrow' => 'Why TaleemERP', 'title' => 'A practical choice for growing institutions', 'text' => 'TaleemERP focuses on doing the everyday jobs of a school well, in a way your whole team can learn quickly.', 'items' => $c['reasons']]],
                    $plans, $testimonials, $faqHome, $contact, $this->cta(),
                ],
            ],
            'features' => [
                'title' => 'Features', 'meta_title' => 'School Software Features: Fees, Attendance, Exams | TaleemERP',
                'meta_description' => 'Fee vouchers and defaulter lists, attendance with SMS alerts, exams and result cards, staff payroll, a parent portal and reports in one school system.',
                'sections' => [
                    $this->header('Features', 'School management features, all connected', 'Students, attendance, fees, examinations, staff and payroll share one set of records, so information is entered once and used everywhere.', null, ['label' => 'See how it works', 'url' => '/how-it-works']),
                    [$features[0], [...$features[1], 'button' => ['label' => 'Request a Quote', 'url' => '/pricing']]],
                    $showcases, $this->cta('See TaleemERP working for your institution.'),
                ],
            ],
            'solutions' => [
                'title' => 'Solutions', 'meta_title' => 'Software for Schools, Academies & Coaching Centres | TaleemERP',
                'meta_description' => 'One management system for schools, academies, coaching centres and tuition centres in Pakistan, with individual fees, attendance, tests and a parent portal.',
                'sections' => [
                    $this->header('Solutions', 'One system that fits the way you teach', 'Whether you run a school with classes and sections, or an academy where every student takes different subjects, TaleemERP works the way your institution already works.'),
                    $solutions,
                    ['image_text', ['eyebrow' => 'Grows with you', 'title' => 'From one campus to several branches', 'text' => 'Start with a single campus. When you open another branch, the TaleemERP team adds it to your account and you can switch between branches, compare them, and keep staff to the branches they work in.', 'points' => ['Branch-wise students, staff, fees and reports', 'Staff can be limited to their own branch', 'Owner sees every branch from one dashboard'], 'visual' => 'dashboard', 'reverse' => false, 'button' => ['label' => 'Request a Quote', 'url' => '/pricing']]],
                    $this->cta(),
                ],
            ],
            'for-schools' => [
                'title' => 'For Schools', 'meta_title' => 'School Management Software for Private Schools | TaleemERP',
                'meta_description' => 'Admissions, class attendance from a phone, monthly fee vouchers, term exams and result cards, payroll and a parent portal, made for private schools in Pakistan.',
                'sections' => [
                    $this->header('For schools', 'School management software, from admission to result card', 'Run admissions, class-wise attendance, monthly fees and term examinations for every section — with report cards parents can understand and a portal they can check from their phone.'),
                    ['image_text', ['eyebrow' => 'Students & admissions', 'title' => 'Every student\'s record in one place', 'text' => 'Admission forms capture everything once — B-Form number, parent and guardian details, previous school and documents. Admission and roll numbers are generated automatically, and the student appears in attendance, fees and exams straight away.', 'points' => ['Class and section structure for the whole school', 'Guardian option when a parent is unavailable', 'Promotions at the end of the session, with history kept'], 'visual' => 'students', 'reverse' => false]],
                    ['image_text', ['eyebrow' => 'Examinations', 'title' => 'Term exams and report cards without the late nights', 'text' => 'Teachers enter marks for their subjects; TaleemERP calculates totals, percentages, grades and positions, and prepares report cards with attendance and remarks. Question papers can include Urdu text.', 'points' => ['Grading rules set once for the school', 'Class positions calculated automatically', 'Printable report cards with your logo'], 'visual' => 'exams', 'reverse' => true]],
                    ['feature_grid', ['eyebrow' => 'Made for schools', 'title' => 'What schools use most', 'text' => 'The tools that save the most time in a typical school year.', 'items' => [
                        ['icon' => 'wallet', 'title' => 'Individual monthly fees', 'text' => 'Class fees are only a starting point. Siblings, scholarships and special cases each keep their own fee, with history.', 'points' => ['Partial and advance payments', 'Defaulter lists by class']],
                        ['icon' => 'calendar-check', 'title' => 'Class attendance from a phone', 'text' => 'Class teachers mark attendance in under a minute, and the office sees the whole school\'s attendance immediately.', 'points' => ['Monthly registers ready to print', 'Long absences noticed early']],
                        ['icon' => 'house', 'title' => 'Parent portal', 'text' => 'Parents see their own children\'s attendance, fees, results and notices — reducing calls to the office.', 'points' => ['One login for all children', 'Works in any phone browser']],
                        ['icon' => 'layers', 'title' => 'Timetables', 'text' => 'Build weekly timetables for each section and avoid teacher clashes.', 'points' => ['Class and teacher views', 'Printable']],
                        ['icon' => 'id-card', 'title' => 'Staff & payroll', 'text' => 'Teacher records, individual salaries, advances, leave and monthly payroll with payslips.', 'points' => ['Salary history with reasons', 'Payslips to print']],
                        ['icon' => 'shield-check', 'title' => 'Roles & permissions', 'text' => 'Principal, accountant, teachers and receptionist each see only what their role allows.', 'points' => ['Custom permissions per person', 'Important changes are logged']],
                    ], 'button' => ['label' => 'See all features', 'url' => '/features']]],
                    $this->cta('Ready to organise your school?'),
                ],
            ],
            'for-academies' => [
                'title' => 'For Academies', 'meta_title' => 'Academy & Tuition Centre Management Software | TaleemERP',
                'meta_description' => 'Software for academies, coaching and tuition centres in Pakistan: subject-wise enrolment, individual fees and reminders, tests and results, batch attendance.',
                'sections' => [
                    $this->header('For academies & coaching centres', 'Academy and tuition centre software, with flexible fees', 'An academy management system should follow the way academies work: students join at different times, take different subjects and pay different fees. TaleemERP keeps each student\'s own plan, so nothing has to be squeezed into a school-style structure.'),
                    ['image_text', ['eyebrow' => 'Fees', 'title' => 'Every student on their own fee plan', 'text' => 'Two students in the same batch can pay different amounts for different subjects. Record monthly fees, partial payments and discounts, print receipts and see exactly who still owes — for any month.', 'points' => ['Individual fees with full change history', 'Monthly fee reminders you can send', 'Daily and monthly collection reports'], 'visual' => 'fees', 'reverse' => false]],
                    ['image_text', ['eyebrow' => 'Tests & attendance', 'title' => 'Frequent tests, quick results', 'text' => 'Create regular tests, enter marks quickly and follow each student\'s progress over time. Mark batch attendance from your phone at the start of each class.', 'points' => ['Result history per student', 'Question papers you can reuse', 'Attendance for each batch'], 'visual' => 'attendance', 'reverse' => true]],
                    ['feature_grid', ['eyebrow' => 'Made for academies', 'title' => 'Simple tools for small teams', 'text' => 'Use only the modules you need — nothing extra to learn.', 'items' => [
                        ['icon' => 'user-plus', 'title' => 'Quick enrolment', 'text' => 'Add a student in a minute with the subjects they take and the fee they pay.', 'points' => ['Phone numbers in any format', 'Import from a spreadsheet']],
                        ['icon' => 'receipt', 'title' => 'Receipts with balances', 'text' => 'Print or share a receipt showing what was paid and what remains.', 'points' => ['Your logo on every receipt', 'Reprints marked as duplicate']],
                        ['icon' => 'target', 'title' => 'Test series', 'text' => 'Run weekly or monthly tests and keep every result.', 'points' => ['Quick marks entry', 'Progress over time']],
                        ['icon' => 'users', 'title' => 'Teacher accounts', 'text' => 'Give teachers access to their own batches only.', 'points' => ['Attendance and marks', 'No access to fees unless allowed']],
                        ['icon' => 'chart-column', 'title' => 'Income at a glance', 'text' => 'Fee collection and expenses in simple charts and tables.', 'points' => ['Export to Excel or PDF', 'Filter by month']],
                        ['icon' => 'smartphone', 'title' => 'Runs on your phone', 'text' => 'Everything works in a mobile browser — no app to install.', 'points' => ['Mobile-first attendance', 'Fee collection on the go']],
                    ]]],
                    [
                        'faq',
                        [
                            'eyebrow' => 'FAQ',
                            'title' => 'Questions from academies',
                            'text' => '',
                            'source' => 'all',
                            'category' => 'Academies',
                            'show_contact' => true,
                        ],
                    ],
                    $this->cta('Make your academy easier to run.'),
                ],
            ],
            'fee-management-software' => [
                'title' => 'Fee Management', 'meta_title' => 'School Fee Management Software & Fee Challans | TaleemERP',
                'meta_description' => 'Fee management software for schools and academies in Pakistan: fee vouchers (challans), receipts, late fees, defaulter lists and SMS fee reminders.',
                'sections' => [
                    [
                        'page_header',
                        [
                            'eyebrow' => 'Fee management',
                            'title' => 'School fee management software, from challan to defaulter list',
                            'text' => 'Print fee vouchers for a whole class, take payments at the counter with a receipt, and see exactly who still owes. Every student keeps their own fee, and parents can get SMS reminders.',
                            'primary' => ['label' => 'Get Started', 'url' => '/register'],
                            'secondary' => ['label' => 'Request a Quote', 'url' => '/pricing'],
                        ],
                    ],
                    [
                        'image_text',
                        [
                            'eyebrow' => 'Fee vouchers (challans)',
                            'title' => 'Print a whole class\'s fee challans in one go',
                            'text' => 'Each month\'s fees are made for every student from their own fee, then printed by month, class or section in three copies: for the parent, the school and the bank. The due date is on the voucher, and an unpaid voucher can pick up a late fee automatically.',
                            'points' => ['Parent, school and bank copies', 'Your own fee heads: tuition, transport, exam and more', 'Late fee after the due date, with a grace period and a maximum', 'A voucher can be split into instalments'],
                            'visual' => 'fees',
                            'reverse' => false,
                            'button' => ['label' => '', 'url' => ''],
                        ],
                    ],
                    [
                        'image_text',
                        [
                            'eyebrow' => 'Defaulter list',
                            'title' => 'See who has paid and who still owes',
                            'text' => 'Collected and pending fees are worked out from the payments you record, so the figures are always up to date. Open the defaulter list for any class, send those parents an SMS reminder, and export the reports to Excel.',
                            'points' => ['Collection, pending and defaulter reports', 'Totals by day, month or year', 'Message the parents of defaulters by class', 'Export to Excel or CSV'],
                            'visual' => 'dashboard',
                            'reverse' => true,
                            'button' => ['label' => '', 'url' => ''],
                        ],
                    ],
                    [
                        'feature_grid',
                        [
                            'eyebrow' => 'Made for schools in Pakistan',
                            'title' => 'Everything around fees, in one place',
                            'text' => 'Fees are connected to students, parents and accounts, so nothing is entered twice.',
                            'items' => [
                                [
                                    'icon' => 'wallet',
                                    'title' => 'Every student on their own fee',
                                    'text' => 'The class fee is only a starting point. Siblings, scholarships and special cases keep their own amount, with a history of every change.',
                                    'points' => ['Percent or fixed discounts', 'Scholarships set up once, given to any student'],
                                ],
                                [
                                    'icon' => 'receipt',
                                    'title' => 'Receipts and corrections',
                                    'text' => 'Every payment gets a receipt you can print or save as PDF. A wrong receipt is reversed, never deleted, so the record stays honest.',
                                    'points' => ['Yearly fee increase with a preview', 'Fees can also be collected in the Android app'],
                                ],
                                [
                                    'icon' => 'hand-coins',
                                    'title' => 'Fee counter for the whole family',
                                    'text' => 'Search by name, admission number, father\'s name or a parent\'s phone, see every unpaid month for brothers and sisters, and give one receipt.',
                                    'points' => ['Partial payments, discounts with a reason', 'Cash, bank, JazzCash, Easypaisa and cheque recorded with transaction ID'],
                                ],
                                [
                                    'icon' => 'message-square',
                                    'title' => 'SMS fee reminders',
                                    'text' => 'Monthly reminders go to parents automatically, from the school\'s own phone SIM or an SMS company.',
                                    'points' => ['Automatic each month', 'Or a message to one parent from the counter'],
                                ],
                                [
                                    'icon' => 'landmark',
                                    'title' => 'Income, expenses and cashbook',
                                    'text' => 'Fee collection sits in the cashbook with other income, expenses and salaries, so you know the cash in hand.',
                                    'points' => ['Daily cashbook', 'Collection summary by month'],
                                ],
                                [
                                    'icon' => 'house',
                                    'title' => 'Parents see their fees',
                                    'text' => 'Parents see due and paid months in the parent portal and the Android app.',
                                    'points' => ['Fewer calls to the office', 'One login for all their children'],
                                ],
                            ],
                            'button' => ['label' => '', 'url' => ''],
                        ],
                    ],
                    [
                        'faq',
                        [
                            'eyebrow' => 'FAQ',
                            'title' => 'Fee management questions',
                            'text' => '',
                            'source' => 'all',
                            'category' => 'Fees',
                            'show_contact' => true,
                        ],
                    ],
                    $this->cta('Bring your fee collection into one place.'),
                ],
            ],
            'coaching-centre-software' => [
                'title' => 'Coaching Centres', 'meta_title' => 'Coaching Centre Management Software in Pakistan | TaleemERP',
                'meta_description' => 'Coaching centre software for Pakistan: batches, weekly and monthly tests with positions, result SMS to parents, individual fees and attendance from a phone.',
                'sections' => [
                    [
                        'page_header',
                        [
                            'eyebrow' => 'For coaching centres',
                            'title' => 'Coaching centre management software, built around tests',
                            'text' => 'Entry-test and board-exam preparation means frequent tests, students joining mid-session and fees that differ from student to student. TaleemERP keeps batches, test results, fees and attendance together, and keeps parents informed.',
                            'primary' => ['label' => 'Get Started', 'url' => '/register'],
                            'secondary' => ['label' => 'Request a Quote', 'url' => '/pricing'],
                        ],
                    ],
                    [
                        'image_text',
                        [
                            'eyebrow' => 'Test series',
                            'title' => 'Weekly and monthly tests, with results as soon as marks are in',
                            'text' => 'Create a class test or a monthly test for a batch, and teachers enter marks on the website or in the Android app. TaleemERP works out totals, percentages, grades and positions, and every result stays on the student\'s record.',
                            'points' => ['Class tests, monthly tests, term and final exams', 'Positions worked out automatically', 'Result SMS to parents when you publish', 'Question papers from your own question bank, with Urdu text'],
                            'visual' => 'exams',
                            'reverse' => false,
                            'button' => ['label' => '', 'url' => ''],
                        ],
                    ],
                    [
                        'image_text',
                        [
                            'eyebrow' => 'Fees',
                            'title' => 'Every student on their own fee, even in the same batch',
                            'text' => 'A student who takes two subjects and one who takes four can sit in the same batch. Give each student their own fee lines, for example one for each subject, with a discount where needed. Take partial payments, print receipts and see who still owes.',
                            'points' => ['Fee vouchers and receipts', 'Monthly SMS fee reminders', 'Defaulter list for each batch'],
                            'visual' => 'fees',
                            'reverse' => true,
                            'button' => ['label' => 'See fee management', 'url' => '/fee-management-software'],
                        ],
                    ],
                    [
                        'feature_grid',
                        [
                            'eyebrow' => 'Made for coaching centres',
                            'title' => 'What a coaching centre runs on',
                            'text' => 'Use only what you need. Everything shares the same student records.',
                            'items' => [
                                [
                                    'icon' => 'layers',
                                    'title' => 'Batches',
                                    'text' => 'Set up each batch as a class or section with your own name, such as \'MDCAT Morning\' or \'Matric Physics\'. Attendance, tests and timetables follow the batch.',
                                    'points' => ['Subjects and teachers for each batch', 'A timetable for each batch'],
                                ],
                                [
                                    'icon' => 'calendar-check',
                                    'title' => 'Attendance at the start of class',
                                    'text' => 'Teachers mark their batch on the phone in under a minute, and parents can get an SMS when their child is absent.',
                                    'points' => ['Saved even without signal', 'Monthly attendance register'],
                                ],
                                [
                                    'icon' => 'users',
                                    'title' => 'Teacher accounts',
                                    'text' => 'Teachers see only their own batches for attendance and marks. Fees stay hidden unless you allow them.',
                                    'points' => ['Homework and diary', 'Leave requests in the app'],
                                ],
                                [
                                    'icon' => 'user-plus',
                                    'title' => 'Admissions all year',
                                    'text' => 'Students join at any time. Add one in a minute, from the phone or the website, or import a list from Excel.',
                                    'points' => ['Records kept when a student leaves', 'Admission and roll numbers made for you'],
                                ],
                                [
                                    'icon' => 'message-square',
                                    'title' => 'SMS to parents',
                                    'text' => 'Absence, result and fee messages go out by SMS, from your own phone\'s SIM or an SMS company.',
                                    'points' => ['Automatic absence and fee SMS', 'Messages to one batch or everyone'],
                                ],
                                [
                                    'icon' => 'smartphone',
                                    'title' => 'An app for everyone',
                                    'text' => 'Teachers, parents and students use the TaleemERP Android app. Students see their results, homework and timetable.',
                                    'points' => ['Downloaded from TaleemERP', 'Updates itself'],
                                ],
                            ],
                            'button' => ['label' => 'About the app', 'url' => '/school-app'],
                        ],
                    ],
                    [
                        'faq',
                        [
                            'eyebrow' => 'FAQ',
                            'title' => 'Questions from coaching centres',
                            'text' => '',
                            'source' => 'all',
                            'category' => 'Coaching',
                            'show_contact' => true,
                        ],
                    ],
                    $this->cta('Run your coaching centre from one place.'),
                ],
            ],
            'school-app' => [
                'title' => 'School App', 'meta_title' => 'School Management App for Teachers & Parents | TaleemERP',
                'meta_description' => 'The TaleemERP Android app for schools in Pakistan: teachers mark attendance and marks, parents see fees, results and homework, with instant notifications.',
                'sections' => [
                    [
                        'page_header',
                        [
                            'eyebrow' => 'Android app',
                            'title' => 'The school management app for teachers, parents and students',
                            'text' => 'One app for the whole school, connected to your TaleemERP account. Teachers work from their phone, parents follow their children, and the office can take fees and admissions on the go.',
                            'primary' => ['label' => 'Download the app', 'url' => '/download'],
                            'secondary' => ['label' => 'Get Started', 'url' => '/register'],
                        ],
                    ],
                    [
                        'image_text',
                        [
                            'eyebrow' => 'For parents and students',
                            'title' => 'Everything about their child, on their phone',
                            'text' => 'Parents see attendance, fee vouchers and balances, results, homework, the diary, notices and the timetable. With more than one child at the school, they switch between children in one login. Students use the same app to see their work and hand in homework.',
                            'points' => ['Fee balance and the next due date', 'Results with subject marks and position', 'Homework handed in with photos or files', 'Chat with teachers, if your school turns it on'],
                            'visual' => 'parent-app',
                            'reverse' => false,
                            'button' => ['label' => '', 'url' => ''],
                        ],
                    ],
                    [
                        'image_text',
                        [
                            'eyebrow' => 'For teachers',
                            'title' => 'Attendance, marks and homework from the classroom',
                            'text' => 'Teachers see their own classes, mark attendance in under a minute, enter test marks, write the diary and set homework. If the signal drops, what they save stays on the phone and is sent as soon as there is a connection.',
                            'points' => ['Only their own classes', 'Check homework hand-ins and give feedback', 'Apply for leave', 'Notified when a parent writes'],
                            'visual' => 'attendance',
                            'reverse' => true,
                            'button' => ['label' => '', 'url' => ''],
                        ],
                    ],
                    [
                        'feature_grid',
                        [
                            'eyebrow' => 'For the school office',
                            'title' => 'The office in your pocket',
                            'text' => 'Owners, principals and office staff see what their role allows, the same as on the website.',
                            'items' => [
                                [
                                    'icon' => 'wallet',
                                    'title' => 'Collect fees',
                                    'text' => 'Find a student, take a payment and give a receipt, straight from the phone.',
                                    'points' => ['Receipts and balances', 'Expenses too'],
                                ],
                                [
                                    'icon' => 'user-plus',
                                    'title' => 'New admissions',
                                    'text' => 'Admit a student from the phone, with their class, parent details and a photo from the camera.',
                                    'points' => ['Warns if the student is already admitted', 'Fee filled in from the class, and can be changed'],
                                ],
                                [
                                    'icon' => 'calendar-check',
                                    'title' => 'Staff attendance',
                                    'text' => 'Mark teachers and staff present, absent or on leave, and approve leave requests.',
                                    'points' => ['Late and half day too', 'Leave requests in one list'],
                                ],
                                [
                                    'icon' => 'bell',
                                    'title' => 'Instant notifications',
                                    'text' => 'Homework, diary entries, results, notices and chat messages arrive as phone notifications within seconds.',
                                    'points' => ['Send notices from the app', 'Only what each person should see'],
                                ],
                                [
                                    'icon' => 'smartphone',
                                    'title' => 'Download from TaleemERP',
                                    'text' => 'The app comes straight from taleemerp.net, not the Play Store. When a new version is out, it tells you and updates itself.',
                                    'points' => ['For Android phones', 'One app for every role'],
                                ],
                                [
                                    'icon' => 'message-square',
                                    'title' => 'School SMS from your own SIM',
                                    'text' => 'A second app, TaleemERP SMS, turns a spare Android phone into the school\'s SMS sender, using its own SIM package.',
                                    'points' => ['Absence, fee and result SMS', 'No SMS company needed'],
                                ],
                            ],
                            'button' => ['label' => 'Download the app', 'url' => '/download'],
                        ],
                    ],
                    [
                        'faq',
                        [
                            'eyebrow' => 'FAQ',
                            'title' => 'Questions about the app',
                            'text' => '',
                            'source' => 'all',
                            'category' => 'App',
                            'show_contact' => true,
                        ],
                    ],
                    $this->cta('Give teachers and parents the TaleemERP app.'),
                ],
            ],
            'how-it-works' => [
                'title' => 'How It Works', 'meta_title' => 'How to Start with Our School Management Software | TaleemERP',
                'meta_description' => 'Register your school or academy, get approved and start your free trial. Add classes and staff, and import your students from an Excel or CSV list.',
                'sections' => [
                    $this->header('How it works', 'From registration to your first fee receipt', 'Every institution is reviewed personally, so you get a properly configured account from the first day.'),
                    $steps('light'),
                    ['feature_grid', ['eyebrow' => 'After approval', 'title' => 'What to expect', 'text' => 'Clear, simple rules — with your data always kept safe.', 'items' => [
                        ['icon' => 'timer', 'title' => 'Free trial after approval', 'text' => 'Your trial starts on the day your account is approved, not the day you apply, so you never lose trial days waiting.', 'points' => []],
                        ['icon' => 'bell', 'title' => 'Reminders before renewal', 'text' => 'You will see a clear countdown and receive reminders before your subscription ends.', 'points' => []],
                        ['icon' => 'credit-card', 'title' => 'Pay the way you prefer', 'text' => 'Pay by JazzCash, Easypaisa or bank transfer and upload the receipt from your dashboard. Access is extended once it is verified.', 'points' => []],
                        ['icon' => 'shield-check', 'title' => 'Your data is never deleted', 'text' => 'If a payment is late, your account becomes read-only for a few days and is then paused — but your records are never deleted because of non-payment.', 'points' => []],
                        ['icon' => 'settings', 'title' => 'Set up at your pace', 'text' => 'Add classes, subjects, staff and students in the order that suits you. Existing records can be imported from a spreadsheet.', 'points' => []],
                        ['icon' => 'message-circle', 'title' => 'Help when you need it', 'text' => 'Contact the TaleemERP team by phone, WhatsApp or email if you get stuck.', 'points' => []],
                    ]]],
                    $this->cta('Start with a free trial after approval.'),
                ],
            ],
            'pricing' => [
                'title' => 'Pricing', 'meta_title' => 'School Management Software Plans & Quote | TaleemERP',
                'meta_description' => 'Plans for small, growing and multi-branch schools and academies in Pakistan. Request a quote; every plan starts with a free trial. Pay by JazzCash or Easypaisa.',
                'sections' => [
                    $this->header('Pricing', 'Request a quote for your institution', 'We do not use one-size-fits-all prices. Tell us about your institution and we will prepare a quote based on your students, staff and branches.', ['label' => 'Register your institution', 'url' => '/register'], ['label' => 'Contact us', 'url' => '/contact']),
                    $plans,
                    [
                        'rich_text',
                        [
                            'eyebrow' => 'Cost',
                            'title' => 'What does school management software cost in Pakistan?',
                            'width' => 'narrow',
                            'body' => 'There is no single price, so we do not publish one: a 150-student academy and a 1,200-student school with two branches need different things. Your quote depends on:

- **the number of students**, which decides the plan size;
- **the number of branches**, if you have more than one campus;
- **the plan**, as the larger plans include more modules.

Send a quote request and we usually reply within one working day. Every plan starts with a free trial after your account is approved, and you pay by JazzCash, Easypaisa or bank transfer.',
                        ],
                    ],
                    ['faq', ['eyebrow' => 'Billing', 'title' => 'Questions about plans and payments', 'text' => '', 'source' => 'all', 'show_contact' => true, 'category' => 'Plans & billing']],
                    $this->cta('Not sure which plan fits?', 'Tell us about your institution and we will recommend the right plan — there is no obligation.'),
                ],
            ],
            'about' => [
                'title' => 'About Us', 'meta_title' => 'About Us: School Management Software for Pakistan | TaleemERP',
                'meta_description' => 'TaleemERP is school and academy management software for small and medium-sized institutions in Pakistan: simple screens, individual fees and salaries.',
                'sections' => [
                    $this->header('About us', 'Making school administration simpler', 'TaleemERP is school and academy management software built for small and medium-sized institutions in Pakistan.', ['label' => 'Contact us', 'url' => '/contact'], ['label' => 'Explore features', 'url' => '/features']),
                    ['rich_text', ['eyebrow' => 'Our purpose', 'title' => 'Why we built TaleemERP', 'width' => 'narrow', 'body' => "Most schools, academies and tuition centres in Pakistan are run by dedicated people with very little time. Administration is often spread across registers, notebooks and spreadsheets — and as an institution grows, keeping track of students, fees, attendance and results becomes harder every month.\n\nTaleemERP brings those everyday tasks into one organised system. Information is entered once and used everywhere, so staff spend less time on paperwork and more time on education.\n\n## What we believe\n\n- **Simple beats complicated.** Screens use plain language and are designed for staff who are not computer experts.\n- **Every student and employee is different.** Individual fees and individual salaries are part of the design, not an afterthought.\n- **Your data belongs to you.** Each institution's records are kept separate, and they are never deleted because a payment is late.\n- **It should work on a phone.** Many tasks happen in classrooms and corridors, not only in the office.\n\n## Who it is for\n\nTaleemERP is designed for schools, academies, coaching centres and tuition centres — from a single campus with a handful of staff to institutions with several branches."]],
                    ['reasons', ['eyebrow' => 'Why TaleemERP', 'title' => 'A practical choice for growing institutions', 'text' => '', 'items' => $c['reasons']]],
                    $this->cta(),
                ],
            ],
            'contact' => [
                'title' => 'Contact Us', 'meta_title' => 'Contact Us: Free Trial or Quote for Your School | TaleemERP',
                'meta_description' => 'Talk to the TaleemERP team about school or academy management software. Call, WhatsApp or send a message to start a free trial or get a quote.',
                'sections' => [
                    $this->header('Contact us', 'We would like to hear from you', 'Questions about TaleemERP, a quote for your institution, or help with your account — send us a message and we will reply soon.', ['label' => 'Request a Quote', 'url' => '/pricing'], ['label' => 'Read the FAQ', 'url' => '/faq']),
                    $contact,
                ],
            ],
            'faq' => [
                'title' => 'FAQ', 'meta_title' => 'School Management Software FAQ | TaleemERP',
                'meta_description' => 'Answers about fee vouchers and defaulter lists, attendance SMS, result cards, payroll, the Android app, Excel import, plans, payments, free trial and security.',
                'sections' => [
                    $this->header('FAQ', 'Frequently asked questions', 'Everything school owners and administrators usually ask before getting started.', ['label' => 'Contact us', 'url' => '/contact'], ['label' => 'Get Started', 'url' => '/register']),
                    ['faq', ['eyebrow' => '', 'title' => '', 'text' => '', 'source' => 'all', 'show_contact' => true]],
                    $this->cta(),
                ],
            ],
            'privacy' => [
                'title' => 'Privacy Policy', 'meta_title' => 'Privacy Policy · TaleemERP',
                'meta_description' => 'How TaleemERP collects, uses and protects personal information.',
                'sections' => [
                    ['page_header', ['eyebrow' => 'Legal', 'title' => 'Privacy Policy', 'text' => 'How TaleemERP collects, uses and protects personal information.', 'primary' => ['label' => '', 'url' => ''], 'secondary' => ['label' => '', 'url' => '']]],
                    ['rich_text', ['eyebrow' => '', 'title' => '', 'width' => 'narrow', 'body' => $this->privacy()]],
                ],
            ],
            'terms' => [
                'title' => 'Terms and Conditions', 'meta_title' => 'Terms and Conditions · TaleemERP',
                'meta_description' => 'The terms that apply to using TaleemERP.',
                'sections' => [
                    ['page_header', ['eyebrow' => 'Legal', 'title' => 'Terms and Conditions', 'text' => 'The terms that apply to using TaleemERP.', 'primary' => ['label' => '', 'url' => ''], 'secondary' => ['label' => '', 'url' => '']]],
                    ['rich_text', ['eyebrow' => '', 'title' => '', 'width' => 'narrow', 'body' => $this->terms()]],
                ],
            ],
        ];
    }

    /** @return list<array{string, string, string, bool}> */
    private function faqs(): array
    {
        $general = array_map(fn ($f) => ['General', $f['q'], $f['a'], true], HomeContent::faqs());

        return [
            ...$general,
            ['General', 'Can it print fee vouchers (fee challans) and a defaulter list?', 'Yes. Fee vouchers are printed from each month\'s fees, for a whole class or a single student, and payments — including partial payments — are recorded against them. The defaulter list shows who still owes, class by class, and parents can be sent a fee reminder by SMS.', true],
            ['General', 'Can parents get an SMS when their child is absent?', 'Yes. When attendance is saved, the parents of absent students can get an automatic SMS, and monthly fee reminders can be sent the same way. Messages go out from the school\'s own Android phone and SIM through the TaleemERP SMS app, so they cost the same as that SIM\'s normal SMS, or through an SMS company if you prefer. You can also send notices to a class or the whole school.', true],
            ['General', 'Is there an Android app for teachers and parents?', 'Yes. With the TaleemERP Android app, teachers mark attendance and parents see their children\'s attendance, fees, homework and results. It is on the Download page, and every screen also works in a phone\'s browser.', false],
            ['General', 'Can we move our student records from Excel?', 'Yes. Download the import template, fill in your students (or copy them from your existing sheet), upload the Excel or CSV file, check the preview and confirm. The students are then ready for attendance, fees and exams.', false],
            ['Fees', 'Can one receipt cover several months or several children?', 'Yes. At the fee counter you see every unpaid month of a student and their brothers and sisters, and one payment can cover them all with one receipt. Partial payments are allowed, and the balance stays on the voucher.', false],
            ['Fees', 'Can it add a late fee automatically?', 'Yes. In Settings, choose a fixed late fee or an amount for each day late, a grace period and an optional maximum. It is added to unpaid vouchers after the due date and updated every day.', false],
            ['Fees', 'Can parents pay fees online?', 'Parents pay the way your school already accepts: at the counter, at the bank, or by JazzCash or Easypaisa. You record each payment with its transaction ID and the receipt is made straight away. TaleemERP does not collect money itself.', false],
            ['Fees', 'Can we give discounts and scholarships?', 'Yes. Each student can have a percent or fixed discount on any fee head, scholarships can be set up once and given to any student, and a discount can be given at the counter with a reason.', false],
            ['Academies', 'Can students in the same batch pay different fees?', 'Yes. Every student has their own fee, so two students in one batch can pay different amounts for different subjects. Partial payments, discounts and reminders work for each of them.', false],
            ['Academies', 'Can teachers see only their own batches?', 'Yes. A teacher\'s account shows their own batches for attendance and marks, and fees stay hidden unless you allow them.', false],
            ['Academies', 'Does it work for coaching and tuition centres too?', 'Yes. Coaching and tuition centres use the same tools: batches, frequent tests and results, individual fees with receipts and reminders, attendance from a phone and SMS to parents.', false],
            ['General', 'Can we manage several branches?', 'Yes, on plans with more than one branch. Each branch has its own students, staff, fees and reports, you can switch between branches and compare them, and staff can be kept to the branch they work in. Branches are added for you by the TaleemERP team.', false],
            ['General', 'Do we need to install anything?', 'No. TaleemERP is cloud based: it works in any web browser on a computer or phone, so there is nothing to install on your computers. Teachers and parents can also use the Android app.', false],
            ['General', 'Is TaleemERP a school ERP?', 'Yes. A school ERP keeps all of an institution\'s records in one system. In TaleemERP, admissions, attendance, fees, exams, staff and payroll, accounts and messages share one set of records, so information is entered once and used everywhere.', false],
            ['Coaching', 'Can a coaching centre run weekly tests with positions?', 'Yes. Create a class test or a monthly test whenever you need one. Once marks are entered, TaleemERP works out totals, percentages, grades and positions, and you can send the results to parents by SMS.', false],
            ['Coaching', 'Can a student join in the middle of the session?', 'Yes. Admit a student whenever they join and give them their own fee. Their attendance, test results and fees are kept from then on, and a student who leaves keeps their record.', false],
            ['Coaching', 'What does TaleemERP cost for a coaching centre?', 'The price depends on the number of students and branches, so we send a quote instead of a fixed price. Every plan starts with a free trial after your account is approved.', false],
            ['App', 'Where do we download the app?', 'From taleemerp.net/download, straight from TaleemERP. Android asks once to allow the install. After that, the app tells you when a new version is out and updates itself.', false],
            ['App', 'Is there an iPhone app?', 'Not yet: the app is for Android phones. On an iPhone, parents and teachers can sign in to TaleemERP in Safari or any other browser and see the same information.', false],
            ['App', 'Does the app work without internet?', 'Attendance, marks, the diary, homework and leave requests saved without signal stay on the phone and are sent automatically when the connection is back. Seeing new information needs the internet.', false],
            ['App', 'Do parents need a separate login for each child?', 'No. One parent login shows all their children at the school, with a switch at the top to move between them.', false],
            ['Plans & billing', 'Why are prices not shown on the website?', 'Institutions differ a lot in size, number of branches and the modules they need. Instead of fixed prices, we prepare a quote that fits your institution. Request a quote from the Pricing page and we will contact you.', false],
            ['Plans & billing', 'When does the free trial start?', 'Your free trial starts on the day the TaleemERP team approves your account — not the day you apply — so no trial days are lost while your application is reviewed.', false],
            ['Plans & billing', 'How can we pay?', 'Payments are accepted by JazzCash, Easypaisa or bank transfer. After paying, upload the receipt and transaction ID from the Subscription page in your dashboard. Your access is extended once the payment is verified.', false],
            ['Plans & billing', 'What happens if our subscription ends?', 'You will see reminders and a countdown before it ends. After the end date, your account becomes read-only for a few days so you can still view your records, and is then paused until payment is received. Your data is never deleted because of non-payment.', false],
            ['Plans & billing', 'Can we change our plan later?', 'Yes. If you need more students, staff accounts or branches, contact us and your plan can be changed. Branches are added for you by the TaleemERP team.', false],
            ['Security & data', 'Is our data kept separate from other institutions?', 'Yes. Every request is checked on the server so that users can only see the records of their own institution, and staff can be limited to their own branch and permissions.', false],
            ['Security & data', 'Who can see our records?', 'Only the people you give accounts to, with the permissions you choose. Parents and students see only their own information. Important changes are recorded in an activity log.', false],
        ];
    }

    private function menus(): void
    {
        $add = function (string $location, string $label, string $url, array $extra = [], ?int $parent = null, int $order = 0): CmsMenuItem {
            return CmsMenuItem::query()->create(['location' => $location, 'label' => $label, 'url' => $url, 'parent_id' => $parent, 'sort_order' => $order, ...$extra]);
        };

        $features = $add('header', 'Features', '/features', [], null, 1);
        foreach (array_filter(HomeContent::nav()['features'], fn ($item) => $item['href'] !== '#features') as $i => $item) {
            $add('header', $item['title'], ($item['href'] === '#feature-fees' ? '/fee-management-software' : '/features'.($item['href'] === '#features' ? '' : $item['href'])), ['icon' => $item['icon'], 'description' => $item['text']], $features->id, $i);
        }
        $solutions = $add('header', 'Solutions', '/solutions', [], null, 2);
        foreach ([['For schools', '/for-schools', 'school', 'Classes, sections, fees and results'], ['For academies', '/for-academies', 'presentation', 'Subjects, batches and flexible fees'], ['Coaching centres', '/coaching-centre-software', 'target', 'Test series and performance tracking'], ['Tuition centres', '/solutions#solution-tuition', 'notebook-pen', 'Simple records for small teams']] as $i => [$l, $u, $ic, $d]) {
            $add('header', $l, $u, ['icon' => $ic, 'description' => $d], $solutions->id, $i);
        }
        foreach ([['How It Works', '/how-it-works'], ['Pricing', '/pricing'], ['About Us', '/about'], ['Contact', '/contact']] as $i => [$l, $u]) {
            $add('header', $l, $u, [], null, $i + 3);
        }

        foreach ([['All features', '/features'], ['Student management', '/features#feature-students'], ['Fee management', '/fee-management-software'], ['Attendance', '/features#feature-attendance'], ['Examinations', '/features#feature-exams'], ['Staff & payroll', '/features#feature-payroll'], ['Android app', '/school-app']] as $i => [$l, $u]) {
            $add('footer_platform', $l, $u, [], null, $i);
        }
        foreach ([['For schools', '/for-schools'], ['For academies', '/for-academies'], ['Coaching centres', '/coaching-centre-software'], ['Tuition centres', '/solutions#solution-tuition']] as $i => [$l, $u]) {
            $add('footer_solutions', $l, $u, [], null, $i);
        }
        foreach ([['About Us', '/about'], ['How It Works', '/how-it-works'], ['Pricing', '/pricing'], ['FAQ', '/faq'], ['Contact Us', '/contact']] as $i => [$l, $u]) {
            $add('footer_company', $l, $u, [], null, $i);
        }
        foreach ([['Privacy Policy', '/privacy'], ['Terms and Conditions', '/terms']] as $i => [$l, $u]) {
            $add('footer_legal', $l, $u, [], null, $i);
        }
    }

    private function privacy(): string
    {
        return <<<'MD'
_Last updated: December 2026_

This Privacy Policy explains how TaleemERP ("we", "us") handles personal information when you visit our website or use the TaleemERP school management platform.

## Information we collect

- **Website enquiries.** When you submit a registration application, a quote request or a contact message, we collect the details you provide, such as your name, institution, city, phone number and email address.
- **Institution accounts.** When an institution uses TaleemERP, its authorised users enter information about students, guardians, staff, attendance, fees, examinations and payroll. The institution controls this information; we store and process it on the institution's behalf to provide the service.
- **Technical information.** We record limited technical data such as sign-in times, IP address and browser type to keep accounts secure, and an activity log of important changes.

## How we use information

- To review applications, prepare quotes and respond to messages.
- To provide, secure and support the TaleemERP platform.
- To send service messages such as account approval, password links, payment confirmations and subscription reminders.

We do not sell personal information, and we do not use institution data for advertising.

## Sharing

Information is shared only with service providers that help us run TaleemERP (for example web hosting, email and SMS delivery), and only as needed to provide the service, or when required by law.

## Data separation and security

Each institution's records are kept separate. Every request is checked on the server so that users can only access their own institution's data, according to their permissions. Passwords are stored in encrypted (hashed) form.

## Retention

Institution data is retained while the institution has an account with us. Records are not deleted because of late payment. An institution may request export or deletion of its data by contacting us.

## Cookies

We use essential cookies to keep you signed in, protect forms and remember your light/dark display preference. We do not use advertising cookies.

## Your choices

You may ask us to correct or delete personal information you submitted through the website. Students, parents and staff should contact their institution first, as the institution controls their records.

## Contact

For privacy questions, please use the [contact page](/contact).

## Changes

We may update this policy from time to time. The date at the top shows when it was last changed.
MD;
    }

    private function terms(): string
    {
        return <<<'MD'
_Last updated: December 2026_

These Terms and Conditions apply to the TaleemERP website and platform. By registering an institution or using TaleemERP, you agree to them.

## Accounts and approval

Institutions apply to register through the website. Accounts are created only after review and approval by the TaleemERP team. We may decline an application. The institution owner is responsible for the accounts created for their staff, students and parents, and for keeping passwords secure.

## Free trial

Each approved institution receives a free trial. The trial starts on the date of approval.

## Subscriptions and payments

Prices are agreed with each institution through a quote. Payments are made by the methods shown in the dashboard (such as JazzCash, Easypaisa or bank transfer) and are verified manually before the subscription is extended.

If a subscription is not renewed by its end date, the account becomes read-only for a short grace period and is then paused until payment is received. **Your data is not deleted because of non-payment.**

## Acceptable use

You agree not to misuse the platform, attempt to access another institution's data, interfere with its security, or use it for unlawful purposes. We may suspend accounts that break these terms.

## Your data

The institution owns the information it enters into TaleemERP and is responsible for having the right to collect and store it. We process it only to provide the service, as described in our [Privacy Policy](/privacy).

## Availability and changes

We work to keep TaleemERP available and secure, but the service is provided "as is" and may occasionally be unavailable for maintenance. Features may change as the platform develops.

## Limitation of liability

To the extent permitted by law, TaleemERP is not liable for indirect or consequential losses arising from use of the platform.

## Governing law

These terms are governed by the laws of Pakistan.

## Contact

Questions about these terms can be sent through our [contact page](/contact).
MD;
    }
}
