<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use App\Models\Communication\MessageProvider;
use App\Models\Institution;
use App\Models\Marketing\MarketingMessage;
use App\Models\Marketing\MarketingProspect;
use App\Models\Marketing\MarketingTemplate;
use App\Models\User;
use App\Modules\Marketing\Outreach;
use App\Modules\Marketing\OutreachSms;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Marketing for schools that gave a mobile number but no email. */
class MarketingSmsTest extends TestCase
{
    private Institution $own;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'Asia/Karachi')); // Monday, in working hours
        Http::fake();
        [$this->own] = $this->makeInstitution('Noor Academy', 'noor');
        $this->admin = $this->superAdmin();
        $this->actingAs($this->admin);
    }

    public function test_an_email_or_a_mobile_number_is_enough(): void
    {
        $add = fn (array $d) => $this->post('/admin/marketing/prospects', ['school_name' => 'City School', ...$d]);
        $add(['email' => '', 'phone' => '0300 1234567', 'sms_ok' => true])->assertSessionHasNoErrors();
        $p = MarketingProspect::query()->firstOrFail();
        $this->assertSame([null, '+923001234567', true, true, false], [$p->email, $p->sms_to, $p->sms_ok, $p->canSms(), $p->canEmail()]);
        $add(['email' => '', 'phone' => ''])->assertSessionHasErrors('email');
        $add(['email' => '', 'phone' => '042-35761999'])->assertSessionHasErrors('phone'); // a landline gets no SMS
        $add(['email' => 'a@b.test', 'phone' => '042-35761999'])->assertSessionHasNoErrors();
        $add(['email' => 'c@b.test', 'phone' => '042-35761999', 'sms_ok' => true])->assertSessionHasErrors('phone');
        $add(['email' => '', 'phone' => '+92 300 1234567'])->assertSessionHasErrors('phone'); // on the list already
        $add(['email' => 'only@mail.test'])->assertSessionHasNoErrors();
        $add(['email' => '', 'phone' => '0311-1111111'])->assertSessionHasNoErrors(); // two without an email

        $this->get('/admin/marketing?search=0300-123')->assertInertia(fn (Assert $a) => $a->has('items.data', 1)->where('items.data.0.can_sms', true)->where('items.data.0.can_email', false));
        // Editing keeps its own number, and a changed number is followed.
        $this->put("/admin/marketing/prospects/{$p->id}", ['school_name' => 'City', 'email' => '', 'phone' => '0300-1234567', 'sms_ok' => false])->assertSessionHasNoErrors();
        $this->assertFalse($p->fresh()->canSms());
    }

    public function test_import_takes_rows_with_only_a_mobile_number(): void
    {
        $csv = "School,Owner,Email,Mobile,City,Agreed\nOne,Ali,,0300-1112223,Lahore,yes\nTwo,Bilal,,0300-1112224,Lahore,\nThree,,,042-111,Lahore,yes\nFour,,,03001112223,Lahore,yes\nFive,,five@x.test,,Lahore,yes\n";
        $this->post('/admin/marketing/prospects/import', ['file' => UploadedFile::fake()->createWithContent('list.csv', $csv)])->assertSessionHasNoErrors();
        $this->assertSame(['One' => true, 'Two' => false, 'Five' => false], MarketingProspect::query()->orderBy('id')->get()->mapWithKeys(fn ($p) => [$p->school_name => $p->canSms()])->all());
    }

    public function test_the_phone_must_be_chosen_and_confirmed(): void
    {
        $this->makeInstitution('Customer School', 'customer'); // no SMS connection
        $provider = $this->connect();
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->has('smsSenders', 1)->where('smsSenders.0.name', 'Noor Academy')->where('sending.sms_ready', false));
        $save = fn (array $d) => $this->put('/admin/marketing/settings', [...app(Outreach::class)->settings(), ...$d]);
        $save(['sms_institution_id' => $this->own->id])->assertSessionHasErrors('sms_own');
        $save(['sms_institution_id' => Institution::query()->where('slug', 'customer')->value('id'), 'sms_own' => true])->assertSessionHasErrors('sms_institution_id');
        $save(['sms_institution_id' => $this->own->id, 'sms_own' => true, 'sms_daily_limit' => 51])->assertSessionHasErrors('sms_daily_limit');
        $this->assertNull(app(Outreach::class)->settings()['sms_institution_id']);
        $save(['sms_institution_id' => $this->own->id, 'sms_own' => true])->assertSessionHasNoErrors();
        $save(['daily_limit' => 30])->assertSessionHasNoErrors(); // not asked again
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->where('sending.sms_ready', true)->where('settings.sms_institution_id', $this->own->id));
        // Switched off in the school: nothing goes out any more.
        $this->inOwn(fn () => $provider->forceFill(['is_active' => false])->save());
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->where('sending.sms_ready', false));
    }

    public function test_the_intro_goes_by_sms_to_those_who_agreed_slowly(): void
    {
        $this->choose();
        app(Outreach::class)->saveSettings(['sms_daily_limit' => 2, 'sender_name' => 'Zubair']);
        $ok = collect([1, 2, 3])->map(fn ($n) => $this->school("School {$n}", "0300-000000{$n}"));
        $not = $this->school('Never asked', '0300-0000009', false);
        $mail = MarketingProspect::query()->create(['school_name' => 'Mail only', 'email' => 'm@x.test', 'status' => 'new']);
        $template = MarketingTemplate::query()->where('kind', 'sms')->firstOrFail();
        $this->post('/admin/marketing/send', ['ids' => [...$ok->pluck('id'), $not->id, $mail->id], 'template_id' => $template->id])->assertSessionHasNoErrors();
        $this->assertSame(3, MarketingMessage::query()->where('channel', 'sms')->where('status', 'queued')->count());
        $this->assertSame(['new', 'new'], [$not->fresh()->status, $mail->fresh()->status]);
        $times = MarketingMessage::query()->orderBy('id')->pluck('send_after');
        $this->assertGreaterThanOrEqual(7, $times[0]->diffInMinutes($times[1]));

        $this->travel(1)->hours();
        $this->assertSame(2, app(Outreach::class)->sendDue());
        $this->assertSame(0, app(Outreach::class)->sendDue()); // two a day
        $sms = $this->inOwn(fn () => Message::query()->orderBy('id')->get());
        $this->assertSame(['+923000000001', '+923000000002'], $sms->pluck('to')->all());
        $this->assertSame("Assalam-o-Alaikum Sir/Madam. TaleemERP keeps fees, attendance and results of a school in one place. May I show it to School 1 for 10 minutes?\nZubair", $sms[0]->body);
        $this->assertSame('marketing', $this->inOwn(fn () => MessageBatch::query()->first()->source));
        $this->assertSame(['contacted', 'contacted', 'queued'], $ok->map(fn ($p) => $p->fresh()->status)->all());
        $this->assertSame([0, 0], [app(Outreach::class)->sentToday(), Message::query()->withoutGlobalScopes()->where('institution_id', '!=', $this->own->id)->count()]);

        // No email follow-up is planned for them.
        $this->travel(10)->days();
        $this->assertSame(0, app(Outreach::class)->queueFollowUps());
        // The one who said no meanwhile is not texted.
        $this->put("/admin/marketing/prospects/{$ok[2]->id}", ['school_name' => 'School 3', 'email' => '', 'phone' => '0300-0000003', 'sms_ok' => true, 'status' => 'not_interested'])->assertSessionHasNoErrors();
        $this->assertSame(0, app(Outreach::class)->sendDue());
    }

    public function test_the_conversation_shows_what_the_phone_did(): void
    {
        $this->choose();
        $p = $this->school('City School', '0300-1234567');
        $text = fn (string $b) => $this->post("/admin/marketing/prospects/{$p->id}/sms", ['body' => $b]);
        $text('Salam, may I come on Tuesday?')->assertSessionHasNoErrors();
        $m = $p->messages()->firstOrFail();
        $this->assertSame(['sms', 'handed', 'contacted'], [$m->channel, $m->status, $p->fresh()->status]);
        $set = fn (array $v) => Message::query()->withoutGlobalScopes()->whereKey($p->messages()->latest('id')->value('sms_id'))->update($v);
        $status = function () use ($p) {
            $this->get("/admin/marketing/prospects/{$p->id}")->assertOk()->assertInertia(fn (Assert $a) => $a->where('smsReady', true)->has('smsTexts', 1));

            return $p->messages()->latest('id')->value('status');
        };
        $set(['status' => 'sent', 'sent_at' => now()]);
        $this->assertSame('sent', $status());
        $set(['status' => 'delivered']);
        $this->assertSame('delivered', $status());

        // Failed, and nothing else reached them: they are "not contacted" again.
        $q = $this->school('Other', '0300-7654321');
        $this->post("/admin/marketing/prospects/{$q->id}/sms", ['body' => 'Hello']);
        Message::query()->withoutGlobalScopes()->where('to', '+923007654321')->update(['status' => 'failed', 'error' => 'No balance']);
        app(OutreachSms::class)->sync();
        $this->assertSame(['new', 'No balance'], [$q->fresh()->status, $q->messages()->value('error')]);
        $this->post("/admin/marketing/prospects/{$q->id}/sms", ['body' => 'Hello again']);
        Message::query()->withoutGlobalScopes()->where('status', 'queued')->update(['status' => 'expired']);
        app(OutreachSms::class)->sync();
        $this->assertStringContainsString('phone was off', $q->messages()->latest('id')->value('error'));
    }

    public function test_no_sms_without_agreement_or_after_a_no(): void
    {
        $p = $this->school('City School', '0300-1234567', false);
        $send = fn () => $this->post("/admin/marketing/prospects/{$p->id}/sms", ['body' => 'Hello']);
        $send()->assertSessionHasErrors('body');
        $p->forceFill(['sms_ok' => true])->save();
        $send()->assertSessionHasErrors('body'); // no phone chosen
        $this->choose();
        $p->forceFill(['status' => 'unsubscribed'])->save();
        $send()->assertSessionHasErrors('body');
        $this->postJson("/admin/marketing/prospects/{$p->id}/opened", ['via' => 'whatsapp', 'body' => 'Hello'])->assertStatus(422);
        $this->assertSame(0, MarketingMessage::query()->count());
        $this->assertSame(0, Message::query()->withoutGlobalScopes()->count());
    }

    public function test_opened_in_whatsapp_is_noted_and_stops_the_automatic_first_sms(): void
    {
        $this->choose();
        $p = $this->school('City School', '0300-1234567');
        $this->post('/admin/marketing/send', ['ids' => [$p->id], 'template_id' => MarketingTemplate::query()->where('kind', 'sms')->value('id')]);
        $this->post("/admin/marketing/prospects/{$p->id}/opened", ['via' => 'whatsapp', 'body' => 'Salam'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 'manual'], $p->messages()->orderBy('id')->pluck('status')->all());
        $this->assertSame('contacted', $p->fresh()->status);
        $this->travel(1)->hours();
        $this->assertSame(0, app(Outreach::class)->sendDue());
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->where('stats.texted', 1)->where('stats.sent', 0));
        $this->post("/admin/marketing/prospects/{$p->id}/opened", ['via' => 'telegram', 'body' => 'x y'])->assertSessionHasErrors('via');
    }

    public function test_writing_by_hand_replaces_the_waiting_intro(): void
    {
        $this->choose();
        $p = $this->school('City School', '0300-1234567');
        $this->post('/admin/marketing/send', ['ids' => [$p->id], 'template_id' => MarketingTemplate::query()->where('kind', 'sms')->value('id')]);
        $this->post("/admin/marketing/prospects/{$p->id}/sms", ['body' => 'Salam'])->assertSessionHasNoErrors();
        $this->travel(1)->hours();
        $this->assertSame(0, app(Outreach::class)->sendDue());
        $this->assertSame(1, Message::query()->withoutGlobalScopes()->count());
        $this->assertSame(['cancelled', 'handed'], $p->messages()->orderBy('id')->pluck('status')->all());
    }

    public function test_an_owner_with_two_schools_gets_one_sms(): void
    {
        $this->choose();
        $a = $this->school('First', '0300-1234567');
        $b = MarketingProspect::query()->create(['school_name' => 'Second', 'email' => 's@x.test', 'phone' => '0300-1234567', 'sms_ok' => true, 'status' => 'new']);
        $this->post('/admin/marketing/send', ['ids' => [$a->id, $b->id], 'template_id' => MarketingTemplate::query()->where('kind', 'sms')->value('id')])->assertSessionHasNoErrors();
        $this->assertSame(1, MarketingMessage::query()->count());
    }

    public function test_schools_cannot_use_it(): void
    {
        $p = $this->school('City School', '0300-1234567');
        [, $owner] = $this->makeInstitution('Other', 'other');
        $this->actingAs($owner)->post("/admin/marketing/prospects/{$p->id}/sms", ['body' => 'Hello'])->assertNotFound();
        $this->actingAs($owner)->post("/admin/marketing/prospects/{$p->id}/opened", ['via' => 'whatsapp', 'body' => 'Hello'])->assertNotFound();
    }

    private function school(string $name, string $phone, bool $agreed = true): MarketingProspect
    {
        return MarketingProspect::query()->create(['school_name' => $name, 'phone' => $phone, 'sms_ok' => $agreed, 'status' => 'new']);
    }

    private function connect(): MessageProvider
    {
        return $this->inOwn(fn () => MessageProvider::query()->create(['driver' => 'taleem_phone', 'name' => 'My phone', 'is_active' => true, 'config' => []]));
    }

    private function choose(): void
    {
        $this->connect();
        app(Outreach::class)->saveSettings(['sms_institution_id' => $this->own->id]);
    }

    private function inOwn(callable $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->own, $fn);
    }
}
