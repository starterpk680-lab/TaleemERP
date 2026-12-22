<?php

use App\Modules\Cms\CmsCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Search wording for the public website: page titles and descriptions lead with what schools in
 * Pakistan search for ("school management system", fee vouchers, attendance SMS, result cards,
 * academies and tuition centres), the main headings carry the same words, and four FAQs answer
 * common searches. Only text still exactly as first written is changed: anything edited in
 * Super Admin → Website is left alone. down() puts the original text back the same way.
 */
return new class extends Migration
{
    /** slug => [[old title, old description], [new title, new description]] */
    private const META = [
        'home' => [['TaleemERP · School & Academy Management Software for Pakistan', 'Manage admissions, students, attendance, examinations, fees, staff and payroll in one simple system. Built for schools, academies, coaching centres and tuition centres in Pakistan.'], ['School Management System in Pakistan | TaleemERP', 'Online school management system for Pakistan: fee vouchers and defaulter lists, attendance with SMS to parents, result cards, staff payroll and an Android app.']],
        'features' => [['Features · TaleemERP', 'Student management, admissions, attendance, fees, examinations, staff, payroll, parent and student portals, reports and communication — all connected in TaleemERP.'], ['School Software Features: Fees, Attendance, Exams | TaleemERP', 'Fee vouchers and defaulter lists, attendance with SMS alerts, exams and result cards, staff payroll, a parent portal and reports in one school system.']],
        'solutions' => [['Solutions for schools, academies, coaching and tuition centres · TaleemERP', 'TaleemERP adapts to schools, academies, coaching centres and tuition centres — with individual fees, attendance, exams and portals for each kind of institution.'], ['Software for Schools, Academies & Coaching Centres | TaleemERP', 'One management system for schools, academies, coaching centres and tuition centres in Pakistan, with individual fees, attendance, tests and a parent portal.']],
        'for-schools' => [['School Management Software · TaleemERP', 'Admissions, class-wise attendance, individual monthly fees, term examinations, report cards and a parent portal — school management software built for Pakistan.'], ['School Management Software for Private Schools | TaleemERP', 'Admissions, class attendance from a phone, monthly fee vouchers, term exams and result cards, payroll and a parent portal, made for private schools in Pakistan.']],
        'for-academies' => [['Academy & Coaching Centre Management Software · TaleemERP', 'Subject-wise enrolment, individual fees, frequent tests and attendance for academies, coaching and tuition centres in Pakistan.'], ['Academy & Tuition Centre Management Software | TaleemERP', 'Software for academies, coaching and tuition centres in Pakistan: subject-wise enrolment, individual fees and reminders, tests and results, batch attendance.']],
        'how-it-works' => [['How TaleemERP works · Register, get approved, start your free trial', 'Register your institution, get approved by the TaleemERP team, start your free trial and set up classes, staff and students.'], ['How to Start with Our School Management Software | TaleemERP', 'Register your school or academy, get approved and start your free trial. Add classes and staff, and import your students from an Excel or CSV list.']],
        'pricing' => [['Plans & Request a Quote · TaleemERP', 'TaleemERP plans for small, growing and multi-branch institutions. Request a quote for your institution — every plan starts with a free trial after approval.'], ['School Management Software Plans & Quote | TaleemERP', 'Plans for small, growing and multi-branch schools and academies in Pakistan. Request a quote; every plan starts with a free trial. Pay by JazzCash or Easypaisa.']],
        'about' => [['About TaleemERP', 'TaleemERP is school and academy management software built for small and medium-sized institutions in Pakistan.'], ['About Us: School Management Software for Pakistan | TaleemERP', 'TaleemERP is school and academy management software for small and medium-sized institutions in Pakistan: simple screens, individual fees and salaries.']],
        'contact' => [['Contact TaleemERP', 'Contact the TaleemERP team about school or academy management software for your institution.'], ['Contact Us: Free Trial or Quote for Your School | TaleemERP', 'Talk to the TaleemERP team about school or academy management software. Call, WhatsApp or send a message to start a free trial or get a quote.']],
        'faq' => [['Frequently Asked Questions · TaleemERP', 'Answers to common questions about TaleemERP: features, fees, payroll, portals, plans, payments, trials and data security.'], ['School Management Software FAQ | TaleemERP', 'Answers about fee vouchers and defaulter lists, attendance SMS, result cards, payroll, the Android app, Excel import, plans, payments, free trial and security.']],
    ];

    /** [page slug, section type, field, old, new] */
    private const SECTIONS = [
        ['home', 'hero', 'title', 'Everything your school needs.', 'The simple school management system'],
        ['home', 'hero', 'highlight', 'All in one simple system.', 'built for Pakistan.'],
        ['home', 'hero', 'text', 'Manage admissions, students, teachers, attendance, examinations, fee collection, payroll and everyday school operations from one platform. TaleemERP helps schools and academies simplify administration, reduce paperwork and stay organised.', 'Admissions, attendance with SMS to parents, fee vouchers and defaulter lists, exams and result cards, staff payroll and everyday school work, in one online system. TaleemERP helps schools and academies reduce paperwork and stay organised.'],
        ['features', 'page_header', 'title', 'Every module your institution needs, connected', 'School management features, all connected'],
        ['for-schools', 'page_header', 'title', 'School management, from admission to report card', 'School management software, from admission to result card'],
        ['for-academies', 'page_header', 'title', 'Built for subject-based teaching and flexible fees', 'Academy and tuition centre software, with flexible fees'],
    ];

    /** [category, question, answer, on home page] */
    private const FAQS = [
        ['General', 'Can it print fee vouchers (fee challans) and a defaulter list?', 'Yes. Fee vouchers are printed from each month\'s fees, for a whole class or a single student, and payments — including partial payments — are recorded against them. The defaulter list shows who still owes, class by class, and parents can be sent a fee reminder by SMS.', true],
        ['General', 'Can parents get an SMS when their child is absent?', 'Yes. When attendance is saved, the parents of absent students can get an automatic SMS, and monthly fee reminders can be sent the same way. Messages go out from the school\'s own Android phone and SIM through the TaleemERP SMS app, so they cost the same as that SIM\'s normal SMS, or through an SMS company if you prefer. You can also send notices to a class or the whole school.', true],
        ['General', 'Is there an Android app for teachers and parents?', 'Yes. With the TaleemERP Android app, teachers mark attendance and parents see their children\'s attendance, fees, homework and results. It is on the Download page, and every screen also works in a phone\'s browser.', false],
        ['General', 'Can we move our student records from Excel?', 'Yes. Download the import template, fill in your students (or copy them from your existing sheet), upload the Excel or CSV file, check the preview and confirm. The students are then ready for attendance, fees and exams.', false],
    ];

    public function up(): void
    {
        $this->swap(1);
        // A new installation has no FAQs yet: the website's starter content adds all of them
        // (these included) later, and only when the list is empty, so nothing is added here.
        $existingSite = DB::table('cms_faqs')->exists();
        foreach ($existingSite ? self::FAQS : [] as [$category, $question, $answer, $home]) {
            if (DB::table('cms_faqs')->where('question', $question)->exists()) {
                continue;
            }
            DB::table('cms_faqs')->insert([
                'question' => $question, 'answer' => $answer, 'category' => $category, 'on_home' => $home, 'is_visible' => true,
                'sort_order' => (int) DB::table('cms_faqs')->where('category', $category)->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        CmsCache::flush(); // the website shows the new words straight away
    }

    public function down(): void
    {
        $this->swap(-1);
        DB::table('cms_faqs')->whereIn('question', array_column(self::FAQS, 1))->delete();
        CmsCache::flush();
    }

    /** 1: old → new, -1: new → old; only where the text is still the one being replaced. */
    private function swap(int $way): void
    {
        [$from, $to] = $way === 1 ? [0, 1] : [1, 0];
        foreach (self::META as $slug => $pair) {
            foreach (['meta_title', 'meta_description'] as $i => $column) {
                DB::table('cms_pages')->where('slug', $slug)->where($column, $pair[$from][$i])->update([$column => $pair[$to][$i], 'updated_at' => now()]);
            }
        }
        foreach (self::SECTIONS as [$slug, $type, $field, $old, $new]) {
            [$a, $b] = $way === 1 ? [$old, $new] : [$new, $old];
            $page = DB::table('cms_pages')->where('slug', $slug)->value('id');
            if (! $page) {
                continue;
            }
            foreach (DB::table('cms_sections')->where('page_id', $page)->where('type', $type)->get(['id', 'content']) as $section) {
                $content = json_decode((string) $section->content, true);
                if (is_array($content) && ($content[$field] ?? null) === $a) {
                    $content[$field] = $b;
                    DB::table('cms_sections')->where('id', $section->id)->update(['content' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now()]);
                }
            }
        }
    }
};
