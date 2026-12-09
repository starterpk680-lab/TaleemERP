<?php

namespace App\Support\Marketing;

/**
 * Copy for the public homepage.
 *
 * Kept separate from the Blade layout so the Phase 3 CMS can replace this
 * class with database content without touching the design. Do not add
 * customer counts, testimonials, awards or other claims that are not true.
 */
class HomeContent
{
    /** @return array<string, mixed> */
    public static function all(): array
    {
        return [
            'nav' => self::nav(),
            'problems' => self::problems(),
            'features' => self::features(),
            'showcases' => self::showcases(),
            'solutions' => self::solutions(),
            'steps' => self::steps(),
            'benefits' => self::benefits(),
            'reasons' => self::reasons(),
            'faqs' => self::faqs(),
        ];
    }

    /** @return array<string, mixed> */
    public static function nav(): array
    {
        return [
            'features' => [
                ['icon' => 'graduation-cap', 'title' => 'Student management', 'text' => 'Profiles, guardians and academic history', 'href' => '#feature-students'],
                ['icon' => 'wallet', 'title' => 'Fee management', 'text' => 'Individual fees, receipts and balances', 'href' => '#feature-fees'],
                ['icon' => 'calendar-check', 'title' => 'Attendance', 'text' => 'Daily student and staff attendance', 'href' => '#feature-attendance'],
                ['icon' => 'file-text', 'title' => 'Examinations', 'text' => 'Papers, marks, results and report cards', 'href' => '#feature-exams'],
                ['icon' => 'banknote', 'title' => 'Staff & payroll', 'text' => 'Employee records and monthly salaries', 'href' => '#feature-payroll'],
                ['icon' => 'layers', 'title' => 'All features', 'text' => 'See every module in one place', 'href' => '#features'],
            ],
            'solutions' => [
                ['icon' => 'school', 'title' => 'Schools', 'text' => 'Classes, sections, fees and results', 'href' => '#solution-schools'],
                ['icon' => 'presentation', 'title' => 'Academies', 'text' => 'Batches, subjects and flexible fees', 'href' => '#solution-academies'],
                ['icon' => 'target', 'title' => 'Coaching centres', 'text' => 'Test series and performance tracking', 'href' => '#solution-coaching'],
                ['icon' => 'notebook-pen', 'title' => 'Tuition centres', 'text' => 'Simple records for small teams', 'href' => '#solution-tuition'],
            ],
        ];
    }

    /** @return list<array{icon: string, title: string, text: string}> */
    public static function problems(): array
    {
        return [
            ['icon' => 'files', 'title' => 'Records in too many places', 'text' => 'Admission registers, notebooks and spreadsheets each hold part of a student\'s story, so finding one complete record takes time.'],
            ['icon' => 'hand-coins', 'title' => 'Monthly fees are hard to follow', 'text' => 'When students pay different amounts, in parts, or late, it becomes difficult to know exactly who has paid and who still owes.'],
            ['icon' => 'calculator', 'title' => 'Attendance is counted by hand', 'text' => 'Totalling registers at the end of the month is slow, and long absences are often noticed too late.'],
            ['icon' => 'clipboard-list', 'title' => 'Exams take days of manual work', 'text' => 'Typing papers, collecting marks, calculating percentages and positions, then writing report cards — all separately.'],
            ['icon' => 'users', 'title' => 'Staff details are scattered', 'text' => 'Joining dates, salaries, advances and documents for each teacher are kept in different files, if they are kept at all.'],
            ['icon' => 'trending-up', 'title' => 'Financial reports arrive late', 'text' => 'Without collected figures in one place, monthly income, expenses and outstanding fees are only known after hours of reconciliation.'],
        ];
    }

    /** @return list<array{icon: string, title: string, text: string, points: list<string>}> */
    public static function features(): array
    {
        return [
            ['icon' => 'graduation-cap', 'title' => 'Student management', 'text' => 'A complete profile for every student: personal details, parent and guardian information, class and section, admission record, documents and academic history.', 'points' => ['Search by name, roll number or phone', 'Promotions with history kept']],
            ['icon' => 'user-plus', 'title' => 'Admissions', 'text' => 'Organised admission forms that capture everything once — from B-Form number to emergency contact — with automatic admission and roll numbers.', 'points' => ['Guardian option when a parent is unavailable', 'Fee plan set during admission']],
            ['icon' => 'calendar-check', 'title' => 'Attendance', 'text' => 'Mark a whole class from a phone in under a minute, see how many days each student has been absent, and review daily and monthly reports.', 'points' => ['Present, absent, late and leave', 'Student and staff attendance']],
            ['icon' => 'wallet', 'title' => 'Fee management', 'text' => 'Each student has their own fee structure. Generate monthly fees, record partial payments, apply discounts and print receipts with balances.', 'points' => ['No duplicate monthly invoices', 'Full payment history per student']],
            ['icon' => 'file-text', 'title' => 'Examinations', 'text' => 'Plan exams, build formatted question papers, enter marks, and let the system calculate totals, percentages, grades and positions.', 'points' => ['Optional Urdu questions', 'Printable report cards']],
            ['icon' => 'id-card', 'title' => 'Staff & teachers', 'text' => 'Keep employee records with designation, joining date, qualifications, documents and an individual salary for each person.', 'points' => ['Salary history with reasons', 'Leave applications and balances']],
            ['icon' => 'banknote', 'title' => 'Payroll', 'text' => 'Prepare monthly payroll with allowances, deductions and advance recovery, record payments, and print salary slips.', 'points' => ['Draft, finalise, then pay', 'Payment records kept permanently']],
            ['icon' => 'layers', 'title' => 'Classes & academics', 'text' => 'Set up academic sessions, classes, sections and subjects, assign class and subject teachers, and build weekly timetables.', 'points' => ['Teacher clash detection', 'Multiple sessions and branches']],
            ['icon' => 'house', 'title' => 'Parent portal', 'text' => 'Parents can see their own children\'s attendance, fee status, receipts, results and school notices — and nothing else.', 'points' => ['One login for all linked children', 'Works on any phone browser']],
            ['icon' => 'user-round', 'title' => 'Student portal', 'text' => 'Students can check their timetable, attendance, homework, results and announcements, and download their report cards.', 'points' => ['Read-only, safe access', 'Username login for students']],
            ['icon' => 'chart-column', 'title' => 'Reports & analytics', 'text' => 'Enrolment, attendance, fee collection, outstanding balances and exam performance as clear charts or tables you can export.', 'points' => ['PDF, Excel and CSV export', 'Filter by date, class or branch']],
            ['icon' => 'megaphone', 'title' => 'Communication', 'text' => 'Publish notices and announcements, prepare personalised fee reminders, and send SMS when a messaging provider is connected.', 'points' => ['Message templates', 'Class or whole-school notices']],
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function showcases(): array
    {
        return [
            [
                'id' => 'feature-students', 'mock' => 'students', 'eyebrow' => 'Student management', 'icon' => 'graduation-cap',
                'title' => 'Student management made simple',
                'text' => 'Keep every student\'s information organised in one place. From admission and personal details to parent information, class assignments and academic history, TaleemERP helps you maintain accurate records that the right staff can find in seconds.',
                'points' => [
                    'One profile with personal, guardian, academic and fee details',
                    'Documents such as B-Form copies and previous results stored with the profile',
                    'Promotions, transfers and withdrawals recorded without losing history',
                    'Import existing records from a spreadsheet instead of retyping them',
                ],
            ],
            [
                'id' => 'feature-fees', 'mock' => 'fees', 'eyebrow' => 'Fee management', 'icon' => 'wallet',
                'title' => 'Fees without the confusion',
                'text' => 'Every student can have an individual fee structure. Two students in the same class can pay Rs 2,000 and Rs 3,000 — and the system keeps track of both. Manage monthly fees, discounts, additional charges, payment history and outstanding balances without complicated spreadsheets.',
                'points' => [
                    'Class fees act only as defaults; each student\'s own fee takes priority',
                    'Partial payments and payments covering several months',
                    'Every fee change saved with the old amount, new amount, date and reason',
                    'Receipts with your logo, the amount paid and the remaining balance',
                ],
            ],
            [
                'id' => 'feature-exams', 'mock' => 'exams', 'eyebrow' => 'Examinations', 'icon' => 'file-text',
                'title' => 'Examinations and results in one place',
                'text' => 'Prepare examinations, create formatted question papers, enter marks, calculate results and generate professional report cards through one organised workflow — instead of moving between a word processor, a calculator and handwritten cards.',
                'points' => [
                    'Question paper builder with MCQs, short and long questions',
                    'Optional Urdu text for any question, printed in proper Nastaliq',
                    'Automatic totals, percentages, grades and class positions',
                    'Report cards with attendance summary and teacher remarks',
                ],
            ],
            [
                'id' => 'feature-attendance', 'mock' => 'attendance', 'eyebrow' => 'Attendance', 'icon' => 'calendar-check',
                'title' => 'Attendance at a glance',
                'text' => 'Record daily attendance from a phone and immediately see which students and staff members are present, absent, late or on leave. Each student shows how many days they have been absent recently, so patterns are noticed early.',
                'points' => [
                    'Designed for one-handed use on a mobile phone',
                    'Once submitted, only an administrator can change a day\'s attendance',
                    'Monthly registers ready to print',
                    'Staff attendance feeds directly into payroll',
                ],
            ],
            [
                'id' => 'feature-payroll', 'mock' => 'payroll', 'eyebrow' => 'Staff & payroll', 'icon' => 'banknote',
                'title' => 'Staff and payroll management',
                'text' => 'Maintain individual employee records and salary structures. Teachers on different salaries, an accountant on another — each is recorded exactly. Manage monthly payroll, salary changes, advances and payment history with greater accuracy.',
                'points' => [
                    'Individual salary for every employee, with change history',
                    'Allowances, deductions and advance recovery in each payslip',
                    'Payroll moves from draft to finalised to paid',
                    'Leave types, applications and approvals in the same place',
                ],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function solutions(): array
    {
        return [
            [
                'id' => 'solution-schools', 'icon' => 'school', 'title' => 'Schools',
                'lead' => 'From playgroup to matric, with classes, sections and an academic year.',
                'text' => 'Run admissions, class-wise attendance, monthly fees and term examinations for every section, with report cards parents can actually understand.',
                'points' => ['Class and section structure', 'Term exams with report cards', 'Parent portal for every family', 'Promotions at the end of the session'],
            ],
            [
                'id' => 'solution-academies', 'icon' => 'presentation', 'title' => 'Academies',
                'lead' => 'Subject-based teaching with students joining at different times.',
                'text' => 'Students enrol in different subjects and pay different fees. Keep each student\'s own fee plan, track batches by subject and teacher, and see income at a glance.',
                'points' => ['Individual fees per student', 'Subject and teacher assignments', 'Monthly fee reminders', 'Simple income and expense view'],
            ],
            [
                'id' => 'solution-coaching', 'icon' => 'target', 'title' => 'Coaching centres',
                'lead' => 'Entry-test and board-exam preparation with frequent testing.',
                'text' => 'Create regular tests, enter marks quickly and follow each student\'s progress over time. Share results with students and parents without extra paperwork.',
                'points' => ['Frequent tests and quick marks entry', 'Result history per student', 'Question papers you can reuse', 'Attendance for each batch'],
            ],
            [
                'id' => 'solution-tuition', 'icon' => 'notebook-pen', 'title' => 'Tuition centres',
                'lead' => 'A small team that needs records, not complexity.',
                'text' => 'Keep a clean list of students, collect fees, print receipts and mark attendance from your phone. Use only the modules you need — nothing extra to learn.',
                'points' => ['Quick setup', 'Fee collection and receipts', 'Mobile-friendly attendance', 'Grows with you to more branches'],
            ],
        ];
    }

    /** @return list<array{icon: string, title: string, text: string}> */
    public static function steps(): array
    {
        return [
            ['icon' => 'clipboard-list', 'title' => 'Register your institution', 'text' => 'Submit your school or academy\'s basic details and a mobile number we can reach you on.'],
            ['icon' => 'badge-check', 'title' => 'Get your account approved', 'text' => 'The TaleemERP team reviews your application and contacts you. Your free trial starts on approval.'],
            ['icon' => 'settings', 'title' => 'Set up your institution', 'text' => 'Add classes, sections, subjects, academic session and staff accounts with the right permissions.'],
            ['icon' => 'rocket', 'title' => 'Start managing', 'text' => 'Admit students, collect fees, mark attendance and run exams from your central dashboard.'],
        ];
    }

    /** @return list<array{icon: string, title: string, text: string}> */
    public static function benefits(): array
    {
        return [
            ['icon' => 'clock', 'title' => 'Save administrative time', 'text' => 'Work that used to take an afternoon — totalling fees, attendance or marks — is calculated for you.'],
            ['icon' => 'files', 'title' => 'Less paperwork', 'text' => 'Registers and ledgers become searchable digital records that do not get lost or damaged.'],
            ['icon' => 'folder-open', 'title' => 'Organised student records', 'text' => 'One complete, up-to-date profile per student instead of details spread across files.'],
            ['icon' => 'receipt', 'title' => 'Clearer fee tracking', 'text' => 'Know who has paid, who has paid part, and who still owes — for any month.'],
            ['icon' => 'user-check', 'title' => 'Easier attendance', 'text' => 'Daily marking from a phone with monthly totals ready automatically.'],
            ['icon' => 'pencil-ruler', 'title' => 'Simpler exam preparation', 'text' => 'Papers, marks, results and report cards in one connected workflow.'],
            ['icon' => 'id-card', 'title' => 'Staff and payroll in order', 'text' => 'Every employee\'s record, salary changes and payments kept permanently.'],
            ['icon' => 'monitor-smartphone', 'title' => 'Access from any device', 'text' => 'Use it on a desktop in the office or a phone in the classroom.'],
            ['icon' => 'chart-pie', 'title' => 'Better decisions', 'text' => 'Reports on enrolment, collections and attendance show what needs attention.'],
            ['icon' => 'shield-check', 'title' => 'Controlled access', 'text' => 'Each staff member sees only what their role allows, and important changes are logged.'],
        ];
    }

    /** @return list<array{icon: string, title: string, text: string}> */
    public static function reasons(): array
    {
        return [
            ['icon' => 'sparkles', 'title' => 'Easy to use', 'text' => 'Clear screens and plain language, designed for staff who are not computer experts.'],
            ['icon' => 'layout-dashboard', 'title' => 'Organised management', 'text' => 'Students, staff, fees and exams connected, so information is entered once.'],
            ['icon' => 'percent', 'title' => 'Flexible individual fees', 'text' => 'Different fees, discounts and scholarships for each student, with full history.'],
            ['icon' => 'banknote', 'title' => 'Individual salaries', 'text' => 'Every employee\'s salary recorded exactly, including changes over time.'],
            ['icon' => 'book-open', 'title' => 'Complete academic tools', 'text' => 'Sessions, classes, timetables, exams, question papers and report cards.'],
            ['icon' => 'chart-column', 'title' => 'Useful reports', 'text' => 'Switch between charts and tables, then export to PDF, Excel or CSV.'],
            ['icon' => 'smartphone', 'title' => 'Works on every screen', 'text' => 'Responsive on phones, tablets and desktops — no app to install.'],
            ['icon' => 'lock', 'title' => 'Your institution\'s own space', 'text' => 'Each institution\'s data is kept separate from every other institution.'],
        ];
    }

    /** @return list<array{q: string, a: string}> */
    public static function faqs(): array
    {
        return [
            ['q' => 'What is TaleemERP?', 'a' => 'TaleemERP is an online school management system. It brings admissions, student records, attendance, fees, examinations, staff, payroll and parent communication into one platform that you use through a web browser on a computer, tablet or phone.'],
            ['q' => 'Who can use TaleemERP?', 'a' => 'It is built for schools, academies, coaching centres and tuition centres. Inside an institution, the owner or administrator can create accounts for principals, accountants, teachers and other staff, each with their own permissions. Students and parents can be given portal access to their own information.'],
            ['q' => 'Is TaleemERP suitable for small schools?', 'a' => 'Yes. It is designed first for small and medium-sized institutions in Pakistan. You can start with the essentials — students, attendance and fees — and use other modules when you need them. There is no complicated enterprise setup.'],
            ['q' => 'Can I manage both students and teachers?', 'a' => 'Yes. Student management covers admissions, profiles, classes and academic history. Staff management covers employee records, designations, documents, attendance, leave, salaries and payroll.'],
            ['q' => 'Can different students have different monthly fees?', 'a' => 'Yes. Each student has an individual fee structure. Class fees are only used as a starting point; you can change any student\'s fee at any time, and the system keeps a history of the previous amount, the new amount, the date and the reason.'],
            ['q' => 'Can I manage individual employee salaries?', 'a' => 'Yes. Every employee has their own salary, and salary changes are recorded with dates and reasons. Monthly payroll includes allowances, deductions and advance recovery, and payslips can be printed.'],
            ['q' => 'Can I track monthly fee payments?', 'a' => 'Yes. Monthly fees are generated for each student, and payments — including partial payments — are recorded against them. You can see paid, partly paid and unpaid fees for any month, print receipts and view a list of defaulters.'],
            ['q' => 'Can I generate examination results and report cards?', 'a' => 'Yes. After marks are entered, TaleemERP calculates totals, percentages, grades and positions, and produces report cards that include attendance and remarks. Teachers can also create formatted question papers, with optional Urdu text.'],
            ['q' => 'Can parents access their children\'s information?', 'a' => 'Yes, through the parent portal. A parent sees only the children linked to their account — attendance, fee status and receipts, results, homework and notices. They cannot see any other student\'s information.'],
            ['q' => 'Can I use TaleemERP on my mobile phone?', 'a' => 'Yes. Every screen is designed to work on mobile phones as well as computers. Tasks such as marking attendance and collecting fees have been designed specifically for use on a phone. There is no app to install; it runs in the phone\'s browser.'],
            ['q' => 'How can I register my institution?', 'a' => 'You submit a short registration application with your institution\'s name, type, city and a mobile number. The TaleemERP team reviews the application and may call you to understand your needs. Your account is created and your free trial begins after approval.'],
            ['q' => 'How can I get started?', 'a' => 'Use the Get Started button on this page. If your institution already uses TaleemERP, you can sign in with your email, or go to your institution\'s own sign-in page to sign in with a username or mobile number.'],
        ];
    }
}
