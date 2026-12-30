<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\SmsPhone;
use App\Models\Marketing\MarketingMessage;
use App\Models\Marketing\MarketingProspect;
use App\Models\Marketing\MarketingTemplate;
use App\Modules\Communication\MessagingService;
use App\Modules\Marketing\Outreach;
use App\Modules\Marketing\OutreachSms;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/** Marketing in English and Urdu. */
class MarketingUrduTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Asia/Karachi')); // Monday, in working hours
        Http::fake();
        config(['mail.from.address' => 'info@taleemerp.net', 'app.url' => 'https://taleemerp.net']);
        $this->actingAs($this->superAdmin());
        app(Outreach::class)->saveSettings(['sender_name' => 'Zubair']);
    }

    public function test_every_starter_template_has_urdu(): void
    {
        $this->assertSame(4, MarketingTemplate::query()->whereNotNull('body_ur')->count());
        foreach (MarketingTemplate::query()->get() as $t) {
            preg_match_all('/\{[a-z]+\}/', $t->body, $en);
            preg_match_all('/\{[a-z]+\}/', $t->body_ur, $ur);
            // The Urdu says "your school" instead of the name, as one would write it by hand.
            $this->assertSame([], array_diff($en[0], $ur[0], ['{school}']), $t->name);
        }
        // The Urdu SMS stays within 2 parts with long names.
        $sms = app(Outreach::class)->render($this->template('sms'), $this->school(['school_name' => 'City Grammar School', 'contact_name' => 'Mr. Ahmed Raza']), 'ur');
        $this->assertSame(2, MessagingService::segments($sms['body']));
        $this->assertStringContainsString('السلام علیکم Mr. Ahmed Raza', $sms['body']);
        $this->assertStringContainsString('کیا آپ کو یہ دکھانے کے لیے 10 منٹ مل سکتے ہیں؟', $sms['body']);
        $this->assertStringNotContainsString('City Grammar School', $sms['body']);
        $this->assertSame(1, MessagingService::segments(app(Outreach::class)->render($this->template('sms'), $this->school(['email' => 'd@x.test', 'contact_name' => 'Mr. Ahmed Raza']))['body']));
    }

    public function test_one_email_has_both_languages(): void
    {
        $p = $this->school();
        $this->send('intro', [$p], 'both');
        $m = $p->messages()->sole();
        $this->assertSame('both', $m->lang);
        $this->assertSame('Question about City School | City School کے بارے میں ایک سوال', $m->subject);
        $this->assertLessThan(mb_strpos($m->body, 'السلام علیکم جناب،'), mb_strpos($m->body, 'Assalam-o-Alaikum Sir/Madam,'));
        $this->assertSame(1, app(Outreach::class)->sendDue());
        $text = $this->mail()->getTextBody();
        $this->assertStringContainsString('just reply "stop"', $text);
        $this->assertStringContainsString('جواب میں صرف "stop" لکھ دیں', $text);
        // Marks for the direction only on the Urdu lines, and not in what is kept.
        $this->assertStringContainsString("\u{200F}السلام علیکم جناب،\u{200F}", $text);
        $this->assertStringContainsString("\nRegards,\nZubair", $text);
        $this->assertStringNotContainsString("\u{200F}", $m->fresh()->body);

        // The follow-up comes in both as well.
        $this->travel(5)->days();
        $this->assertSame(1, app(Outreach::class)->queueFollowUps());
        $f = $p->messages()->latest('id')->first();
        $this->assertSame(['follow_up', 'both'], [$f->kind, $f->lang]);
        $this->assertStringContainsString('پچھلی ای میل', $f->body);
    }

    public function test_the_tracked_email_shows_urdu_from_right_to_left(): void
    {
        app(Outreach::class)->saveSettings(['style' => 'tracked']);
        $this->send('intro', [$this->school()], 'both');
        app(Outreach::class)->sendDue();
        $html = $this->mail()->getHtmlBody();
        $this->assertStringContainsString('<p dir="rtl" lang="ur"', $html);
        $this->assertStringContainsString('<p style="margin:0 0 14px">Assalam-o-Alaikum', $html);
    }

    public function test_who_got_english_can_get_urdu_once(): void
    {
        $old = $this->school();
        $this->send('intro', [$old], 'en');
        app(Outreach::class)->sendDue();
        $new = $this->school(['school_name' => 'New School', 'email' => 'new@x.test']);
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->where('items.data', fn ($rows) => collect($rows)->mapWithKeys(fn ($r) => [$r['school_name'] => [$r['send']['email'], $r['got']]])->all()
            == ['City School' => [['ur'], ['en']], 'New School' => [['en', 'ur'], []]]));

        // Both ticked: the old one gets only the Urdu, the new one both.
        $this->send('intro', [$old, $new], 'both');
        $this->assertSame(['en', 'ur'], $old->messages()->orderBy('id')->pluck('lang')->all());
        $this->assertSame('City School کے بارے میں ایک سوال', $old->messages()->latest('id')->value('subject'));
        $this->assertSame(['both'], $new->messages()->pluck('lang')->all());
        $this->assertSame('contacted', $old->fresh()->status);
        $this->send('intro', [$old, $new], 'both'); // nothing more
        $this->assertSame(3, MarketingMessage::query()->count());

        // It answers before the Urdu goes out: then it is not sent.
        $old->forceFill(['status' => 'replied', 'replied_at' => now()])->save();
        $this->travel(1)->hours();
        $this->assertSame(1, app(Outreach::class)->sendDue());
        $this->assertSame('cancelled', $old->messages()->latest('id')->value('status'));
        $this->assertSame([], $old->fresh()->mayGet('email'));
    }

    public function test_two_sms_a_minute_apart(): void
    {
        $svc = app(OutreachSms::class);
        $c = $svc->connection();
        app(TenantContext::class)->runAs($svc->account(), fn () => (new SmsPhone(['provider_id' => $c->id, 'name' => 'My phone']))->forceFill(['token_hash' => str_repeat('a', 64), 'last_seen_at' => now()])->save());
        $p = $this->school(['email' => null, 'phone' => '0300-1234567', 'sms_ok' => true]);
        $twin = $this->school(['school_name' => 'Same owner', 'email' => 't@x.test', 'phone' => '0300-1234567', 'sms_ok' => true]);
        $this->send('sms', [$p, $twin], 'both');
        $this->assertSame(['en', 'ur'], MarketingMessage::query()->orderBy('id')->pluck('lang')->all()); // once to each number
        $at = MarketingMessage::query()->orderBy('id')->pluck('send_after');
        $this->assertEqualsWithDelta(1, $at[0]->diffInMinutes($at[1]), 0.01);
        $this->travel(5)->minutes();
        $this->assertSame(2, app(Outreach::class)->sendDue());
        $bodies = Message::query()->withoutGlobalScopes()->orderBy('id')->pluck('body');
        $this->assertStringStartsWith('Assalam-o-Alaikum', $bodies[0]);
        $this->assertStringStartsWith('السلام علیکم', $bodies[1]);
        $this->assertSame(['en', 'ur'], $p->fresh()->got());
    }

    public function test_a_template_without_urdu_and_the_form(): void
    {
        $t = $this->template('intro');
        $row = ['name' => 'Mine', 'kind' => 'intro', 'subject' => 'Hello', 'body' => 'Hello {name}', 'is_default' => false];
        $this->put("/admin/marketing/templates/{$t->id}", [...$row, 'subject_ur' => '', 'body_ur' => ''])->assertSessionHasNoErrors();
        $p = $this->school();
        $this->post('/admin/marketing/send', ['ids' => [$p->id], 'template_id' => $t->id, 'lang' => 'both'])->assertSessionHasErrors('template_id');
        $this->post('/admin/marketing/send', ['ids' => [$p->id], 'template_id' => $t->id, 'lang' => 'de'])->assertSessionHasErrors('lang');
        $this->post('/admin/marketing/send', ['ids' => [$p->id], 'template_id' => $t->id])->assertSessionHasNoErrors();
        $this->assertSame('en', $p->messages()->sole()->lang);
        $this->put("/admin/marketing/templates/{$t->id}", [...$row, 'subject_ur' => 'سلام', 'body_ur' => 'سلام {name}'])->assertSessionHasNoErrors();
        $this->assertSame('سلام {name}', $t->fresh()->body_ur);
        $this->post('/admin/marketing/templates', ['name' => 'S', 'kind' => 'sms', 'body' => 'x', 'body_ur' => str_repeat('س', 336)])->assertSessionHasErrors('body_ur');
    }

    public function test_the_language_of_a_text_written_by_hand(): void
    {
        $this->assertSame('en', Outreach::langOf("Salam Sir, may I come on Tuesday?\nZubair"));
        $this->assertSame('ur', Outreach::langOf("السلام علیکم Mr. Ahmed Raza Khan sahib\nZubair"));
        $this->assertSame('both', Outreach::langOf("May I come on Tuesday?\n\nکیا میں منگل کو آ جاؤں؟"));
        $this->assertSame('ur', Outreach::langOf('TaleemERP میں فیس اور حاضری ایک جگہ رہتی ہے۔'));
    }

    private function school(array $attrs = []): MarketingProspect
    {
        return MarketingProspect::query()->create(['school_name' => 'City School', 'email' => 'c@x.test', 'status' => 'new', ...$attrs]);
    }

    private function template(string $kind): MarketingTemplate
    {
        return MarketingTemplate::query()->where('kind', $kind)->where('is_default', true)->firstOrFail();
    }

    private function send(string $kind, array $to, string $lang): void
    {
        $this->post('/admin/marketing/send', ['ids' => collect($to)->pluck('id')->all(), 'template_id' => $this->template($kind)->id, 'lang' => $lang])->assertSessionHasNoErrors();
    }

    private function mail(): Email
    {
        return collect(iterator_to_array(app('mailer')->getSymfonyTransport()->messages()))->last()->getOriginalMessage();
    }
}
