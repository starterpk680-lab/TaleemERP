<?php

use App\Modules\Cms\CmsCache;
use App\Modules\Cms\SectionTypes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Search update 3 (keyword sheet items 4 and 7, 22 Dec 2026):
 * - new page /coaching-centre-software (tests, batches, fees, attendance), linked from the menus
 *   instead of /solutions#solution-coaching;
 * - new page /school-app (the Android app for parents, students, teachers and the office), linked
 *   from the footer as "Android app";
 * - their FAQs (categories Coaching and App).
 * Nothing is added to a new installation (the starter content has it all), a page the owner already
 * made at either address is left alone, and the website cache is cleared.
 */
return new class extends Migration
{
    private const PAGES = [
        [
            'slug' => 'coaching-centre-software',
            'title' => 'Coaching Centres',
            'meta_title' => 'Coaching Centre Management Software in Pakistan | TaleemERP',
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
                [
                    'cta',
                    [
                        'title' => 'Run your coaching centre from one place.',
                        'text' => 'Spend less time managing paperwork and more time focusing on education. Discover a simpler way to manage your institution with TaleemERP.',
                        'show_wordmark' => true,
                        'show_register' => true,
                        'show_contact' => true,
                        'show_whatsapp' => true,
                        'show_login' => true,
                    ],
                ],
            ],
        ],
        [
            'slug' => 'school-app',
            'title' => 'School App',
            'meta_title' => 'School Management App for Teachers & Parents | TaleemERP',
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
                [
                    'cta',
                    [
                        'title' => 'Give teachers and parents the TaleemERP app.',
                        'text' => 'Spend less time managing paperwork and more time focusing on education. Discover a simpler way to manage your institution with TaleemERP.',
                        'show_wordmark' => true,
                        'show_register' => true,
                        'show_contact' => true,
                        'show_whatsapp' => true,
                        'show_login' => true,
                    ],
                ],
            ],
        ],
    ];

    /** [category, question, answer] */
    private const FAQS = [
        ['Coaching', 'Can a coaching centre run weekly tests with positions?', 'Yes. Create a class test or a monthly test whenever you need one. Once marks are entered, TaleemERP works out totals, percentages, grades and positions, and you can send the results to parents by SMS.'],
        ['Coaching', 'Can a student join in the middle of the session?', 'Yes. Admit a student whenever they join and give them their own fee. Their attendance, test results and fees are kept from then on, and a student who leaves keeps their record.'],
        ['Coaching', 'What does TaleemERP cost for a coaching centre?', 'The price depends on the number of students and branches, so we send a quote instead of a fixed price. Every plan starts with a free trial after your account is approved.'],
        ['App', 'Where do we download the app?', 'From taleemerp.net/download, straight from TaleemERP. Android asks once to allow the install. After that, the app tells you when a new version is out and updates itself.'],
        ['App', 'Is there an iPhone app?', 'Not yet: the app is for Android phones. On an iPhone, parents and teachers can sign in to TaleemERP in Safari or any other browser and see the same information.'],
        ['App', 'Does the app work without internet?', 'Attendance, marks, the diary, homework and leave requests saved without signal stay on the phone and are sent automatically when the connection is back. Seeing new information needs the internet.'],
        ['App', 'Do parents need a separate login for each child?', 'No. One parent login shows all their children at the school, with a switch at the top to move between them.'],
    ];

    private const MENU_COACHING = ['/solutions#solution-coaching', '/coaching-centre-software'];

    private const MENU_APP = ['footer_platform', 'Android app', '/school-app'];

    public function up(): void
    {
        if (! DB::table('cms_pages')->exists()) {
            return; // new installation: the website's starter content already has all of this
        }
        foreach (self::PAGES as $page) {
            if (DB::table('cms_pages')->where('slug', $page['slug'])->exists()) {
                continue;
            }
            $id = DB::table('cms_pages')->insertGetId([
                'slug' => $page['slug'], 'title' => $page['title'], 'meta_title' => $page['meta_title'],
                'meta_description' => $page['meta_description'], 'status' => 'published', 'is_system' => true, 'in_sitemap' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($page['sections'] as $i => [$type, $content]) {
                DB::table('cms_sections')->insert([
                    'page_id' => $id, 'type' => $type, 'content' => json_encode(SectionTypes::sanitize($type, $content), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'sort_order' => $i, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        foreach (self::FAQS as [$category, $question, $answer]) {
            if (DB::table('cms_faqs')->where('question', $question)->exists()) {
                continue;
            }
            DB::table('cms_faqs')->insert([
                'question' => $question, 'answer' => $answer, 'category' => $category, 'on_home' => false, 'is_visible' => true,
                'sort_order' => (int) DB::table('cms_faqs')->where('category', $category)->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('cms_menu_items')->where('url', self::MENU_COACHING[0])->update(['url' => self::MENU_COACHING[1], 'updated_at' => now()]);
        [$location, $label, $url] = self::MENU_APP;
        if (DB::table('cms_menu_items')->where('location', $location)->exists() && ! DB::table('cms_menu_items')->where('url', $url)->exists()) {
            DB::table('cms_menu_items')->insert([
                'location' => $location, 'parent_id' => null, 'label' => $label, 'url' => $url, 'new_tab' => false, 'is_visible' => true,
                'sort_order' => (int) DB::table('cms_menu_items')->where('location', $location)->whereNull('parent_id')->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        CmsCache::flush();
    }

    public function down(): void
    {
        [$location, $label, $url] = self::MENU_APP;
        DB::table('cms_menu_items')->where('location', $location)->where('label', $label)->where('url', $url)->delete();
        DB::table('cms_menu_items')->where('url', self::MENU_COACHING[1])->update(['url' => self::MENU_COACHING[0], 'updated_at' => now()]);
        DB::table('cms_faqs')->whereIn('question', array_column(self::FAQS, 1))->delete();
        foreach (self::PAGES as $page) {
            // a page the owner made at the same address has its own title, so it is kept
            DB::table('cms_pages')->where('slug', $page['slug'])->where('meta_title', $page['meta_title'])->delete();
        }
        CmsCache::flush();
    }
};
