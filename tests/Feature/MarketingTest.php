<?php

namespace Tests\Feature;

use App\Core\Settings\PlatformSettings;
use App\Models\Marketing\MarketingMessage;
use App\Models\Marketing\MarketingProspect;
use App\Models\Marketing\MarketingTemplate;
use App\Modules\Marketing\MarketingInbox;
use App\Modules\Marketing\MarketingMailbox;
use App\Modules\Marketing\Outreach;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class MarketingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Monday 10:00 in Pakistan: inside working hours.
        $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Asia/Karachi'));
        config(['mail.from.address' => 'info@taleemerp.net', 'app.url' => 'https://taleemerp.net', 'mail.mailers.smtp.username' => 'info@taleemerp.net', 'mail.mailers.smtp.password' => 'test-only']);
    }

    private function prospect(array $attrs = []): MarketingProspect
    {
        static $n = 0;
        $n++;

        return MarketingProspect::query()->create([
            'school_name' => "School {$n}", 'contact_name' => "Principal {$n}", 'email' => "p{$n}@school.test", 'status' => 'new', ...$attrs,
        ]);
    }

    private function intro(): MarketingTemplate
    {
        return MarketingTemplate::query()->where('kind', 'intro')->where('is_default', true)->firstOrFail();
    }

    /** @return list<Email> */
    private function sentMails(): array
    {
        return array_map(fn ($m) => $m->getOriginalMessage(), iterator_to_array(app('mailer')->getSymfonyTransport()->messages()));
    }

    private function outreach(): Outreach
    {
        return app(Outreach::class);
    }

    public function test_seeded_templates_exist(): void
    {
        $this->assertSame(2, MarketingTemplate::query()->where('kind', 'intro')->count());
        $this->assertSame(1, MarketingTemplate::query()->where('kind', 'follow_up')->count());
    }

    public function test_only_super_admin_sees_marketing(): void
    {
        $this->get('/admin/marketing')->assertRedirect();
        [, $owner] = $this->makeInstitution();
        $this->actingAs($owner)->get('/admin/marketing')->assertNotFound();
        $this->actingAs($this->superAdmin())->get('/admin/marketing')->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/marketing/index')->has('templates', 3)->where('settings.daily_limit', 40));
    }

    public function test_add_edit_and_duplicate_email(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post('/admin/marketing/prospects', ['school_name' => 'City School', 'contact_name' => 'Mr. Ali', 'email' => ' Ali@City.TEST '])->assertSessionHasNoErrors();
        $p = MarketingProspect::query()->where('email', 'ali@city.test')->firstOrFail();
        $this->assertSame('new', $p->status);
        $this->assertSame($admin->id, $p->created_by);
        $this->assertSame(48, strlen((string) $p->unsubscribe_token));

        $this->post('/admin/marketing/prospects', ['school_name' => 'Again', 'email' => 'ali@city.test'])->assertSessionHasErrors('email');

        $this->put("/admin/marketing/prospects/{$p->id}", ['school_name' => 'City School', 'email' => 'ali@city.test', 'notes' => 'Called', 'status' => 'not_interested'])->assertSessionHasNoErrors();
        $this->assertSame('not_interested', $p->fresh()->status);
        $this->assertSame('Called', $p->fresh()->notes);
    }

    public function test_csv_import_skips_bad_and_duplicate_rows(): void
    {
        $this->prospect(['email' => 'dup@school.test']);
        $csv = "School Name,Principal,E-mail,Phone,City\nGreen Valley,Mrs. Sana,sana@gv.test,0300,Lahore\nNo Email School,X,,0301,Multan\nDup School,Y,DUP@school.test,,\n,Z,z@z.test,,\nBlue Hills,,info@bh.test,,Karachi\n";
        $file = UploadedFile::fake()->createWithContent('schools.csv', $csv);

        $this->actingAs($this->superAdmin())->post('/admin/marketing/prospects/import', ['file' => $file])->assertSessionHasNoErrors();

        $this->assertSame(3, MarketingProspect::query()->count());
        $gv = MarketingProspect::query()->where('email', 'sana@gv.test')->firstOrFail();
        $this->assertSame(['Green Valley', 'Mrs. Sana', 'Lahore', '0300'], [$gv->school_name, $gv->contact_name, $gv->city, $gv->phone]);
        $this->assertNull(MarketingProspect::query()->where('email', 'info@bh.test')->value('contact_name'));
    }

    public function test_import_needs_school_and_email_columns(): void
    {
        $file = UploadedFile::fake()->createWithContent('x.csv', "foo,bar\n1,2\n");
        $this->actingAs($this->superAdmin())->post('/admin/marketing/prospects/import', ['file' => $file])->assertSessionHasErrors('file');
    }

    public function test_queue_spaces_emails_and_skips_contacted(): void
    {
        $a = $this->prospect();
        $b = $this->prospect();
        $c = $this->prospect(['status' => 'contacted']);

        $this->actingAs($this->superAdmin())->post('/admin/marketing/send', ['ids' => [$a->id, $b->id, $c->id], 'template_id' => $this->intro()->id])->assertSessionHasNoErrors();

        $msgs = MarketingMessage::query()->orderBy('id')->get();
        $this->assertCount(2, $msgs);
        $this->assertSame(['queued', 'queued', 'contacted'], [$a->fresh()->status, $b->fresh()->status, $c->fresh()->status]);
        $gap = $msgs[0]->send_after->diffInMinutes($msgs[1]->send_after);
        $this->assertGreaterThanOrEqual(7, $gap);
        $this->assertLessThanOrEqual(10, $gap);
        // Placeholders filled; the school's name is in the email.
        $this->assertStringContainsString($a->school_name, $msgs[0]->subject.$msgs[0]->body);
        $this->assertStringNotContainsString('{', $msgs[0]->subject.$msgs[0]->body);
    }

    public function test_send_due_sends_with_threading_and_unsubscribe_headers(): void
    {
        $this->outreach()->saveSettings(['style' => 'tracked']);
        $p = $this->prospect();
        $this->outreach()->queueIntro([$p], $this->intro(), null);

        $this->assertSame(1, $this->outreach()->sendDue());

        $m = MarketingMessage::query()->firstOrFail();
        $this->assertSame('sent', $m->status);
        $this->assertMatchesRegularExpression('/^mkt-\d+-[a-z0-9]{12}@taleemerp\.net$/', $m->message_id);
        $p->refresh();
        $this->assertSame('contacted', $p->status);
        $this->assertTrue($p->follow_up_at->equalTo(now()->addDays(4)));

        [$mail] = $this->sentMails();
        $this->assertSame($p->email, $mail->getTo()[0]->getAddress());
        $this->assertSame('info@taleemerp.net', $mail->getFrom()[0]->getAddress());
        $this->assertSame('<'.$m->message_id.'>', $mail->getHeaders()->get('Message-ID')->getBodyAsString());
        $this->assertStringContainsString('/unsubscribe/'.$p->unsubscribe_token, $mail->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
        $this->assertSame('List-Unsubscribe=One-Click', $mail->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
        $this->assertStringContainsString('/unsubscribe/'.$p->unsubscribe_token, $mail->getTextBody());
    }

    public function test_nothing_sent_outside_working_hours_or_over_daily_limit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31 11:00', 'Asia/Karachi')); // Sunday
        $p = $this->prospect();
        $this->outreach()->queueIntro([$p], $this->intro(), null);
        $this->assertSame(0, $this->outreach()->sendDue());
        // Scheduled for Monday 09:00 Pakistan time.
        $this->assertSame('2027-02-01 09:00', MarketingMessage::query()->first()->send_after->setTimezone('Asia/Karachi')->format('Y-m-d H:i'));

        $this->travelTo(CarbonImmutable::parse('2027-02-01 19:30', 'Asia/Karachi')); // after 18:00
        $this->assertSame(0, $this->outreach()->sendDue());

        $this->travelTo(CarbonImmutable::parse('2027-02-02 10:00', 'Asia/Karachi'));
        $this->outreach()->saveSettings([...$this->outreach()->settings(), 'daily_limit' => 2]);
        $more = collect(range(1, 4))->map(fn () => $this->prospect());
        $this->outreach()->queueIntro($more, $this->intro(), null);
        MarketingMessage::query()->update(['send_after' => now()->subMinute()]);
        $this->assertSame(2, $this->outreach()->sendDue(10));
        $this->assertSame(0, $this->outreach()->sendDue(10));
        $this->assertSame(3, $this->outreach()->waiting());
    }

    public function test_follow_up_after_four_days_in_same_thread_and_only_once(): void
    {
        $p = $this->prospect();
        $this->outreach()->queueIntro([$p], $this->intro(), null);
        $this->outreach()->sendDue();
        $first = MarketingMessage::query()->firstOrFail();

        $this->assertSame(0, $this->outreach()->queueFollowUps());
        $this->travel(4)->days();
        $this->travelTo(now()->setTimezone('Asia/Karachi')->setTime(11, 0)); // Friday 11:00
        $this->assertSame(1, $this->outreach()->queueFollowUps());
        $this->assertSame(0, $this->outreach()->queueFollowUps());

        $f = MarketingMessage::query()->where('kind', 'follow_up')->firstOrFail();
        $this->assertSame('Re: '.$first->subject, $f->subject);
        $this->assertSame($first->message_id, $f->in_reply_to);
        $this->outreach()->sendDue();
        $mail = $this->sentMails()[1];
        $this->assertSame('<'.$first->message_id.'>', $mail->getHeaders()->get('In-Reply-To')->getBodyAsString());
        $this->assertNull($p->fresh()->follow_up_at);
    }

    public function test_reply_from_inbox_is_matched_and_cancels_follow_up(): void
    {
        $p = $this->prospect();
        $this->outreach()->queueIntro([$p], $this->intro(), null);
        $this->outreach()->sendDue();
        $sent = MarketingMessage::query()->firstOrFail();
        // A follow-up already waiting.
        $p->messages()->create(['direction' => 'out', 'kind' => 'follow_up', 'subject' => 'Re: x', 'body' => 'x', 'status' => 'queued', 'send_after' => now()->addHour()]);

        $fake = new FakeMailbox([
            $this->mail(1, ['in_reply_to' => "<{$sent->message_id}>", 'from' => 'someone-else@gmail.test', 'text' => "Yes please send details.\n\nOn Mon, 1 Feb wrote:\n> Assalam o Alaikum"]),
            $this->mail(2, ['from' => 'newsletter@shop.test', 'text' => 'Sale!']),
        ]);
        $r = $this->inbox($fake)->check();

        $this->assertTrue($r['ok']);
        $this->assertSame(1, $r['found']);
        $p->refresh();
        $this->assertSame('replied', $p->status);
        $this->assertSame(1, $p->unread_replies);
        $this->assertNull($p->follow_up_at);
        $this->assertSame('cancelled', $p->messages()->where('kind', 'follow_up')->value('status'));
        $reply = $p->messages()->where('direction', 'in')->firstOrFail();
        $this->assertSame('Yes please send details.', MarketingInbox::newText($reply->body));
        $this->assertSame(['validity' => 7, 'uid' => 2], app(PlatformSettings::class)->get('marketing.inbox_state'));

        // Next check: only newer mail is asked for, and the same email is never taken twice.
        $this->inbox($fake)->check();
        $this->assertSame(2, $fake->lastAfter);
        $this->assertSame(1, $p->messages()->where('direction', 'in')->count());
        $this->assertFalse($this->inbox($fake)->take($this->mail(1, ['in_reply_to' => "<{$sent->message_id}>"])));
    }

    public function test_reply_matched_by_sender_email_and_stop_word_unsubscribes(): void
    {
        $p = $this->prospect(['status' => 'contacted']);
        $this->assertTrue($this->inbox(new FakeMailbox([]))->take($this->mail(5, ['from' => strtoupper($p->email), 'text' => "Stop\n> earlier"])));
        $this->assertSame('unsubscribed', $p->fresh()->status);

        // A school that was never emailed is not matched by address.
        $n = $this->prospect();
        $this->assertFalse($this->inbox(new FakeMailbox([]))->take($this->mail(6, ['from' => $n->email])));
    }

    public function test_bounce_marks_school_and_stops_emails(): void
    {
        $p = $this->prospect();
        $this->outreach()->queueIntro([$p], $this->intro(), null);
        $this->outreach()->sendDue();
        $sent = MarketingMessage::query()->firstOrFail();

        $ok = $this->inbox(new FakeMailbox([]))->take($this->mail(9, [
            'from' => 'MAILER-DAEMON@mx.hostinger.test', 'subject' => 'Delivery Status Notification (Failure)',
            'text' => "Address not found.\nMessage-ID: <{$sent->message_id}>",
        ]));

        $this->assertTrue($ok);
        $this->assertSame('bounced', $p->fresh()->status);
        $this->assertFalse($p->fresh()->canEmail());
        $this->assertSame('bounce', $p->messages()->where('direction', 'in')->value('kind'));
    }

    public function test_inbox_not_configured_says_so(): void
    {
        config(['mail.mailers.smtp.password' => null]);
        $r = $this->inbox(new FakeMailbox([]))->check();
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('not set', $r['message']);
    }

    public function test_manual_reply_sends_at_once_in_thread_and_clears_unread(): void
    {
        $p = $this->prospect(['status' => 'replied']);
        $p->forceFill(['unread_replies' => 2])->save();
        $p->messages()->create(['direction' => 'in', 'kind' => 'reply', 'subject' => 'Re: TaleemERP for your school', 'body' => 'Tell me more', 'message_id' => 'abc@gmail.test', 'status' => 'received', 'received_at' => now()]);

        $this->actingAs($this->superAdmin())->get("/admin/marketing/prospects/{$p->id}")->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/marketing/show')->has('messages', 1));
        $this->assertSame(0, $p->fresh()->unread_replies);

        // Outside working hours on purpose: a reply you write goes straight away.
        $this->travelTo(CarbonImmutable::parse('2027-02-01 22:00', 'Asia/Karachi'));
        $this->post("/admin/marketing/prospects/{$p->id}/reply", ['body' => 'Here is the demo link.'])->assertSessionHasNoErrors();

        $m = $p->messages()->where('kind', 'manual')->firstOrFail();
        $this->assertSame('sent', $m->status);
        $this->assertSame('Re: TaleemERP for your school', $m->subject);
        [$mail] = $this->sentMails();
        $this->assertSame('<abc@gmail.test>', $mail->getHeaders()->get('In-Reply-To')->getBodyAsString());
        $this->assertSame(0, $this->outreach()->sentToday()); // replies don't use the daily limit
    }

    public function test_unsubscribe_page_and_one_click(): void
    {
        $p = $this->prospect(['status' => 'contacted']);
        $p->messages()->create(['direction' => 'out', 'kind' => 'follow_up', 'subject' => 'Re: x', 'body' => 'x', 'status' => 'queued', 'send_after' => now()]);

        $this->get("/unsubscribe/{$p->unsubscribe_token}")->assertOk()->assertSee($p->school_name);
        $this->assertSame('contacted', $p->fresh()->status); // just opening the link changes nothing

        // Gmail's one-click (no CSRF token, no session).
        $this->post("/unsubscribe/{$p->unsubscribe_token}", ['List-Unsubscribe' => 'One-Click'])->assertOk();
        $this->assertSame('unsubscribed', $p->fresh()->status);
        $this->assertSame('cancelled', $p->messages()->value('status'));
        $this->assertSame(0, $this->outreach()->sendDue());

        $this->get('/unsubscribe/not-a-real-token')->assertNotFound();
    }

    public function test_templates_and_settings_save(): void
    {
        $this->actingAs($this->superAdmin());
        $this->post('/admin/marketing/templates', ['name' => 'Mine', 'kind' => 'intro', 'subject' => 'Hi {name}', 'body' => 'Short.', 'is_default' => true])->assertSessionHasNoErrors();
        $this->assertSame('Mine', MarketingTemplate::query()->where('kind', 'intro')->where('is_default', true)->sole()->name);

        $follow = MarketingTemplate::query()->where('kind', 'follow_up')->sole();
        $this->delete("/admin/marketing/templates/{$follow->id}")->assertStatus(422);

        $this->put('/admin/marketing/settings', [
            'sender_name' => 'Usman', 'daily_limit' => 25, 'follow_up' => false, 'follow_up_days' => 5,
            'send_from' => '10:00', 'send_to' => '17:00', 'read_replies' => true, 'style' => 'tracked', 'imap_host' => 'imap.hostinger.com', 'imap_port' => 993,
        ])->assertSessionHasNoErrors();
        $s = $this->outreach()->settings();
        $this->assertSame([25, false, '10:00'], [(int) $s['daily_limit'], (bool) $s['follow_up'], $s['send_from']]);
        $this->assertSame('Usman', $this->outreach()->senderName());
        $this->assertSame('tracked', $s['style']);

        $this->put('/admin/marketing/settings', [...$s, 'send_from' => '18:00', 'send_to' => '09:00'])->assertSessionHasErrors('send_to');
    }

    public function test_email_has_html_copy_with_open_pixel_and_tracked_link(): void
    {
        $this->outreach()->saveSettings(['style' => 'tracked']);
        $p = $this->prospect();
        $this->outreach()->queueIntro([$p], $this->intro(), null);
        $this->outreach()->sendDue();
        $m = MarketingMessage::query()->firstOrFail();
        $this->assertSame(40, strlen((string) $m->track_token));

        [$mail] = $this->sentMails();
        $this->assertStringContainsString($p->school_name, $mail->getTextBody());
        $html = (string) $mail->getHtmlBody();
        $this->assertStringContainsString('/m/o/'.$m->track_token.'.gif', $html);
        $this->assertStringContainsString('/m/c/'.$m->track_token.'"', $html);
        $this->assertStringContainsString('/unsubscribe/'.$p->unsubscribe_token, $html);
        $this->assertStringContainsString(e($p->school_name), $html);
    }

    public function test_personal_style_is_default_plain_text_without_bulk_headers(): void
    {
        $p = $this->prospect();
        $this->outreach()->queueIntro([$p], $this->intro(), null);
        $this->outreach()->sendDue();

        [$mail] = $this->sentMails();
        $this->assertSame('personal', $this->outreach()->settings()['style']);
        $this->assertNull($mail->getHtmlBody());
        $this->assertNull($mail->getHeaders()->get('List-Unsubscribe'));
        $this->assertNull($mail->getHeaders()->get('List-Unsubscribe-Post'));
        $this->assertStringNotContainsString('http', $mail->getTextBody());
        $this->assertStringContainsString('reply "stop"', $mail->getTextBody());
        $this->assertNull(MarketingMessage::query()->value('track_token'));
        // Old saved settings (before "style" existed) fall back to personal.
        app(PlatformSettings::class)->set('marketing.settings', ['track' => true, 'daily_limit' => 30]);
        $this->assertSame(['personal', 30], [$this->outreach()->settings()['style'], (int) $this->outreach()->settings()['daily_limit']]);
    }

    public function test_open_pixel_counts_opens_without_cookies(): void
    {
        $this->outreach()->saveSettings(['style' => 'tracked']);
        $p = $this->prospect();
        $this->outreach()->queueIntro([$p], $this->intro(), null);
        $this->outreach()->sendDue();
        $m = MarketingMessage::query()->firstOrFail();

        // Straight after sending: a mail scanner, not a person.
        $r = $this->get("/m/o/{$m->track_token}.gif")->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->assertSame([], $r->headers->getCookies());
        $this->assertNull($m->fresh()->opened_at);

        $this->travel(10)->minutes();
        $this->get("/m/o/{$m->track_token}.gif")->assertOk();
        $this->travel(1)->hours();
        $this->get("/m/o/{$m->track_token}.gif")->assertOk();

        $m->refresh();
        $this->assertSame(2, $m->open_count);
        $this->assertTrue($m->last_opened_at->gt($m->opened_at));
        $this->assertNotNull($p->fresh()->opened_at);

        // Unknown token: same image, nothing recorded, nothing revealed.
        $this->get('/m/o/'.str_repeat('a', 40).'.gif')->assertOk()->assertHeader('Content-Type', 'image/gif');
    }

    public function test_click_records_and_goes_to_website(): void
    {
        $this->outreach()->saveSettings(['style' => 'tracked']);
        $p = $this->prospect();
        $this->outreach()->queueIntro([$p], $this->intro(), null);
        $this->outreach()->sendDue();
        $m = MarketingMessage::query()->firstOrFail();

        $this->get("/m/c/{$m->track_token}")->assertRedirect('https://taleemerp.net/');
        $m->refresh();
        $this->assertSame(1, $m->click_count);
        $this->assertNotNull($m->opened_at); // a click means it was opened
        $this->assertNotNull($p->fresh()->clicked_at);

        $this->get('/m/c/nope')->assertRedirect('https://taleemerp.net/');

        $stats = $this->outreach()->stats();
        $this->assertSame([1, 1, 1, 1, 0], [$stats['sent'], $stats['delivered'], $stats['opened'], $stats['clicked'], $stats['replied']]);
    }

    public function test_conversation_shows_delivered_after_two_hours_and_bounce(): void
    {
        $this->outreach()->saveSettings(['style' => 'tracked']);
        $p = $this->prospect();
        $this->outreach()->queueIntro([$p], $this->intro(), null);
        $this->outreach()->sendDue();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get("/admin/marketing/prospects/{$p->id}")
            ->assertInertia(fn ($page) => $page->where('messages.0.delivered', false)->where('messages.0.tracked', true)->missing('messages.0.track_token'));
        $this->travel(3)->hours();
        $this->get("/admin/marketing/prospects/{$p->id}")->assertInertia(fn ($page) => $page->where('messages.0.delivered', true));

        $sent = MarketingMessage::query()->firstOrFail();
        $this->inbox(new FakeMailbox([]))->take($this->mail(3, ['from' => 'mailer-daemon@x.test', 'text' => "Failed <{$sent->message_id}>"]));
        $this->get("/admin/marketing/prospects/{$p->id}")->assertInertia(fn ($page) => $page->where('messages.0.bounced', true)->where('messages.0.delivered', false));
        $this->assertSame(1, $this->outreach()->stats()['bounced']);
    }

    private function inbox(MarketingMailbox $box): MarketingInbox
    {
        return new MarketingInbox(app(PlatformSettings::class), $this->outreach(), $box);
    }

    private function mail(int $uid, array $over = []): array
    {
        return [
            'uid' => $uid, 'message_id' => "<in-{$uid}@gmail.test>", 'in_reply_to' => null, 'references' => [], 'from' => 'x@gmail.test',
            'subject' => 'Re: TaleemERP', 'text' => 'Hello', 'date' => now()->toDateTimeString(), 'failed_recipients' => null, ...$over,
        ];
    }
}

class FakeMailbox implements MarketingMailbox
{
    public ?int $lastAfter = null;

    public function __construct(private array $mails) {}

    public function uidValidity(): ?int
    {
        return 7;
    }

    public function fetch(int $afterUid, CarbonInterface $since): array
    {
        $this->lastAfter = $afterUid;

        return array_values(array_filter($this->mails, fn ($m) => $m['uid'] > $afterUid));
    }
}
