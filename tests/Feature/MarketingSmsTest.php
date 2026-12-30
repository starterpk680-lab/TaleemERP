<?php

namespace Tests\Feature;

use App\Core\Settings\PlatformSettings;
use App\Core\Tenancy\TenantContext;
use App\Models\Communication\Message;
use App\Models\Communication\MessageBatch;
use App\Models\Communication\MessageProvider;
use App\Models\Communication\SmsPhone;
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

    /** Super Admin: get a code; SMS app: pair with it. Returns the phone's key. */
    private function pairOwnPhone(): string
    {
        $this->post('/admin/marketing/phone/pair')->assertSessionHasNoErrors();
        $pairing = session('pairing');
        $this->assertStringStartsWith('<svg', $pairing['qr']);

        return $this->postJson('/api/v1/gateway/pair', ['code' => $pairing['code'], 'device' => ['brand' => 'TECNO', 'model' => 'CN5'], 'sims' => [['slot' => 0, 'carrier' => 'Jazz']]])
            ->assertCreated()->assertJsonPath('school.name', config('app.name').' Marketing')->json('token');
    }

    public function test_the_super_admin_connects_his_own_phone_and_it_sends(): void
    {
        $this->schoolPhone(); // a school has one too
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->has('phones', 0)->missing('smsSenders')->where('sending.sms_ready', false));
        $token = $this->pairOwnPhone();
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->has('phones', 1)->where('phones.0.name', 'TECNO CN5')->where('phones.0.sims.0.carrier', 'Jazz')->where('sending.sms_ready', true));

        $p = $this->school('City School', '0300-1234567');
        $this->post("/admin/marketing/prospects/{$p->id}/sms", ['body' => 'Salam'])->assertSessionHasNoErrors();
        $this->post('/admin/marketing/phone/test', ['phone' => '123'])->assertSessionHasErrors('phone');
        $this->post('/admin/marketing/phone/test', ['phone' => '0333-1112223'])->assertSessionHasNoErrors();
        $jobs = $this->withToken($token)->postJson('/api/v1/gateway/jobs', ['limit' => 10])->assertOk()->json('jobs');
        $this->assertSame(['+923001234567', '+923331112223'], array_column($jobs, 'to'));
        $this->withToken($token)->postJson('/api/v1/gateway/report', ['results' => [['id' => $jobs[0]['id'], 'status' => 'delivered']]])->assertOk();
        $this->withToken($token)->postJson('/api/v1/gateway/heartbeat', ['battery' => 40])->assertOk()->assertJsonPath('active', true);
        $this->flushHeaders()->actingAs($this->admin);
        app(OutreachSms::class)->sync();
        $this->assertSame('delivered', $p->messages()->value('status'));

        // Pause, SIM, remove.
        $id = app(OutreachSms::class)->phones()->first()->id;
        $this->put("/admin/marketing/phone/{$id}", ['sim_slot' => 0, 'paused' => true])->assertSessionHasNoErrors();
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->where('phones.0.paused', true)->where('phones.0.sim_slot', 0)->where('sending.sms_ready', false));
        $this->delete("/admin/marketing/phone/{$id}")->assertSessionHasNoErrors();
        $this->assertCount(0, app(OutreachSms::class)->phones());
        $this->withToken($token)->postJson('/api/v1/gateway/jobs')->assertUnauthorized();
    }

    public function test_phones_of_schools_and_of_the_platform_never_meet(): void
    {
        $theirs = $this->schoolPhone();
        $this->pairOwnPhone();
        // The Super Admin's page neither shows nor reaches the phone of a school.
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->has('phones', 1)->where('phones.0.name', 'TECNO CN5'))->assertDontSee('School Samsung');
        $this->put("/admin/marketing/phone/{$theirs->id}", ['paused' => true])->assertNotFound();
        $this->delete("/admin/marketing/phone/{$theirs->id}")->assertNotFound();
        $p = $this->school('City School', '0300-1234567');
        $this->post("/admin/marketing/prospects/{$p->id}/sms", ['body' => 'Salam']);
        $this->assertSame(0, $this->inOwn(fn () => Message::query()->count()));

        // A setting saved with the first version, which used the phone of a school, does nothing.
        app(PlatformSettings::class)->set('marketing.settings', ['sms_institution_id' => $this->own->id]);
        $this->assertArrayNotHasKey('sms_institution_id', app(Outreach::class)->settings());

        // A school sees its own phone only, and not the other schools' either.
        [$other, $otherOwner] = $this->makeInstitution('Other', 'other');
        $owner = User::query()->withoutGlobalScopes()->where('institution_id', $this->own->id)->firstOrFail();
        $this->actingAs($owner)->get('/app/noor/communication/sms-settings')->assertOk()->assertSee('School Samsung')->assertDontSee('TECNO CN5');
        $this->actingAs($otherOwner)->get('/app/other/communication/sms-settings')->assertOk()->assertDontSee('School Samsung')->assertDontSee('TECNO CN5');
        $mine = app(OutreachSms::class)->phones()->first()->id;
        $this->actingAs($owner)->delete("/app/noor/communication/sms-phones/{$mine}")->assertNotFound();
        foreach (['post' => 'phone/pair', 'put' => "phone/{$mine}", 'delete' => "phone/{$mine}"] as $verb => $path) {
            $this->actingAs($owner)->{$verb}("/admin/marketing/{$path}")->assertNotFound();
        }
    }

    public function test_the_platforms_own_account_is_no_school(): void
    {
        $count = Institution::query()->count();
        $this->pairOwnPhone();
        $account = app(OutreachSms::class)->account();
        $this->assertSame($count, Institution::query()->count());
        $this->assertNull(Institution::query()->find($account->id));
        $this->get('/admin/institutions')->assertOk()->assertDontSee('_platform');
        $this->get("/admin/institutions/{$account->id}")->assertNotFound();
        $this->getJson('/api/v1/schools?q=Marketing')->assertDontSee('_platform');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['school' => '_platform', 'login' => $this->admin->email, 'password' => 'password', 'device_name' => 'x'])->assertUnprocessable();
        $this->get('/app/_platform')->assertDontSee('Marketing phone');
    }

    public function test_without_a_phone_the_intro_waits(): void
    {
        $this->choose();
        $p = $this->school('City School', '0300-1234567');
        $this->post('/admin/marketing/send', ['ids' => [$p->id], 'template_id' => MarketingTemplate::query()->where('kind', 'sms')->value('id')])->assertSessionHasNoErrors();
        app(TenantContext::class)->runAs(app(OutreachSms::class)->account(), fn () => SmsPhone::query()->delete());
        $this->travel(1)->hours();
        $this->assertSame(0, app(Outreach::class)->sendDue());
        $this->assertSame(['queued', 'queued'], [$p->fresh()->status, $p->messages()->value('status')]);
        $this->choose();
        $this->assertSame(1, app(Outreach::class)->sendDue());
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
        $sms = $this->ofPlatform(fn () => Message::query()->orderBy('id')->get());
        $this->assertSame(['+923000000001', '+923000000002'], $sms->pluck('to')->all());
        $this->assertSame("Assalam-o-Alaikum Sir/Madam. I made TaleemERP for schools: fees, attendance and results in one place. Can I have 10 minutes to show it to you?\nZubair", $sms[0]->body);
        $this->assertSame('marketing', $this->ofPlatform(fn () => MessageBatch::query()->first()->source));
        $this->assertSame(['contacted', 'contacted', 'queued'], $ok->map(fn ($p) => $p->fresh()->status)->all());
        $this->assertSame([0, 0], [app(Outreach::class)->sentToday(), $this->inOwn(fn () => Message::query()->count())]);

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

    public function test_whatsapp_is_checked_by_hand_and_kept(): void
    {
        $p = $this->school('City School', '0300-1234567');
        $off = $this->school('Star School', '0300-7654321');
        $off->forceFill(['status' => 'not_interested'])->save();
        $land = $this->school('Old School', '042-35761234');
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->where('toCheck.total', 1)->has('toCheck.schools', 1)->where('toCheck.schools.0.sms_to', '+923001234567'));

        $this->put("/admin/marketing/prospects/{$p->id}/whatsapp", [])->assertSessionHasErrors('on');
        $this->put("/admin/marketing/prospects/{$p->id}/whatsapp", ['on' => 'maybe'])->assertSessionHasErrors('on');
        $this->assertNull($p->fresh()->whatsapp);
        $this->putJson("/admin/marketing/prospects/{$land->id}/whatsapp", ['on' => true])->assertStatus(422);

        $this->put("/admin/marketing/prospects/{$p->id}/whatsapp", ['on' => true])->assertSessionHasNoErrors();
        $this->assertTrue($p->fresh()->whatsapp);
        $this->get('/admin/marketing')->assertInertia(fn (Assert $a) => $a->where('toCheck.total', 0));
        $this->get("/admin/marketing/prospects/{$p->id}")->assertInertia(fn (Assert $a) => $a->where('prospect.whatsapp', true));
        $this->put("/admin/marketing/prospects/{$p->id}/whatsapp", ['on' => false]);
        $this->assertFalse($p->fresh()->whatsapp);

        // The same number written another way keeps the answer; another number has to be checked again.
        $p->fresh()->update(['phone' => '+92 300 1234567']);
        $this->assertFalse($p->fresh()->whatsapp);
        $p->fresh()->update(['phone' => '0301-1234567']);
        $this->assertNull($p->fresh()->whatsapp);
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

    /** A school's phone, connected as schools do. */
    private function schoolPhone(): SmsPhone
    {
        return $this->inOwn(function () {
            $p = MessageProvider::query()->create(['driver' => 'taleem_phone', 'name' => 'School phone', 'is_active' => true, 'config' => []]);

            return tap(new SmsPhone(['provider_id' => $p->id, 'name' => 'School Samsung']), fn ($x) => $x->forceFill(['token_hash' => str_repeat('b', 64), 'last_seen_at' => now()])->save());
        });
    }

    /** The Super Admin's own phone. */
    private function choose(): void
    {
        $svc = app(OutreachSms::class);
        $connection = $svc->connection();
        app(TenantContext::class)->runAs($svc->account(), fn () => (new SmsPhone(['provider_id' => $connection->id, 'name' => 'My phone']))->forceFill(['token_hash' => str_repeat('a', 64), 'last_seen_at' => now()])->save());
    }

    private function ofPlatform(callable $fn): mixed
    {
        return app(TenantContext::class)->runAs(app(OutreachSms::class)->account(), $fn);
    }

    private function inOwn(callable $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->own, $fn);
    }
}
