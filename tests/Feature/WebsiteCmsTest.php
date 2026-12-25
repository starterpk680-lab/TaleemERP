<?php

namespace Tests\Feature;

use App\Models\Cms\CmsFaq;
use App\Models\Cms\CmsMenuItem;
use App\Models\Cms\CmsPage;
use App\Models\Cms\CmsSection;
use App\Models\Cms\CmsTestimonial;
use App\Models\ContactMessage;
use App\Models\Plan;
use App\Models\QuotationRequest;
use App\Models\StoredFile;
use App\Modules\Cms\AppScreens;
use App\Modules\Cms\AppShowcase;
use App\Modules\Cms\CmsCache;
use App\Modules\Cms\CmsIcons;
use App\Modules\Cms\SectionTypes;
use App\Notifications\ContactMessageReceived;
use Database\Seeders\PlansSeeder;
use Database\Seeders\WebsiteSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteCmsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(PlansSeeder::class);
        $this->seed(WebsiteSeeder::class);
    }

    private function section(string $slug, string $type): CmsSection
    {
        return CmsPage::query()->where('slug', $slug)->firstOrFail()->sections()->where('type', $type)->firstOrFail();
    }

    // ── Public pages ──────────────────────────────────────────────────

    public function test_all_required_public_pages_render(): void
    {
        $pages = ['/' => 'The simple school management system', '/features' => 'School management features', '/solutions' => 'One system', '/for-schools' => 'School management',
            '/for-academies' => 'Academy and tuition centre software', '/how-it-works' => 'From registration', '/pricing' => 'Request a quote', '/about' => 'Why we built TaleemERP',
            '/contact' => 'Send us a message', '/faq' => 'Frequently asked questions', '/privacy' => 'Privacy Policy', '/terms' => 'Terms and Conditions'];

        foreach ($pages as $url => $text) {
            $this->get($url)->assertOk()->assertSee($text, false);
        }
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
        $this->get('/home')->assertRedirect('/');
        $this->get('/no-such-page')->assertNotFound();
    }

    public function test_pages_have_seo_meta_sitemap_and_robots(): void
    {
        $this->get('/pricing')->assertSee('<title>School Management Software Plans &amp; Quote | TaleemERP</title>', false)
            ->assertSee('<meta name="description"', false)->assertSee('og:title', false)->assertSee('rel="canonical"', false);

        $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(url('/pricing'), false)->assertSee(url('/privacy'), false);

        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('sitemap'), false);
    }

    public function test_plans_show_contact_for_quote_and_never_prices(): void
    {
        $this->get('/pricing')->assertOk()->assertSee('Contact for quote')->assertSee('Starter')->assertSee('data-quote-open', false)
            ->assertDontSee('Rs ', false)->assertDontSee('PKR');
    }

    public function test_quote_dialog_submits_with_selected_plan(): void
    {
        $plan = Plan::query()->where('slug', 'growth')->firstOrFail();
        $this->from('/pricing')->post('/request-quote', ['_form' => 'quote', 'plan_id' => $plan->id, 'institution_name' => 'Iqra School', 'contact_person' => 'Ali', 'phone' => '0300-1234567'])
            ->assertRedirect(route('quote.done'));
        $this->assertDatabaseHas('quotation_requests', ['plan_id' => $plan->id, 'phone' => '+923001234567']);

        // Validation errors bring the visitor back with the dialog re-opened
        $this->from('/pricing')->post('/request-quote', ['_form' => 'quote', 'institution_name' => 'X'])->assertRedirect('/pricing');
        $this->followingRedirects()->from('/pricing')->post('/request-quote', ['_form' => 'quote'])->assertSee('data-open-on-load', false);
        $this->assertSame(1, QuotationRequest::query()->count());
    }

    public function test_drafts_and_hidden_sections_are_not_public_but_can_be_previewed(): void
    {
        $page = CmsPage::query()->where('slug', 'about')->firstOrFail();
        $page->update(['status' => 'draft']);
        $this->get('/about')->assertNotFound();
        $this->actingAs($this->superAdmin())->get('/about?preview=1')->assertOk()->assertSee('Preview');

        $page->update(['status' => 'published']);
        $this->section('about', 'rich_text')->update(['is_visible' => false]);
        $this->get('/about')->assertOk()->assertDontSee('Why we built TaleemERP');
    }

    public function test_contact_form_saves_message_and_alerts_super_admins(): void
    {
        $admin = $this->superAdmin();

        // Name, school and mobile are needed; email and message are not. Errors go back to the form itself.
        $this->from('/contact')->post('/contact', ['_form' => 'contact', 'name' => 'Sana', 'email' => 'sana@school.test', 'message' => 'Hi'])
            ->assertRedirect('/contact#contact-form')->assertSessionHasErrors(['institution', 'phone'])->assertSessionDoesntHaveErrors(['message', 'email']);
        $this->from('/contact')->post('/contact', ['_form' => 'contact', 'name' => 'Sana', 'institution' => 'Bright School', 'phone' => '12345'])->assertSessionHasErrors(['phone']);

        $this->from('/contact')->post('/contact', ['name' => 'Sana', 'phone' => '+92 333 1234567', 'institution' => 'Bright School', 'message' => 'Please call me about TaleemERP for our school.'])
            ->assertRedirect('/contact#contact-form')->assertSessionHas('contact_sent');
        $this->assertDatabaseHas('contact_messages', ['name' => 'Sana', 'phone' => '+923331234567', 'status' => 'new']);
        Notification::assertSentTo($admin, ContactMessageReceived::class);

        // Only name, school and mobile: saved, with an empty message.
        $this->from('/contact')->post('/contact', ['name' => 'Bilal', 'institution' => 'Iqra Academy', 'phone' => '0300 7654321'])->assertSessionHas('contact_sent');
        $this->assertDatabaseHas('contact_messages', ['name' => 'Bilal', 'institution' => 'Iqra Academy', 'message' => '']);

        // Honeypot: silently ignored
        $this->post('/contact', ['name' => 'Bot', 'email' => 'b@b.test', 'message' => 'Buy cheap things now!!', 'website' => 'spam.example']);
        $this->assertSame(2, ContactMessage::query()->count());
    }

    public function test_contact_page_marks_required_fields_and_opens_at_the_form_on_phones(): void
    {
        $html = $this->get('/contact')->assertOk()->getContent();
        $this->assertStringContainsString('id="contact-form"', $html);
        $this->assertStringContainsString('data-focus-on-phone', $html, 'the Contact page tells phones to open at the form');
        foreach (['name', 'institution', 'phone'] as $field) {
            $this->assertMatchesRegularExpression('/name="'.$field.'"[^>]*required/', $html);
        }
        $this->assertDoesNotMatchRegularExpression('/name="email"[^>]*required/', $html);
        $this->assertStringContainsString('Message (optional)', $html);

        // With errors, the fields to fix are marked for the browser (and the cursor goes to the first).
        $this->from('/contact')->post('/contact', ['_form' => 'contact', 'name' => 'Sana']);
        $html = $this->get('/contact')->getContent();
        $this->assertMatchesRegularExpression('/name="institution"[^>]*aria-invalid="true"/', $html);
        $this->assertStringContainsString('Please write the name of your school or institution.', $html);

        // The home page's contact section does not jump.
        $this->assertStringNotContainsString('data-focus-on-phone', $this->get('/')->getContent());
    }

    public function test_search_wording_update_only_changes_text_nobody_edited(): void
    {
        $migration = require database_path('migrations/2027_01_12_000001_seo_keyword_wording.php');
        $home = CmsPage::query()->where('slug', 'home')->firstOrFail();
        $about = CmsPage::query()->where('slug', 'about')->firstOrFail();
        $hero = $home->sections()->where('type', 'hero')->firstOrFail();
        // As the live site was before: the first wording on home, and an owner's own title on About.
        $home->forceFill(['meta_title' => 'TaleemERP · School & Academy Management Software for Pakistan'])->save();
        $about->forceFill(['meta_title' => 'Our story · Noor Software'])->save();
        $hero->forceFill(['content' => [...$hero->content, 'title' => 'Everything your school needs.', 'highlight' => 'My own words']])->save();
        DB::table('cms_faqs')->where('question', 'Can parents get an SMS when their child is absent?')->delete();
        $faqs = DB::table('cms_faqs')->count();

        $migration->up();

        $this->assertSame('School Management System in Pakistan | TaleemERP', $home->fresh()->meta_title);
        $this->assertSame('Our story · Noor Software', $about->fresh()->meta_title, 'an edited title is kept');
        $this->assertSame('The simple school management system', $hero->fresh()->content['title']);
        $this->assertSame('My own words', $hero->fresh()->content['highlight'], 'an edited heading is kept');
        $this->assertSame($faqs + 1, DB::table('cms_faqs')->count(), 'the missing FAQ is added once, the others are not doubled');
        $migration->up();
        $this->assertSame($faqs + 1, DB::table('cms_faqs')->count());

        // The pages show it: title, description, H1 and the new FAQ on the home page.
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<title>School Management System in Pakistan | TaleemERP</title>', $html);
        $this->assertStringContainsString('fee vouchers and defaulter lists', $html);
        $this->assertStringContainsString('Can parents get an SMS when their child is absent?', $html);

        $migration->down();
        $this->assertSame('TaleemERP · School & Academy Management Software for Pakistan', $home->fresh()->meta_title);
        $this->assertSame('Everything your school needs.', $hero->fresh()->content['title']);

        // The sample screens' address bar shows this site's own address, never the old domain.
        config(['app.url' => 'https://taleemerp.net']);
        $hero->update(['content' => [...$hero->fresh()->content, 'visual' => 'dashboard']]);
        $html = $this->get('/')->getContent();
        $this->assertStringNotContainsString('taleemerp.store', $html);
        $this->assertStringContainsString('taleemerp.net/app/al-noor/dashboard', $html);

        // A brand-new installation (no FAQs yet) gets nothing from this update: the starter content adds them all.
        DB::table('cms_faqs')->delete();
        $migration->up();
        $this->assertSame(0, DB::table('cms_faqs')->count());
    }

    public function test_fee_page_update_adds_the_page_and_keeps_owner_edits(): void
    {
        $migration = require database_path('migrations/2027_01_13_000001_seo_fee_page_and_wording.php');
        $fresh = DB::table('cms_faqs')->count();
        $home = CmsPage::query()->where('slug', 'home')->firstOrFail();
        $hero = $home->sections()->where('type', 'hero')->firstOrFail();
        $academies = CmsPage::query()->where('slug', 'for-academies')->firstOrFail();
        $pricing = CmsPage::query()->where('slug', 'pricing')->firstOrFail();
        // As the live site is now: no fee page, menus point to /features#feature-fees, the earlier wording,
        // and the owner has rewritten the For academies heading text.
        CmsPage::query()->where('slug', 'fee-management-software')->delete();
        DB::table('cms_menu_items')->where('url', '/fee-management-software')->update(['url' => '/features#feature-fees']);
        $home->forceFill(['meta_title' => 'School Management System in Pakistan | TaleemERP'])->save();
        $hero->forceFill(['content' => [...$hero->content, 'bullets' => ['Simplify daily school administration', 'Manage students and finances efficiently', "Access your school's information from anywhere"]]])->save();
        $header = $academies->sections()->where('type', 'page_header')->firstOrFail();
        $header->forceFill(['content' => [...$header->content, 'text' => 'Our own academy text']])->save();
        $academies->sections()->where('type', 'faq')->delete();
        $pricing->sections()->where('type', 'rich_text')->delete();
        $questions = ['Can we manage several branches?', 'Do we need to install anything?', 'Is TaleemERP a school ERP?'];
        DB::table('cms_faqs')->whereIn('category', ['Fees', 'Academies'])->orWhereIn('question', $questions)->delete();
        $before = DB::table('cms_faqs')->count();

        $migration->up();
        $migration->up(); // running twice adds nothing twice

        $this->assertSame('School Management Software & System in Pakistan | TaleemERP', $home->fresh()->meta_title);
        $this->assertSame('Cloud based: works in any browser and on Android, nothing to install', $hero->fresh()->content['bullets'][2]);
        $this->assertSame('Our own academy text', $header->fresh()->content['text'], 'an edited text is kept');
        $this->assertSame(['page_header', 'image_text', 'image_text', 'feature_grid', 'faq', 'cta'], $academies->sections()->reorder('sort_order')->pluck('type')->all(), 'the FAQ goes before the closing banner');
        $this->assertSame(['page_header', 'plans', 'rich_text', 'faq', 'cta'], $pricing->sections()->reorder('sort_order')->pluck('type')->all());
        $this->assertSame($fresh, DB::table('cms_faqs')->count(), 'every new FAQ is added once');
        $this->assertSame($before + 10, $fresh);
        $this->assertSame(0, DB::table('cms_menu_items')->where('url', '/features#feature-fees')->count());
        $this->assertSame(2, DB::table('cms_menu_items')->where('url', '/fee-management-software')->count(), 'header and footer link to the new page');

        // The new page: search title and description, H1, only its own fee FAQs, and in the sitemap.
        $html = $this->get('/fee-management-software')->assertOk()->getContent();
        $this->assertStringContainsString('<title>School Fee Management Software &amp; Fee Challans | TaleemERP</title>', $html);
        $this->assertStringContainsString('fee vouchers (challans), receipts, late fees, defaulter lists', $html);
        $this->assertStringContainsString('School fee management software, from challan to defaulter list', $html);
        $this->assertStringContainsString('Can it add a late fee automatically?', $html);
        $this->assertStringNotContainsString('Do we need to install anything?', $html);
        $this->assertStringContainsString('/fee-management-software', $this->get('/sitemap.xml')->getContent());
        $this->assertStringContainsString('What does school management software cost in Pakistan?', $this->get('/pricing')->getContent());
        $this->assertStringContainsString('Can teachers see only their own batches?', $this->get('/for-academies')->getContent());
        $this->assertStringContainsString('Is TaleemERP a school ERP?', $this->get('/faq')->getContent());

        // Undoing it removes exactly what it added.
        $migration->down();
        $this->assertNull(CmsPage::query()->where('slug', 'fee-management-software')->first());
        $this->assertSame('School Management System in Pakistan | TaleemERP', $home->fresh()->meta_title);
        $this->assertSame($before, DB::table('cms_faqs')->count());
        $this->assertSame(0, $academies->sections()->where('type', 'faq')->count());
        $this->assertSame(['page_header', 'plans', 'faq', 'cta'], $pricing->sections()->reorder('sort_order')->pluck('type')->all());
        $this->assertSame(2, DB::table('cms_menu_items')->where('url', '/features#feature-fees')->count());
        // A page the owner already made at that address is never replaced or removed.
        $own = CmsPage::query()->create(['slug' => 'fee-management-software', 'title' => 'Our fees', 'meta_title' => 'Our fees page', 'status' => 'published', 'in_sitemap' => true]);
        $migration->up();
        $migration->down();
        $this->assertSame('Our fees page', $own->fresh()->meta_title);
        $this->assertSame(0, $own->sections()->count());

        // A brand-new installation gets nothing from this update: the starter content has it all.
        CmsPage::query()->delete();
        DB::table('cms_faqs')->delete();
        $migration->up();
        $this->assertSame(0, CmsPage::query()->count());
        $this->assertSame(0, DB::table('cms_faqs')->count());
    }

    public function test_new_install_has_the_fee_page_and_menu_links(): void
    {
        $page = CmsPage::query()->where('slug', 'fee-management-software')->firstOrFail();
        $this->assertSame(['page_header', 'image_text', 'image_text', 'feature_grid', 'faq', 'cta'], $page->sections()->reorder('sort_order')->pluck('type')->all());
        $this->assertSame(0, DB::table('cms_menu_items')->where('url', '/features#feature-fees')->count());
        $this->assertSame(2, DB::table('cms_menu_items')->where('url', '/fee-management-software')->count());
        $this->assertStringContainsString('href="/fee-management-software"', $this->get('/')->getContent());
        $this->assertSame(4, DB::table('cms_faqs')->where('category', 'Fees')->count());
    }

    public function test_coaching_and_app_pages_update_adds_them_once_and_keeps_owner_pages(): void
    {
        $migration = require database_path('migrations/2027_01_14_000001_coaching_and_app_pages.php');
        $fresh = DB::table('cms_faqs')->count();
        // As the live site is now: neither page, coaching links to the Solutions section, no app link, none of the FAQs.
        CmsPage::query()->whereIn('slug', ['coaching-centre-software', 'school-app'])->delete();
        DB::table('cms_menu_items')->where('url', '/coaching-centre-software')->update(['url' => '/solutions#solution-coaching']);
        DB::table('cms_menu_items')->where('url', '/school-app')->delete();
        DB::table('cms_faqs')->whereIn('category', ['Coaching', 'App'])->delete();
        $before = DB::table('cms_faqs')->count();
        $footer = DB::table('cms_menu_items')->where('location', 'footer_platform')->count();

        $migration->up();
        $migration->up(); // running twice adds nothing twice

        $this->assertSame($before + 7, DB::table('cms_faqs')->count());
        $this->assertSame($fresh, DB::table('cms_faqs')->count());
        $this->assertSame(0, DB::table('cms_menu_items')->where('url', '/solutions#solution-coaching')->count());
        $this->assertSame(2, DB::table('cms_menu_items')->where('url', '/coaching-centre-software')->count(), 'header and footer link to the coaching page');
        $this->assertSame($footer + 1, DB::table('cms_menu_items')->where('location', 'footer_platform')->count());
        $this->assertSame('/school-app', DB::table('cms_menu_items')->where('location', 'footer_platform')->orderByDesc('sort_order')->value('url'), 'the app link is last in the footer list');

        $html = $this->get('/coaching-centre-software')->assertOk()->getContent();
        $this->assertStringContainsString('<title>Coaching Centre Management Software in Pakistan | TaleemERP</title>', $html);
        $this->assertStringContainsString('Coaching centre management software, built around tests', $html);
        $this->assertStringContainsString('Can a coaching centre run weekly tests with positions?', $html);
        $this->assertStringContainsString('href="/fee-management-software"', $html);
        $this->assertStringContainsString('href="/school-app"', $html);
        $this->assertStringNotContainsString('Is there an iPhone app?', $html, 'only the coaching FAQs');

        $html = $this->get('/school-app')->assertOk()->getContent();
        $this->assertStringContainsString('<title>School Management App for Teachers &amp; Parents | TaleemERP</title>', $html);
        $this->assertStringContainsString('The school management app for teachers, parents and students', $html);
        $this->assertStringContainsString('Is there an iPhone app?', $html);
        $this->assertStringContainsString('href="/download"', $html);
        $this->assertStringContainsString('Result published', $html, 'the parent phone sample is shown');
        $sitemap = $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString('/coaching-centre-software', $sitemap);
        $this->assertStringContainsString('/school-app', $sitemap);

        // Undoing it removes exactly what it added.
        $migration->down();
        $this->assertSame(0, CmsPage::query()->whereIn('slug', ['coaching-centre-software', 'school-app'])->count());
        $this->assertSame($before, DB::table('cms_faqs')->count());
        $this->assertSame(2, DB::table('cms_menu_items')->where('url', '/solutions#solution-coaching')->count());
        $this->assertSame($footer, DB::table('cms_menu_items')->where('location', 'footer_platform')->count());

        // A page the owner already made at one of the addresses is never replaced or removed.
        $own = CmsPage::query()->create(['slug' => 'school-app', 'title' => 'Our app', 'meta_title' => 'Our own app page', 'status' => 'published', 'in_sitemap' => true]);
        $migration->up();
        $this->assertSame(1, CmsPage::query()->where('slug', 'school-app')->count());
        $this->assertSame(0, $own->sections()->count());
        $migration->down();
        $this->assertSame('Our own app page', $own->fresh()->meta_title);

        // A brand-new installation gets nothing from this update: the starter content has it all.
        CmsPage::query()->delete();
        DB::table('cms_faqs')->delete();
        DB::table('cms_menu_items')->delete();
        $migration->up();
        $this->assertSame(0, CmsPage::query()->count());
        $this->assertSame(0, DB::table('cms_faqs')->count());
        $this->assertSame(0, DB::table('cms_menu_items')->count());
    }

    public function test_new_install_has_the_coaching_and_app_pages(): void
    {
        foreach (['coaching-centre-software', 'school-app'] as $slug) {
            $page = CmsPage::query()->where('slug', $slug)->firstOrFail();
            $this->assertSame(['page_header', 'image_text', 'image_text', 'feature_grid', 'faq', 'cta'], $page->sections()->reorder('sort_order')->pluck('type')->all());
        }
        $this->assertSame('parent-app', CmsPage::query()->where('slug', 'school-app')->first()->sections()->where('type', 'image_text')->reorder('sort_order')->first()->content['visual']);
        $this->assertSame(2, DB::table('cms_menu_items')->where('url', '/coaching-centre-software')->count());
        $this->assertSame(1, DB::table('cms_menu_items')->where('url', '/school-app')->count());
        $this->assertSame(0, DB::table('cms_menu_items')->where('url', '/solutions#solution-coaching')->count());
        $this->assertSame(3, DB::table('cms_faqs')->where('category', 'Coaching')->count());
        $this->assertSame(4, DB::table('cms_faqs')->where('category', 'App')->count());
    }

    public function test_home_page_shows_the_app_screens_without_javascript(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        foreach (['Your whole school in your hand', 'Take attendance from the classroom', 'Receive a fee and give the receipt', 'lang="ur" dir="rtl"', 'والدین کو اردو میں لکھیں', 'with sample names and numbers'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertLessThan(strpos($html, 'id="features"') ?: PHP_INT_MAX, strpos($html, 'data-app-showcase'));
        $this->assertStringContainsString('data-app-showcase="hero"', $html, 'the phones are in the first screen');
        $this->assertSame(1, substr_count($html, 'data-app-showcase='), 'and not a second time below it');
        $this->assertStringNotContainsString('taleemerp.net/app/al-noor/dashboard', $html, 'in the place of the sample dashboard');
        $this->assertStringNotContainsString('Rs', json_encode(AppShowcase::content()), 'no prices');

        // Every picture that can be chosen is there, in both sizes, small enough for a phone, with a description.
        foreach (AppScreens::ALL as $key => $screen) {
            foreach ([360 => 60, 640 => 140] as $width => $kb) {
                $file = public_path("images/app/{$key}-{$width}.webp");
                $this->assertFileExists($file);
                $this->assertSame($width, getimagesize($file)[0]);
                $this->assertLessThan($kb * 1024, filesize($file), $file);
            }
            $this->assertNotSame('', $screen['alt']);
        }
        foreach (AppShowcase::content()['items'] as $slide) {
            $this->assertArrayHasKey($slide['screen'], AppScreens::ALL);
        }
    }

    public function test_app_screens_are_safe_against_code_in_the_texts(): void
    {
        $content = AppShowcase::content();
        $content['items'][0]['title'] = "It's <b>x</b> </div>\"'><script>alert(9)</script>";
        $content['items'][0]['screen'] = '../../../.env';
        $this->section('home', 'app_showcase')->update(['content' => $content]);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(9)', $html);
        $this->assertStringNotContainsString('.env', $html);
    }

    public function test_hero_phones_show_the_slides_of_the_app_section_and_need_four(): void
    {
        $section = $this->section('home', 'app_showcase');
        $this->assertFalse($section->is_visible, 'only its slides are used');
        $content = $section->content;
        $content['items'][0]['title'] = 'A title from Super Admin';
        $section->update(['content' => $content]);
        $this->get('/')->assertSee('A title from Super Admin');

        $content['items'] = array_slice($content['items'], 0, 3);
        $section->update(['content' => $content]);
        $this->get('/')->assertDontSee('data-app-showcase', false)->assertSee('/app/al-noor/dashboard');

        $section->delete(); // nothing to edit: the starting slides
        $this->get('/')->assertSee('data-app-showcase="hero"', false)->assertSee('Your whole school in your hand');
    }

    public function test_hero_update_puts_the_phones_in_the_first_screen_unless_the_owner_chose_otherwise(): void
    {
        $migration = require database_path('migrations/2027_01_20_000001_app_screens_in_the_hero.php');
        $hero = $this->section('home', 'hero');
        $app = $this->section('home', 'app_showcase');
        // As the live site is now, with a headline the owner changed.
        $hero->update(['content' => [...$hero->content, 'visual' => 'dashboard', 'title' => 'Our own headline']]);
        $app->update(['is_visible' => true]);

        $migration->up();
        $migration->up();
        $this->assertSame('app', $hero->fresh()->content['visual']);
        $this->assertSame('Our own headline', $hero->fresh()->content['title']);
        $this->assertFalse($app->fresh()->is_visible);
        $migration->down();
        $this->assertSame('dashboard', $hero->fresh()->content['visual']);
        $this->assertTrue($app->fresh()->is_visible);

        // The owner's own picture stays, and so does the section below it.
        $hero->update(['content' => [...$hero->fresh()->content, 'visual' => 'image']]);
        $migration->up();
        $this->assertSame('image', $hero->fresh()->content['visual']);
        $this->assertTrue($app->fresh()->is_visible);
    }

    public function test_app_screens_update_adds_them_once_to_the_live_home_page(): void
    {
        $migration = require database_path('migrations/2027_01_19_000001_home_app_showcase.php');
        $home = CmsPage::query()->where('slug', 'home')->firstOrFail();
        $types = fn () => $home->sections()->reorder('sort_order')->pluck('type')->all();
        $fresh = $types();
        $this->assertSame(['hero', 'app_showcase', 'problems'], array_slice($fresh, 0, 3));

        // As the live site is now, with a headline the owner changed.
        $this->section('home', 'app_showcase')->delete();
        $hero = $this->section('home', 'hero');
        $hero->update(['content' => [...$hero->content, 'title' => 'Our own headline']]);
        $before = $types();
        $migration->up();
        $migration->up();
        $this->assertSame($fresh, $types());
        $this->get('/')->assertSee('Our own headline')->assertSee('Your whole school in your hand');

        $migration->down();
        $this->assertSame($before, $types());

        CmsPage::query()->delete();
        $migration->up(); // new installation: the starter content has it
        $this->assertSame(0, CmsSection::query()->count());
    }

    // ── Content safety ────────────────────────────────────────────────

    public function test_section_content_is_sanitised(): void
    {
        $clean = SectionTypes::sanitize('page_header', [
            'title' => '<script>alert(1)</script>Hello', 'primary' => ['label' => 'Go', 'url' => 'javascript:alert(1)'],
            'secondary' => ['label' => 'Ok', 'url' => '/pricing'], 'unknown' => 'dropped',
        ]);
        $this->assertSame('', $clean['primary']['url']);
        $this->assertSame('/pricing', $clean['secondary']['url']);
        $this->assertArrayNotHasKey('unknown', $clean);

        $s = $this->section('privacy', 'rich_text');
        $s->update(['content' => ['body' => "## Hi\n\n<script>alert('x')</script> [bad](javascript:alert(1)) <img src=x onerror=alert(1)>"]]);
        $html = $this->get('/privacy')->getContent();
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
        $this->assertStringContainsString('<h2>Hi</h2>', $html);

        // Blade escapes plain text fields too
        $this->section('about', 'page_header')->update(['content' => ['title' => '<b>bold</b>']]);
        $this->get('/about')->assertSee('&lt;b&gt;bold&lt;/b&gt;', false);
    }

    public function test_icon_list_is_the_one_blade_ships(): void
    {
        $blade = file_get_contents(resource_path('views/components/icon.blade.php'));
        foreach (CmsIcons::names() as $name) {
            $this->assertStringContainsString('"'.$name.'" =>', $blade, "Icon {$name} missing from <x-icon>");
        }
    }

    // ── Admin CMS ─────────────────────────────────────────────────────

    public function test_only_super_admin_can_manage_the_website(): void
    {
        [, $owner] = $this->makeInstitution();
        $this->actingAs($owner)->get('/admin/website/pages')->assertNotFound();
        $this->actingAs($owner)->put('/admin/website/sections/'.$this->section('home', 'hero')->id, ['content' => []])->assertNotFound();
    }

    public function test_editing_a_section_updates_the_live_site_immediately(): void
    {
        $admin = $this->superAdmin();
        $this->get('/'); // warm the cache
        $hero = $this->section('home', 'hero');
        $this->actingAs($admin)->get('/admin/website/pages/'.$hero->page_id)->assertOk();

        $this->actingAs($admin)->put("/admin/website/sections/{$hero->id}", ['content' => [...$hero->content, 'title' => 'A brand new headline']])->assertRedirect();
        $this->get('/')->assertSee('A brand new headline');
    }

    public function test_sections_can_be_added_reordered_hidden_duplicated_and_deleted(): void
    {
        $admin = $this->superAdmin();
        $page = CmsPage::query()->where('slug', 'contact')->firstOrFail();

        $this->actingAs($admin)->post("/admin/website/pages/{$page->id}/sections", ['type' => 'stats'])->assertRedirect();
        $ids = $page->sections()->pluck('id')->all();
        $this->assertCount(3, $ids);
        $new = $page->sections()->where('type', 'stats')->firstOrFail();

        $this->actingAs($admin)->put("/admin/website/pages/{$page->id}/sections/order", ['ids' => array_reverse($ids)])->assertRedirect();
        $this->assertSame($new->id, $page->sections()->first()->id);
        $this->actingAs($admin)->put("/admin/website/pages/{$page->id}/sections/order", ['ids' => [$ids[0]]])->assertStatus(422);

        $this->actingAs($admin)->post("/admin/website/sections/{$new->id}/toggle");
        $this->assertFalse($new->fresh()->is_visible);
        $this->actingAs($admin)->post("/admin/website/sections/{$new->id}/duplicate");
        $this->assertSame(2, $page->sections()->where('type', 'stats')->count());
        $this->actingAs($admin)->delete("/admin/website/sections/{$new->id}");
        $this->assertSame(1, $page->sections()->where('type', 'stats')->count());
    }

    public function test_pages_can_be_created_published_and_core_pages_are_protected(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/website/pages', ['title' => 'Careers', 'slug' => 'admin'])->assertSessionHasErrors('slug');
        $this->actingAs($admin)->post('/admin/website/pages', ['title' => 'Careers', 'slug' => 'pricing'])->assertSessionHasErrors('slug');
        $this->actingAs($admin)->post('/admin/website/pages', ['title' => 'Careers', 'slug' => 'careers'])->assertRedirect();

        $page = CmsPage::query()->where('slug', 'careers')->firstOrFail();
        $this->get('/careers')->assertNotFound(); // draft
        $this->actingAs($admin)->put("/admin/website/pages/{$page->id}", ['title' => 'Careers', 'slug' => 'careers', 'status' => 'published', 'in_sitemap' => true, 'meta_description' => 'Work with us'])->assertSessionHasNoErrors();
        $this->get('/careers')->assertOk()->assertSee('Work with us', false);

        $home = CmsPage::query()->where('slug', 'home')->firstOrFail();
        $this->actingAs($admin)->put("/admin/website/pages/{$home->id}", ['title' => 'Home', 'status' => 'draft'])->assertSessionHasErrors('status');
        $this->actingAs($admin)->delete('/admin/website/pages/'.CmsPage::query()->where('slug', 'terms')->value('id'))->assertSessionHasErrors('page');
        $this->actingAs($admin)->delete("/admin/website/pages/{$page->id}")->assertRedirect('/admin/website/pages');
        $this->assertNull(CmsPage::query()->find($page->id));
    }

    public function test_testimonials_section_appears_only_with_real_testimonials(): void
    {
        $admin = $this->superAdmin();
        $this->get('/')->assertDontSee('What institutions say');

        $this->actingAs($admin)->post('/admin/website/testimonials', ['name' => 'Mrs Rehman', 'quote' => 'Fees are finally easy to follow.'])->assertSessionHasErrors('confirm');
        $this->actingAs($admin)->post('/admin/website/testimonials', ['name' => 'Mrs Rehman', 'role' => 'Principal', 'quote' => 'Fees are finally easy to follow.', 'rating' => 5, 'is_visible' => true, 'confirm' => true])->assertSessionHasNoErrors();

        $this->get('/')->assertSee('What institutions say')->assertSee('Fees are finally easy to follow.');
        CmsTestimonial::query()->update(['is_visible' => false]);
        CmsCache::flush();
        $this->get('/')->assertDontSee('What institutions say');
    }

    public function test_faqs_and_menus_drive_the_site(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/website/faqs', ['question' => 'Do you offer training?', 'answer' => 'Yes, online.', 'category' => 'General', 'on_home' => false, 'is_visible' => true]);
        $this->get('/faq')->assertSee('Do you offer training?');
        $this->get('/')->assertDontSee('Do you offer training?');
        CmsFaq::query()->where('question', 'Do you offer training?')->first()->update(['on_home' => true]);
        $this->get('/')->assertSee('Do you offer training?');

        $this->actingAs($admin)->post('/admin/website/menus', ['location' => 'header', 'label' => 'Blog', 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
        $this->actingAs($admin)->post('/admin/website/menus', ['location' => 'header', 'label' => 'Blog', 'url' => 'https://blog.example.com', 'new_tab' => true, 'is_visible' => true])->assertSessionHasNoErrors();
        $this->get('/')->assertSee('https://blog.example.com', false);
        $this->assertSame(1, CmsMenuItem::query()->where('label', 'Blog')->count());
    }

    public function test_media_upload_is_public_but_institution_files_are_not(): void
    {
        Storage::fake('local');
        $admin = $this->superAdmin();
        $res = $this->actingAs($admin)->postJson('/admin/website/media', ['file' => UploadedFile::fake()->image('hero.png', 800, 500)])->assertCreated();
        $this->get('/media/'.$res->json('uuid'))->assertOk()->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');

        [$a] = $this->makeInstitution();
        $private = StoredFile::query()->create(['institution_id' => $a->id, 'purpose' => 'document', 'disk' => 'local', 'path' => 'x.pdf', 'original_name' => 'x.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => str_repeat('0', 64)]);
        $this->get('/media/'.$private->uuid)->assertNotFound();

        $this->actingAs($admin)->postJson('/admin/website/media', ['file' => UploadedFile::fake()->create('evil.php', 10, 'text/x-php')])->assertStatus(422);
    }
}
