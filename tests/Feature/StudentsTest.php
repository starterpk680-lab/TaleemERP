<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\Subject;
use App\Models\Branch;
use App\Models\Exams\Exam;
use App\Models\Exams\ExamResult;
use App\Models\Fees\ClassFeeDefault;
use App\Models\Fees\FeeHead;
use App\Models\Fees\StudentFeeHistory;
use App\Models\Fees\StudentFeeProfile;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\Students\StudentEnrollment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

class StudentsTest extends TestCase
{
    private Institution $school;

    private User $owner;

    /** @var array{session: AcademicSession, class3: SchoolClass, class4: SchoolClass, a: Section, b: Section, c4: Section, s2027: AcademicSession} */
    private array $s;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->school, $this->owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->actingAs($this->owner);
        $this->post($this->url('academics/sessions'), ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/sessions'), ['name' => '2027-28', 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31'])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 3', 'numeric_level' => 3, 'sections' => ['A', 'B']])->assertSessionHasNoErrors();
        $this->post($this->url('academics/classes'), ['name' => 'Class 4', 'numeric_level' => 4, 'sections' => ['A']])->assertSessionHasNoErrors();

        $this->s = app(TenantContext::class)->runAs($this->school, function () {
            $c3 = SchoolClass::query()->withoutGlobalScope('branch')->where('name', 'Class 3')->firstOrFail();
            $c4 = SchoolClass::query()->withoutGlobalScope('branch')->where('name', 'Class 4')->firstOrFail();

            return [
                'session' => AcademicSession::query()->where('name', '2026-27')->firstOrFail(),
                's2027' => AcademicSession::query()->where('name', '2027-28')->firstOrFail(),
                'class3' => $c3, 'class4' => $c4,
                'a' => $c3->sections()->where('name', 'A')->firstOrFail(),
                'b' => $c3->sections()->where('name', 'B')->firstOrFail(),
                'c4' => $c4->sections()->firstOrFail(),
            ];
        });
        // The first session created is current.
        $this->assertTrue($this->s['session']->fresh()->is_current);
    }

    private function url(string $path): string
    {
        return "/app/{$this->school->slug}/{$path}";
    }

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Ahmed Raza', 'gender' => 'male', 'date_of_birth' => '2017-05-14', 'admission_date' => '2026-04-05',
            'session_id' => $this->s['session']->id, 'section_id' => $this->s['a']->id,
            'father' => ['name' => 'Muhammad Raza', 'phone' => '0300 1112233', 'cnic' => '35202-1234567-1'],
            'mother' => ['name' => 'Ayesha Raza'],
            'address' => 'House 12, Model Town', 'city' => 'Lahore',
        ], $overrides);
    }

    private function admit(array $overrides = []): Student
    {
        $this->post($this->url('students'), $this->payload($overrides))->assertSessionHasNoErrors();

        return $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->latest('id')->firstOrFail());
    }

    private function inTenant(\Closure $fn): mixed
    {
        return app(TenantContext::class)->runAs($this->school, $fn);
    }

    public function test_fees_can_be_increased_for_many_students_like_a_salary_increment(): void
    {
        $this->get($this->url('fees/structure'))->assertOk(); // creates the default fee heads
        $tuition = $this->inTenant(fn () => FeeHead::query()->where('code', 'TUITION')->value('id'));
        $this->put($this->url('fees/class-defaults'), ['session_id' => $this->s['session']->id, 'amounts' => ["{$this->s['class3']->id}-{$tuition}" => 3000]])->assertSessionHasNoErrors();
        $fee = fn ($amount, $extra = []) => ['fees' => [['fee_head_id' => $tuition, 'amount' => $amount, ...$extra]]];
        $a = $this->admit(['name' => 'Ali Khan', 'father' => ['name' => 'Khan A', 'cnic' => '35202-1111111-1'], ...$fee(2000)]);
        $b = $this->admit(['name' => 'Bina Shah', 'father' => ['name' => 'Shah B', 'cnic' => '35202-2222222-2'], ...$fee(3000, ['discount_type' => 'percent', 'discount_value' => 10, 'discount_reason' => 'Sibling'])]);
        $c = $this->admit(['name' => 'Chand Ali', 'father' => ['name' => 'Ali C', 'cnic' => '35202-3333333-3'], ...$fee(3000)]);
        $d = $this->admit(['name' => 'Dua Noor', 'father' => ['name' => 'Noor D', 'cnic' => '35202-4444444-4'], 'section_id' => $this->s['c4']->id, ...$fee(5000)]);

        $this->get($this->url('fees/increase'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/fees/increase'));
        $req = ['session_id' => $this->s['session']->id, 'fee_head_id' => $tuition, 'class_ids' => [$this->s['class3']->id], 'direction' => 'increase', 'unit' => 'rs', 'value' => 1000, 'round_to' => 1];
        $rows = collect($this->postJson($this->url('fees/increase/preview'), $req)->assertOk()->json('rows'))->keyBy('id');
        $this->assertCount(3, $rows); // Class 4 is not chosen
        $this->assertEquals(3000, $rows[$a->id]['new']);
        $this->assertEquals(4000, $rows[$b->id]['new']);
        $this->assertEquals(3600, $rows[$b->id]['net_new']); // the 10% discount stays

        // Chand gets a special relaxation: own amount. Untick nobody else.
        $this->postJson($this->url('fees/increase'), $req + ['effective_from' => '2026-08-01', 'reason' => 'Annual increase', 'update_class_fee' => true,
            'students' => [['id' => $a->id, 'amount' => 3000], ['id' => $b->id, 'amount' => 4000], ['id' => $c->id, 'amount' => 3200]]])->assertOk()->assertJsonPath('changed', 3);
        $amount = fn ($s) => $this->inTenant(fn () => (float) StudentFeeProfile::query()->where('student_id', $s->id)->value('amount'));
        $this->assertSame(3000.0, $amount($a));
        $this->assertSame(4000.0, $amount($b));
        $this->assertSame(3200.0, $amount($c));
        $this->assertSame(5000.0, $amount($d));
        $this->assertSame('percent', $this->inTenant(fn () => StudentFeeProfile::query()->where('student_id', $b->id)->value('discount_type')));
        $this->assertSame('Annual increase', $this->inTenant(fn () => StudentFeeHistory::query()->where('student_id', $a->id)->latest('id')->value('reason')));
        $this->assertSame(4000.0, $this->inTenant(fn () => (float) ClassFeeDefault::query()->where('class_id', $this->s['class3']->id)->value('amount')));

        // A student from another class cannot be slipped in; 10% decrease rounds to 50.
        $this->postJson($this->url('fees/increase'), $req + ['effective_from' => '2026-08-01', 'reason' => 'x', 'students' => [['id' => $d->id, 'amount' => 1]]])->assertStatus(422);
        $rows = collect($this->postJson($this->url('fees/increase/preview'), ['direction' => 'decrease', 'unit' => 'percent', 'value' => 7, 'round_to' => 50] + $req)->json('rows'))->keyBy('id');
        $this->assertEquals(2800, $rows[$a->id]['new']); // 3000 - 210 = 2790 → 2800
    }

    // ── Admission ─────────────────────────────────────────────────────

    public function test_the_same_child_cannot_be_admitted_twice_by_mistake(): void
    {
        $this->admit(['b_form_no' => '35202-7654321-1']);
        // Same B-Form: always refused.
        $this->post($this->url('students'), $this->payload(['name' => 'Someone Else', 'b_form_no' => '3520276543211']))->assertSessionHasErrors('b_form_no');
        // Same name + father: needs "admit anyway".
        $this->post($this->url('students'), $this->payload())->assertSessionHasErrors('duplicate');
        $this->post($this->url('students'), $this->payload(['confirm_duplicate' => true]))->assertSessionHasNoErrors();
        // A different date of birth is a different child.
        $this->post($this->url('students'), $this->payload(['date_of_birth' => '2015-01-01']))->assertSessionHasNoErrors();
        $this->assertSame(3, $this->inTenant(fn () => Student::query()->withoutGlobalScope('branch')->count()));
    }

    public function test_admission_numbers_rolls_and_both_phone_formats(): void
    {
        $first = $this->admit();
        $second = $this->admit(['name' => 'Bilal Khan', 'father' => ['name' => 'Khan Sahib', 'phone' => '+92 321 4445566', 'cnic' => null], 'mother' => ['name' => 'Mrs Khan']]);

        $this->assertSame('ANS-00001', $first->admission_no);
        $this->assertSame('ANS-00002', $second->admission_no);
        $this->inTenant(function () use ($first, $second) {
            $this->assertSame(1, StudentEnrollment::query()->where('student_id', $first->id)->value('roll_no'));
            $this->assertSame(2, StudentEnrollment::query()->where('student_id', $second->id)->value('roll_no'));
            $this->assertSame('+923001112233', $first->guardians()->wherePivot('relation', 'father')->value('phone'));
            $this->assertSame('+923214445566', $second->guardians()->wherePivot('relation', 'father')->value('phone'));
        });

        // The numbering goes on; duplicate roll rejected.
        $this->assertSame('ANS-00003', $this->admit(['name' => 'Third Child', 'father' => ['phone' => '0333 0000001', 'cnic' => null]])->admission_no);
        $this->post($this->url('students'), $this->payload(['name' => 'Dup Roll', 'roll_no' => 1, 'father' => ['phone' => '0333 0000002', 'cnic' => null]]))->assertSessionHasErrors('roll_no');
    }

    public function test_father_mother_guardian_fallback_rules(): void
    {
        // Father missing without ticking "not available".
        $this->post($this->url('students'), $this->payload(['father' => ['name' => '']]))->assertSessionHasErrors('father.name');
        // Father not available → guardian becomes required.
        $this->post($this->url('students'), $this->payload(['father' => ['not_available' => true, 'name' => '', 'phone' => '', 'cnic' => '']]))->assertSessionHasErrors(['guardian.name', 'guardian.relation_detail', 'guardian.phone']);
        // No phone at all.
        $this->post($this->url('students'), $this->payload(['father' => ['phone' => '']]))->assertSessionHasErrors('father.phone');
        // Invalid phone / CNIC.
        $this->post($this->url('students'), $this->payload(['father' => ['phone' => '12345']]))->assertSessionHasErrors('father.phone');
        $this->post($this->url('students'), $this->payload(['father' => ['cnic' => '123']]))->assertSessionHasErrors('father.cnic');

        $student = $this->admit(['father' => ['not_available' => true, 'name' => '', 'phone' => '', 'cnic' => ''], 'guardian' => ['name' => 'Aslam Raza', 'relation_detail' => 'Uncle', 'phone' => '0345 9998877']]);
        $this->inTenant(function () use ($student) {
            $this->assertNull($student->fresh()->father_name);
            $primary = $student->primaryGuardian();
            $this->assertSame('Aslam Raza', $primary->name);
            $this->assertSame('guardian', $primary->relation);
        });
    }

    public function test_b_form_and_photo_can_be_required(): void
    {
        $this->put($this->url('settings/students'), ['admission_prefix' => 'ADM-', 'require_b_form' => true, 'require_photo' => true])->assertSessionHasNoErrors();
        $this->post($this->url('students'), $this->payload())->assertSessionHasErrors(['photo']);
        $this->post($this->url('students'), [...$this->payload(), 'photo' => UploadedFile::fake()->image('p.jpg', 480, 600)])->assertSessionHasErrors(['b_form_no']);
        $this->post($this->url('students'), [...$this->payload(['b_form_no' => '35202-7654321-3']), 'photo' => UploadedFile::fake()->image('p.jpg', 480, 600)])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertNotNull(Student::query()->first()->photo_file_id));
    }

    // ── Siblings / families ───────────────────────────────────────────

    public function test_siblings_share_parents_by_mobile_or_cnic(): void
    {
        $ahmed = $this->admit();
        // Same father mobile (other format), no CNIC; mother entered again without a phone.
        $fatima = $this->admit(['name' => 'Fatima Raza', 'gender' => 'female', 'section_id' => $this->s['b']->id, 'father' => ['phone' => '+923001112233', 'cnic' => null]]);
        // Same CNIC, different phone typed.
        $ali = $this->admit(['name' => 'Ali Raza', 'section_id' => $this->s['c4']->id, 'father' => ['phone' => '0300 9999999']]);

        $this->inTenant(function () use ($ahmed, $fatima, $ali) {
            $this->assertSame(1, Guardian::query()->where('relation', 'father')->count(), 'one father record for three children');
            $this->assertSame(1, Guardian::query()->where('relation', 'mother')->count(), 'the mother is reused from the siblings');
            $father = Guardian::query()->where('relation', 'father')->first();
            $this->assertSame('+923001112233', $father->phone, 'existing number is never silently overwritten');
            $this->assertEqualsCanonicalizing([$fatima->id, $ali->id], $ahmed->fresh()->siblings()->pluck('id')->all());
        });

        $this->get($this->url("students/{$ahmed->id}"))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/students/show')->has('siblings', 2)->has('guardians', 2));
        $this->get($this->url('students?search=0300+1112233'))->assertOk()->assertInertia(fn (Assert $p) => $p->component('tenant/students/index')->has('items.data', 3)->where('items.data.0.contact.relation', 'father')->where('counts.active', 3));
        $this->get($this->url("students?class={$this->s['class3']->id}&gender=female"))->assertOk()->assertInertia(fn (Assert $p) => $p->has('items.data', 1)->where('items.data.0.name', 'Fatima Raza'));
        $this->get($this->url('dashboard'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('stats.students', 3)->where('chartKind', 'students'));

        // Family search finds the family by child name, father mobile and CNIC.
        foreach (['Fatima', '0300-1112233', '35202-1234567-1'] as $q) {
            $res = $this->getJson($this->url('students/family-search?q='.urlencode($q)))->assertOk()->json('families');
            $this->assertCount(1, $res, "search: {$q}");
            $this->assertCount(3, $res[0]['children']);
        }
    }

    public function test_admission_with_family_ids_and_sibling_shortcut(): void
    {
        $ahmed = $this->admit();
        $this->get($this->url("students/create?sibling={$ahmed->id}"))->assertOk()->assertInertia(fn (Assert $p) => $p->where('family.children.0.id', $ahmed->id)->has('family.guardian_ids', 2));

        $ids = $this->inTenant(fn () => $ahmed->guardians()->pluck('guardians.id')->all());
        // Correct the mother's mobile while admitting the sibling — it updates the shared record.
        $zara = $this->admit(['name' => 'Zara Raza', 'gender' => 'female', 'family_guardian_ids' => $ids, 'father' => ['phone' => '0300 1112233'], 'mother' => ['phone' => '0301 2223344']]);
        $this->inTenant(function () use ($ahmed, $zara) {
            $this->assertSame(2, Guardian::query()->count());
            $this->assertSame('+923012223344', $ahmed->guardians()->wherePivot('relation', 'mother')->value('phone'));
            $this->assertSame([$ahmed->id], $zara->siblings()->pluck('id')->all());
        });

        // "Save & add brother/sister" redirects to a new form pre-linked to this student.
        $this->post($this->url('students'), $this->payload(['name' => 'Next One', 'add_another' => true, 'add_sibling' => true]))
            ->assertRedirectContains('/students/create?sibling=');
    }

    public function test_link_existing_family_replaces_duplicate_parent(): void
    {
        $ahmed = $this->admit();
        // Admitted separately with a different father number and no CNIC → separate father record.
        $sara = $this->admit(['name' => 'Sara', 'gender' => 'female', 'father' => ['name' => 'M. Raza', 'phone' => '0322 5556677', 'cnic' => null], 'mother' => ['name' => 'Ayesha R.']]);
        $this->inTenant(fn () => $this->assertSame(4, Guardian::query()->count()));

        $ids = $this->inTenant(fn () => $ahmed->guardians()->pluck('guardians.id')->all());
        $this->post($this->url("students/{$sara->id}/family/link"), ['guardian_ids' => $ids])->assertSessionHasNoErrors();

        $this->inTenant(function () use ($ahmed, $sara) {
            $this->assertEqualsCanonicalizing($ahmed->guardians()->pluck('guardians.id')->all(), $sara->guardians()->pluck('guardians.id')->all());
            $this->assertSame('Muhammad Raza', $sara->fresh()->father_name);
            $this->assertSame([$ahmed->id], $sara->fresh()->siblings()->pluck('id')->all());
        });
    }

    public function test_guardian_edit_updates_all_siblings_and_one_parent_login(): void
    {
        $ahmed = $this->admit();
        $fatima = $this->admit(['name' => 'Fatima Raza', 'gender' => 'female']);
        $father = $this->inTenant(fn () => $ahmed->guardians()->wherePivot('relation', 'father')->first());

        $this->put($this->url("students/{$ahmed->id}/guardians/{$father->id}"), ['name' => 'Muhammad Raza Khan', 'phone' => '0300 1112233'])->assertSessionHasNoErrors();
        $this->inTenant(fn () => $this->assertSame('Muhammad Raza Khan', $fatima->fresh()->father_name));

        $this->post($this->url("students/{$fatima->id}/guardians/{$father->id}/login"))->assertSessionHas('credentials');
        $user = User::query()->where('phone', '+923001112233')->firstOrFail();
        $this->assertSame(User::TYPE_PARENT, $user->user_type);
        $this->assertSame($user->id, $father->fresh()->user_id);
        // A second login for the same parent is refused.
        $this->post($this->url("students/{$ahmed->id}/guardians/{$father->id}/login"))->assertSessionHasErrors('guardian');
        $this->assertSame(1, User::query()->where('user_type', User::TYPE_PARENT)->count());

        $this->post($this->url("students/{$ahmed->id}/login"))->assertSessionHas('credentials');
        $this->assertSame(strtolower(preg_replace('/[^A-Za-z0-9]/', '', $ahmed->admission_no)), User::query()->where('user_type', User::TYPE_STUDENT)->value('username'));
    }

    public function test_principal_resets_parent_and_student_passwords_to_the_school_default(): void
    {
        $ahmed = $this->admit();
        $father = $this->inTenant(fn () => $ahmed->guardians()->wherePivot('relation', 'father')->first());
        $this->put($this->url('users/default-password'), ['password' => 'Noor@2026'])->assertSessionHasNoErrors();
        $this->post($this->url("students/{$ahmed->id}/guardians/{$father->id}/login"))->assertSessionHas('credentials', fn ($c) => $c['password'] === 'Noor@2026' && $c['default'] === true);
        $this->post($this->url("students/{$ahmed->id}/login"))->assertSessionHas('credentials', fn ($c) => $c['password'] === 'Noor@2026');
        $parent = User::query()->where('user_type', User::TYPE_PARENT)->firstOrFail();
        $student = User::query()->where('user_type', User::TYPE_STUDENT)->firstOrFail();
        foreach ([$parent, $student] as $u) {
            $u->forceFill(['password' => 'Chosen-by-them-1', 'must_change_password' => false])->save();
            $u->createToken('phone');
        }

        $principal = $this->makeStaff($this->school, 'principal');
        $this->app['auth']->forgetGuards();
        $this->actingAs($principal);
        $this->get($this->url("students/{$ahmed->id}"))->assertInertia(fn ($p) => $p->where('can.resetLogins', true));
        $this->post($this->url("students/{$ahmed->id}/guardians/{$father->id}/login/reset"))->assertSessionHas('credentials', fn ($c) => $c['password'] === 'Noor@2026' && $c['default']);
        $this->post($this->url("students/{$ahmed->id}/login/reset"))->assertSessionHas('credentials');
        foreach ([$parent->fresh(), $student->fresh()] as $u) {
            $this->assertTrue(Hash::check('Noor@2026', $u->password));
            $this->assertTrue($u->must_change_password);
            $this->assertSame(0, $u->tokens()->count()); // phone app signed out
        }

        // A teacher cannot reset anyone.
        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher)->post($this->url("students/{$ahmed->id}/login/reset"))->assertForbidden();
    }

    // ── Fees ──────────────────────────────────────────────────────────

    public function test_fee_profile_prefilled_from_class_and_history_kept(): void
    {
        $this->get($this->url('fees/structure'))->assertOk();
        $tuition = $this->inTenant(fn () => FeeHead::query()->where('code', 'TUITION')->value('id'));
        $this->put($this->url('fees/class-defaults'), ['session_id' => $this->s['session']->id, 'amounts' => ["{$this->s['class3']->id}-{$tuition}" => 3000, '999999-1' => 5]])->assertSessionHasNoErrors();

        $this->get($this->url('students/create'))->assertInertia(fn (Assert $p) => $p->where("classDefaults.{$this->s['class3']->id}.{$tuition}", 3000));

        $student = $this->admit(['fees' => [['fee_head_id' => $tuition, 'amount' => 3000, 'discount_type' => 'percent', 'discount_value' => 10, 'discount_reason' => 'Sibling']]]);
        $profile = $this->inTenant(fn () => StudentFeeProfile::query()->where('student_id', $student->id)->firstOrFail());
        $this->assertSame(2700.0, $profile->net());

        // Class default changes do not affect the student.
        $this->put($this->url('fees/class-defaults'), ['session_id' => $this->s['session']->id, 'amounts' => ["{$this->s['class3']->id}-{$tuition}" => 3500]]);
        $this->assertSame('3000.00', $profile->fresh()->amount);

        // A change needs a reason and is recorded.
        $this->put($this->url("students/{$student->id}/fees"), ['fee_head_id' => $tuition, 'amount' => 3200, 'discount_type' => 'none', 'effective_from' => '2026-08-01'])->assertSessionHasErrors('reason');
        $this->put($this->url("students/{$student->id}/fees"), ['fee_head_id' => $tuition, 'amount' => 3200, 'discount_type' => 'none', 'effective_from' => '2026-08-01', 'reason' => 'Annual increase'])->assertSessionHasNoErrors();
        $hist = $this->inTenant(fn () => StudentFeeHistory::query()->where('student_id', $student->id)->orderBy('id')->get());
        $this->assertCount(2, $hist);
        $this->assertSame('Set at admission', $hist[0]->reason);
        $this->assertSame('3000.00', $hist[1]->old_amount);
        $this->assertSame('3200.00', $hist[1]->new_amount);
        $this->assertSame('Annual increase', $hist[1]->reason);

        // A teacher cannot change fees.
        $this->actingAs($this->makeStaff($this->school, 'teacher'))->put($this->url("students/{$student->id}/fees"), ['fee_head_id' => $tuition, 'amount' => 1, 'discount_type' => 'none', 'effective_from' => '2026-08-01', 'reason' => 'x x x'])->assertForbidden();
    }

    // ── Plan limit ────────────────────────────────────────────────────

    public function test_plan_student_limit_counts_active_and_inactive(): void
    {
        $plan = Plan::query()->create(['name' => 'Tiny', 'slug' => 'tiny', 'max_students' => 2, 'max_staff' => 10, 'max_branches' => 1, 'storage_mb' => 100, 'duration_days' => 30, 'trial_days' => 0, 'status' => 'active']);
        $this->school->forceFill(['plan_id' => $plan->id])->save();

        $a = $this->admit();
        $this->admit(['name' => 'Second', 'father' => ['phone' => '0333 1111111', 'cnic' => null]]);
        $this->post($this->url('students'), $this->payload(['name' => 'Third', 'father' => ['phone' => '0333 2222222', 'cnic' => null]]))->assertSessionHasErrors('students');

        $this->post($this->url("students/{$a->id}/status"), ['action' => 'inactive', 'reason' => 'Long leave', 'date' => '2026-06-01'])->assertSessionHasNoErrors();
        $this->post($this->url('students'), $this->payload(['name' => 'Third', 'father' => ['phone' => '0333 2222222', 'cnic' => null]]))->assertSessionHasErrors('students');

        $this->post($this->url("students/{$a->id}/status"), ['action' => 'withdraw', 'reason' => 'Moved city', 'date' => '2026-06-02'])->assertSessionHasNoErrors();
        $this->admit(['name' => 'Third', 'father' => ['phone' => '0333 2222222', 'cnic' => null]]);
        // Bringing the withdrawn student back would exceed the plan.
        $this->post($this->url("students/{$a->id}/readmit"), ['section_id' => $this->s['a']->id, 'number' => 'same', 'reason' => 'Came back', 'date' => '2026-06-03'])->assertSessionHasErrors('students');
    }

    // ── Lifecycle ─────────────────────────────────────────────────────

    public function test_status_changes_and_class_change_keep_history(): void
    {
        $s = $this->admit();
        $this->post($this->url("students/{$s->id}/status"), ['action' => 'withdraw', 'date' => '2026-06-01'])->assertSessionHasErrors('reason');
        $this->post($this->url("students/{$s->id}/class"), ['section_id' => $this->s['b']->id])->assertSessionHasNoErrors();
        $this->post($this->url("students/{$s->id}/status"), ['action' => 'transfer_out', 'reason' => 'Family moved', 'date' => '2026-06-01', 'school' => 'City School Karachi'])->assertSessionHasNoErrors();

        $this->inTenant(function () use ($s) {
            $fresh = $s->fresh();
            $this->assertSame('transferred', $fresh->status);
            $this->assertSame('2026-06-01', $fresh->left_on->toDateString());
            $this->assertSame(['admitted', 'class_changed', 'transferred_out'], $fresh->history()->reorder('id')->pluck('action')->all());
        });
        $this->post($this->url("students/{$s->id}/status"), ['action' => 'withdraw', 'reason' => 'again', 'date' => '2026-06-02'])->assertSessionHasErrors('action');

        // A teacher can view but not withdraw.
        $teacher = $this->makeStaff($this->school, 'teacher');
        $s2 = $this->admit(['name' => 'Other', 'father' => ['phone' => '0333 1231231', 'cnic' => null]]);
        $this->actingAs($teacher)->post($this->url("students/{$s2->id}/status"), ['action' => 'withdraw', 'reason' => 'no', 'date' => '2026-06-01'])->assertForbidden();
    }

    public function test_promotion_with_repeaters_and_leavers(): void
    {
        $a = $this->admit(['name' => 'Pass One']);
        $b = $this->admit(['name' => 'Repeat Two', 'father' => ['phone' => '0333 1000002', 'cnic' => null]]);
        $c = $this->admit(['name' => 'Left Three', 'father' => ['phone' => '0333 1000003', 'cnic' => null]]);

        $this->get($this->url("students/promotion?class={$this->s['class3']->id}"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('students', 3)->where('suggestedTo.class', $this->s['class4']->id)->where('suggestedTo.session', $this->s['s2027']->id));

        $this->post($this->url('students/promotion'), [
            'from_session_id' => $this->s['session']->id, 'to_session_id' => $this->s['s2027']->id, 'to_class_id' => $this->s['class4']->id, 'to_section_id' => $this->s['c4']->id,
            'repeat_section_id' => $this->s['a']->id, 'date' => '2027-03-31',
            'decisions' => [$a->id => ['action' => 'promote'], $b->id => ['action' => 'repeat'], $c->id => ['action' => 'leave']],
        ])->assertSessionHasNoErrors();

        $this->inTenant(function () use ($a, $b, $c) {
            $next = fn (Student $s) => StudentEnrollment::query()->where('student_id', $s->id)->where('session_id', $this->s['s2027']->id)->first();
            $this->assertSame($this->s['class4']->id, $next($a)->class_id);
            $this->assertSame($this->s['class3']->id, $next($b)->class_id);
            $this->assertNull($next($c));
            $this->assertSame('withdrawn', $c->fresh()->status);
            $this->assertSame('promoted', StudentEnrollment::query()->where('student_id', $a->id)->where('session_id', $this->s['session']->id)->value('status'));
        });

        // Promoting into the same or an earlier session is refused.
        $this->post($this->url('students/promotion'), ['from_session_id' => $this->s['s2027']->id, 'to_session_id' => $this->s['session']->id, 'date' => '2027-03-31', 'decisions' => [$a->id => ['action' => 'repeat']]])->assertSessionHasErrors('to_session_id');
    }

    public function test_promotion_suggested_from_exam_results(): void
    {
        $pass = $this->admit(['name' => 'Good Marks']);
        $fail = $this->admit(['name' => 'Low Marks', 'father' => ['phone' => '0333 1000004', 'cnic' => null]]);
        $none = $this->admit(['name' => 'No Result', 'father' => ['phone' => '0333 1000005', 'cnic' => null]]);
        $exam = $this->inTenant(function () use ($pass, $fail) {
            $exam = Exam::query()->create(['session_id' => $this->s['session']->id, 'name' => 'Final term', 'type' => 'final', 'start_date' => '2027-03-01', 'end_date' => '2027-03-10']);
            foreach ([[$pass, 'pass', 0, 80], [$fail, 'fail', 2, 30]] as [$st, $r, $f, $pc]) {
                ExamResult::query()->create(['exam_id' => $exam->id, 'student_id' => $st->id, 'class_id' => $this->s['class3']->id, 'obtained' => $pc, 'total' => 100, 'percentage' => $pc, 'grade' => $r === 'pass' ? 'A+' : 'F', 'result' => $r, 'failed_subjects' => $f, 'subjects' => []]);
            }

            return $exam;
        });

        $this->get($this->url("students/promotion?class={$this->s['class3']->id}"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('exams', 1)->where('exams.0.name', 'Final term')->where('exams.0.type', 'final')
                // The final exam decides without being chosen; "none" is the school's own choice.
                ->where('filters.exam', $exam->id)->where("results.{$fail->id}.result", 'fail'));
        $this->get($this->url("students/promotion?class={$this->s['class3']->id}&exam=none"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('filters.exam', null)->where('results', []));
        $this->get($this->url("students/promotion?class={$this->s['class3']->id}&exam={$exam->id}"))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('filters.exam', $exam->id)
                ->where("results.{$pass->id}.result", 'pass')->where("results.{$fail->id}.result", 'fail')->where("results.{$fail->id}.failed_subjects", 2)->missing("results.{$none->id}"));

        // Nobody promoted: repeat and leave need no "to class".
        $this->post($this->url('students/promotion'), [
            'from_session_id' => $this->s['session']->id, 'to_session_id' => $this->s['s2027']->id, 'date' => '2027-03-31',
            'decisions' => [$fail->id => ['action' => 'repeat'], $none->id => ['action' => 'leave'], $pass->id => ['action' => 'graduate']],
        ])->assertSessionHasNoErrors();
        $this->inTenant(function () use ($fail, $none, $pass) {
            $this->assertSame($this->s['class3']->id, StudentEnrollment::query()->where('student_id', $fail->id)->where('session_id', $this->s['s2027']->id)->value('class_id'));
            $this->assertSame('withdrawn', $none->fresh()->status);
            $this->assertSame('graduated', $pass->fresh()->status);
        });
    }

    public function test_only_a_final_exam_decides_by_itself(): void
    {
        $st = $this->admit(['name' => 'Low Marks']);
        $make = fn (string $name, string $type, string $end, string $result) => $this->inTenant(function () use ($st, $name, $type, $end, $result) {
            $exam = Exam::query()->create(['session_id' => $this->s['session']->id, 'name' => $name, 'type' => $type, 'end_date' => $end]);
            ExamResult::query()->create(['exam_id' => $exam->id, 'student_id' => $st->id, 'class_id' => $this->s['class3']->id, 'obtained' => 30, 'total' => 100, 'percentage' => 30, 'grade' => 'F', 'result' => $result, 'failed_subjects' => 0, 'subjects' => []]);

            return $exam;
        });
        $page = fn (string $more = '') => $this->get($this->url("students/promotion?class={$this->s['class3']->id}{$more}"))->assertOk();

        $mid = $make('Mid term', 'term', '2026-10-01', 'pass');
        $page()->assertInertia(fn (Assert $p) => $p->where('filters.exam', null)->where('finalWaiting', null));
        $page("&exam={$mid->id}")->assertInertia(fn (Assert $p) => $p->where('filters.exam', $mid->id)->where('exams.0.type_label', 'Term exam'));

        // A final exam on the date sheet, without results yet: the page says which one it waits for.
        $final = $this->inTenant(function () {
            $e = Exam::query()->create(['session_id' => $this->s['session']->id, 'name' => 'Annual', 'type' => 'final', 'end_date' => '2027-02-20']);
            $e->papers()->create(['class_id' => $this->s['class3']->id, 'subject_id' => Subject::query()->create(['name' => 'English', 'code' => 'ENG', 'type' => 'theory'])->id, 'total_marks' => 100]);

            return $e;
        });
        $page()->assertInertia(fn (Assert $p) => $p->where('filters.exam', null)->where('finalWaiting.id', $final->id));

        // A test after the final exam does not take its place.
        $annual = $make('Annual 2', 'final', '2027-02-20', 'fail');
        $make('Late test', 'test', '2027-02-28', 'pass');
        $page()->assertInertia(fn (Assert $p) => $p->where('filters.exam', $annual->id)->where("results.{$st->id}.result", 'fail')->where('finalWaiting', null));
    }

    /** Many schools hold the final exam early and start the new classes before the old session ends. */
    public function test_new_classes_can_start_before_the_old_session_ends(): void
    {
        $a = $this->admit(['name' => 'First']);
        $b = $this->admit(['name' => 'Second', 'father' => ['phone' => '0333 1000009', 'cnic' => null]]);
        $this->put($this->url("academics/sessions/{$this->s['s2027']->id}"), ['name' => '2027-28', 'starts_on' => '2027-03-01', 'ends_on' => '2028-02-29'])->assertSessionHasNoErrors();
        $promote = fn (Student $s) => $this->post($this->url('students/promotion'), [
            'from_session_id' => $this->s['session']->id, 'to_session_id' => $this->s['s2027']->id, 'to_class_id' => $this->s['class4']->id, 'to_section_id' => $this->s['c4']->id,
            'date' => '2027-02-25', 'decisions' => [$s->id => ['action' => 'promote']],
        ])->assertSessionHasNoErrors();
        $promote($a);
        $this->get($this->url("students/promotion?class={$this->s['class3']->id}"))->assertInertia(fn (Assert $p) => $p->where('moved', 1)->has('students', 1));

        // The new session is made current while one student still has to move: the page opens on the old one.
        $this->post($this->url("academics/sessions/{$this->s['s2027']->id}/current"))->assertSessionHasNoErrors();
        $page = fn () => $this->get($this->url("students/promotion?class={$this->s['class3']->id}"))->assertOk();
        $page()->assertInertia(fn (Assert $p) => $p->where('filters.from', $this->s['session']->id)->where('suggestedTo.session', $this->s['s2027']->id)->has('students', 1));
        $promote($b);
        $page()->assertInertia(fn (Assert $p) => $p->where('filters.from', $this->s['s2027']->id));
        $this->inTenant(fn () => $this->assertSame($this->s['class4']->id, $b->fresh()->currentEnrollment->class_id));
    }

    // ── Import / export / ID cards ───────────────────────────────────

    public function test_import_validates_rows_links_siblings_and_imports(): void
    {
        $this->admit(); // existing family with father 0300 1112233
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $w = new XlsxWriter;
        $w->openToFile($path);
        $w->addRow(Row::fromValues(['Student name *', 'Gender * (male/female)', 'Class *', 'Section *', 'Father name', 'Father mobile', 'Monthly tuition fee', 'Date of birth (DD/MM/YYYY)']));
        $w->addRow(Row::fromValues(['Hira Raza', 'female', 'Class 3', 'B', 'Muhammad Raza', '03001112233', '2,500', '14/05/2018']));
        $w->addRow(Row::fromValues(['New Kid', 'm', 'class 4', 'a', 'Some Father', '0321 5554433', '', '']));
        $w->addRow(Row::fromValues(['', 'x', 'Class 9', 'Z', '', '123', 'abc', '31/31/2020']));
        $w->close();

        $res = $this->post($this->url('students/import'), ['file' => new UploadedFile($path, 'students.xlsx', null, null, true)])->assertSessionHasNoErrors();
        parse_str((string) parse_url($res->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->get($this->url('students/import?token='.$q['token']))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('report.valid', 2)->where('report.errorCount', 1)->where('report.preview.0.sibling', true)
            ->where('report.errors.0.errors', fn ($e) => count($e) >= 5));

        // Unknown tokens show the upload step again.
        $this->get($this->url('students/import?token=missing'))->assertOk()->assertInertia(fn (Assert $p) => $p->where('report', null));
    }

    public function test_import_full_flow(): void
    {
        $this->admit();
        $csv = "Student name *,Gender *,Class *,Section *,Father name,Father mobile,Monthly tuition fee\n"
            ."Hira Raza,female,Class 3,B,Muhammad Raza,03001112233,2500\n"
            ."New Kid,m,class 4,a,Some Father,0321 5554433,\n"
            .",x,Class 9,Z,,123,abc\n";
        $file = UploadedFile::fake()->createWithContent('students.csv', $csv);

        $res = $this->post($this->url('students/import'), ['file' => $file])->assertSessionHasNoErrors();
        parse_str((string) parse_url($res->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->get($this->url('students/import?token='.$q['token']))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('report.total', 3)->where('report.valid', 2)->where('report.errorCount', 1)
            ->where('report.preview.0.sibling', true)->where('report.preview.1.sibling', false)
            ->where('report.errors.0.row', 4));

        $this->post($this->url('students/import/confirm'), ['token' => $q['token']])->assertSessionHasNoErrors();
        $this->inTenant(function () {
            $this->assertSame(3, Student::query()->withoutGlobalScope('branch')->count());
            $hira = Student::query()->withoutGlobalScope('branch')->where('name', 'Hira Raza')->firstOrFail();
            $this->assertCount(1, $hira->siblings(), 'joined the existing family by father mobile');
            $this->assertSame('2500.00', StudentFeeProfile::query()->where('student_id', $hira->id)->value('amount'));
        });
        // The token is single-use.
        $this->post($this->url('students/import/confirm'), ['token' => $q['token']])->assertSessionHasErrors('file');
        // Another user cannot use someone else's token.
        $this->assertNull(Cache::get('student-import:'.$this->school->id.':999:'.$q['token']));
    }

    public function test_export_and_id_cards(): void
    {
        $this->admit();
        $res = $this->get($this->url('students/export?format=csv'))->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString('Admission no.', $csv);
        $this->assertStringContainsString('Ahmed Raza', $csv);
        $this->assertStringContainsString('0300-1112233', $csv);

        $this->get($this->url('students/export'))->assertOk()->assertHeader('content-disposition');
        $this->get($this->url("students/id-cards?class={$this->s['class3']->id}"))->assertOk()->assertSee('Ahmed Raza')->assertSee('ANS-00001');

        $this->actingAs($this->makeStaff($this->school, 'teacher'))->get($this->url('students/export'))->assertForbidden();
    }

    // ── Isolation & privacy ───────────────────────────────────────────

    public function test_tenant_and_branch_isolation(): void
    {
        $ahmed = $this->admit();
        [$other, $otherOwner] = $this->makeInstitution('Other School', 'other');

        // Another institution's owner cannot see or touch the student, nor the family.
        $this->actingAs($otherOwner)->get("/app/other/students/{$ahmed->id}")->assertNotFound();
        $this->get('/app/other/students/family-search?q=0300+1112233')->assertOk()->assertJson(['families' => []]);
        $this->get('/app/al-noor/students')->assertNotFound();

        // A forged section id from another institution is rejected.
        $this->actingAs($this->owner)->post($this->url('students'), $this->payload(['name' => 'X', 'section_id' => 999999]))->assertSessionHasErrors('section_id');

        // A student in another branch of the same institution is hidden in this branch.
        $branch = $this->inTenant(fn () => Branch::query()->create(['name' => 'City Campus', 'code' => 'CITY', 'status' => 'active']));
        $this->owner->branches()->syncWithoutDetaching([$branch->id]);
        $this->post($this->url('branch'), ['branch_id' => $branch->id]);
        $this->get($this->url("students/{$ahmed->id}"))->assertNotFound();
    }

    public function test_medical_notes_need_permission(): void
    {
        $s = $this->admit(['medical_notes' => 'Asthma — inhaler in bag']);
        $this->get($this->url("students/{$s->id}"))->assertInertia(fn (Assert $p) => $p->where('student.medical_notes', 'Asthma — inhaler in bag'));

        $teacher = $this->makeStaff($this->school, 'teacher');
        $this->actingAs($teacher)->get($this->url("students/{$s->id}"))->assertOk()->assertInertia(fn (Assert $p) => $p->where('student.medical_notes', null));
    }

    public function test_class_with_students_cannot_be_deleted_and_delete_needs_confirmation(): void
    {
        $s = $this->admit();
        $this->delete($this->url("academics/classes/{$this->s['class3']->id}"))->assertSessionHasErrors('class');
        $this->delete($this->url("academics/sections/{$this->s['a']->id}"))->assertSessionHasErrors('section');

        $this->delete($this->url("students/{$s->id}"), ['confirm' => 'wrong'])->assertSessionHasErrors('confirm');
        $this->delete($this->url("students/{$s->id}"), ['confirm' => $s->admission_no])->assertRedirect();
        $this->inTenant(fn () => $this->assertSoftDeleted('students', ['id' => $s->id]));
    }
}
