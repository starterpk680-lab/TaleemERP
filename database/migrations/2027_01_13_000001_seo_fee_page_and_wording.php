<?php

use App\Modules\Cms\CmsCache;
use App\Modules\Cms\SectionTypes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Search update 2 (keyword sheet, 22 Dec 2026):
 * - new page /fee-management-software (fee vouchers/challans, counter, defaulters, reminders), linked
 *   from the menus instead of /features#feature-fees;
 * - home title names "Software & System", and a hero line says it is cloud based (nothing to install);
 * - For academies says "academy management system" and gets academy FAQs;
 * - Pricing explains what decides the cost (no prices, as decided);
 * - FAQs: fees, academies, branches, nothing to install, school ERP.
 * Like the first search update, only text still exactly as first written is changed, and nothing is
 * added to a new installation (the starter content has all of it). Website cache is cleared.
 */
return new class extends Migration
{
    private const HOME_TITLE = ['School Management System in Pakistan | TaleemERP', 'School Management Software & System in Pakistan | TaleemERP'];

    private const HERO_BULLETS = [
        ['Simplify daily school administration', 'Manage students and finances efficiently', 'Access your school\'s information from anywhere'],
        ['Simplify daily school administration', 'Manage students and finances efficiently', 'Cloud based: works in any browser and on Android, nothing to install'],
    ];

    private const ACAD_TEXT = ['Students join at different times, take different subjects and pay different fees. TaleemERP keeps each student\'s own plan, so nothing has to be squeezed into a school-style structure.', 'An academy management system should follow the way academies work: students join at different times, take different subjects and pay different fees. TaleemERP keeps each student\'s own plan, so nothing has to be squeezed into a school-style structure.'];

    private const FEE_PAGE = [
        'slug' => 'fee-management-software',
        'title' => 'Fee Management',
        'meta_title' => 'School Fee Management Software & Fee Challans | TaleemERP',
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
            [
                'cta',
                [
                    'title' => 'Bring your fee collection into one place.',
                    'text' => 'Spend less time managing paperwork and more time focusing on education. Discover a simpler way to manage your institution with TaleemERP.',
                    'show_wordmark' => true,
                    'show_register' => true,
                    'show_contact' => true,
                    'show_whatsapp' => true,
                    'show_login' => true,
                ],
            ],
        ],
    ];

    private const ACAD_FAQ_SECTION = [
        'faq',
        [
            'eyebrow' => 'FAQ',
            'title' => 'Questions from academies',
            'text' => '',
            'source' => 'all',
            'category' => 'Academies',
            'show_contact' => true,
        ],
    ];

    private const PRICING_SECTION = [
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
    ];

    /** [category, question, answer] */
    private const FAQS = [
        ['Fees', 'Can one receipt cover several months or several children?', 'Yes. At the fee counter you see every unpaid month of a student and their brothers and sisters, and one payment can cover them all with one receipt. Partial payments are allowed, and the balance stays on the voucher.'],
        ['Fees', 'Can it add a late fee automatically?', 'Yes. In Settings, choose a fixed late fee or an amount for each day late, a grace period and an optional maximum. It is added to unpaid vouchers after the due date and updated every day.'],
        ['Fees', 'Can parents pay fees online?', 'Parents pay the way your school already accepts: at the counter, at the bank, or by JazzCash or Easypaisa. You record each payment with its transaction ID and the receipt is made straight away. TaleemERP does not collect money itself.'],
        ['Fees', 'Can we give discounts and scholarships?', 'Yes. Each student can have a percent or fixed discount on any fee head, scholarships can be set up once and given to any student, and a discount can be given at the counter with a reason.'],
        ['Academies', 'Can students in the same batch pay different fees?', 'Yes. Every student has their own fee, so two students in one batch can pay different amounts for different subjects. Partial payments, discounts and reminders work for each of them.'],
        ['Academies', 'Can teachers see only their own batches?', 'Yes. A teacher\'s account shows their own batches for attendance and marks, and fees stay hidden unless you allow them.'],
        ['Academies', 'Does it work for coaching and tuition centres too?', 'Yes. Coaching and tuition centres use the same tools: batches, frequent tests and results, individual fees with receipts and reminders, attendance from a phone and SMS to parents.'],
        ['General', 'Can we manage several branches?', 'Yes, on plans with more than one branch. Each branch has its own students, staff, fees and reports, you can switch between branches and compare them, and staff can be kept to the branch they work in. Branches are added for you by the TaleemERP team.'],
        ['General', 'Do we need to install anything?', 'No. TaleemERP is cloud based: it works in any web browser on a computer or phone, so there is nothing to install on your computers. Teachers and parents can also use the Android app.'],
        ['General', 'Is TaleemERP a school ERP?', 'Yes. A school ERP keeps all of an institution\'s records in one system. In TaleemERP, admissions, attendance, fees, exams, staff and payroll, accounts and messages share one set of records, so information is entered once and used everywhere.'],
    ];

    private const MENU_FEE = ['/features#feature-fees', '/fee-management-software'];

    public function up(): void
    {
        if (! DB::table('cms_pages')->exists()) {
            return; // new installation: the website's starter content already has all of this
        }
        DB::table('cms_pages')->where('slug', 'home')->where('meta_title', self::HOME_TITLE[0])->update(['meta_title' => self::HOME_TITLE[1], 'updated_at' => now()]);
        $this->field('home', 'hero', 'bullets', self::HERO_BULLETS[0], self::HERO_BULLETS[1]);
        $this->field('for-academies', 'page_header', 'text', self::ACAD_TEXT[0], self::ACAD_TEXT[1]);

        if (! DB::table('cms_pages')->where('slug', self::FEE_PAGE['slug'])->exists()) {
            $id = DB::table('cms_pages')->insertGetId([
                'slug' => self::FEE_PAGE['slug'], 'title' => self::FEE_PAGE['title'], 'meta_title' => self::FEE_PAGE['meta_title'],
                'meta_description' => self::FEE_PAGE['meta_description'], 'status' => 'published', 'is_system' => true, 'in_sitemap' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (self::FEE_PAGE['sections'] as $i => [$type, $content]) {
                $this->insertSection($id, $type, $content, $i);
            }
        }
        $this->addBeforeCta('for-academies', self::ACAD_FAQ_SECTION);
        $this->addBeforeFaq('pricing', self::PRICING_SECTION);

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
        DB::table('cms_menu_items')->where('url', self::MENU_FEE[0])->update(['url' => self::MENU_FEE[1], 'updated_at' => now()]);
        CmsCache::flush();
    }

    public function down(): void
    {
        DB::table('cms_menu_items')->where('url', self::MENU_FEE[1])->update(['url' => self::MENU_FEE[0], 'updated_at' => now()]);
        DB::table('cms_faqs')->whereIn('question', array_column(self::FAQS, 1))->delete();
        DB::table('cms_pages')->where('slug', self::FEE_PAGE['slug'])->where('meta_title', self::FEE_PAGE['meta_title'])->delete(); // a page the owner made there has its own title
        foreach ([['for-academies', self::ACAD_FAQ_SECTION], ['pricing', self::PRICING_SECTION]] as [$slug, [$type, $content]]) {
            $page = DB::table('cms_pages')->where('slug', $slug)->value('id');
            foreach (DB::table('cms_sections')->where('page_id', $page)->where('type', $type)->get(['id', 'content']) as $s) {
                if ((json_decode((string) $s->content, true)['title'] ?? null) === $content['title']) {
                    DB::table('cms_sections')->where('id', $s->id)->delete();
                }
            }
        }
        $this->field('for-academies', 'page_header', 'text', self::ACAD_TEXT[1], self::ACAD_TEXT[0]);
        $this->field('home', 'hero', 'bullets', self::HERO_BULLETS[1], self::HERO_BULLETS[0]);
        DB::table('cms_pages')->where('slug', 'home')->where('meta_title', self::HOME_TITLE[1])->update(['meta_title' => self::HOME_TITLE[0], 'updated_at' => now()]);
        CmsCache::flush();
    }

    /** Changes one field of a page's sections of [type], only where it still holds [from]. */
    private function field(string $slug, string $type, string $field, mixed $from, mixed $to): void
    {
        $page = DB::table('cms_pages')->where('slug', $slug)->value('id');
        foreach (DB::table('cms_sections')->where('page_id', $page)->where('type', $type)->get(['id', 'content']) as $s) {
            $content = json_decode((string) $s->content, true);
            if (is_array($content) && ($content[$field] ?? null) === $from) {
                $content[$field] = $to;
                DB::table('cms_sections')->where('id', $s->id)->update(['content' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now()]);
            }
        }
    }

    private function insertSection(int $page, string $type, array $content, int $order): void
    {
        DB::table('cms_sections')->insert([
            'page_id' => $page, 'type' => $type, 'content' => json_encode(SectionTypes::sanitize($type, $content), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'sort_order' => $order, 'is_visible' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Adds [section] to the page just before its first section of [before] (or at the end), unless one with the same title is there. */
    private function add(string $slug, array $section, string $before): void
    {
        [$type, $content] = $section;
        $page = DB::table('cms_pages')->where('slug', $slug)->value('id');
        if (! $page) {
            return;
        }
        $sections = DB::table('cms_sections')->where('page_id', $page)->orderBy('sort_order')->get(['id', 'type', 'content', 'sort_order']);
        if ($sections->contains(fn ($s) => (json_decode((string) $s->content, true)['title'] ?? null) === $content['title'])) {
            return;
        }
        $at = $sections->firstWhere('type', $before)?->sort_order ?? ((int) $sections->max('sort_order') + 1);
        DB::table('cms_sections')->where('page_id', $page)->where('sort_order', '>=', $at)->increment('sort_order');
        $this->insertSection((int) $page, $type, $content, (int) $at);
    }

    private function addBeforeCta(string $slug, array $section): void
    {
        $this->add($slug, $section, 'cta');
    }

    private function addBeforeFaq(string $slug, array $section): void
    {
        $this->add($slug, $section, 'faq');
    }
};
