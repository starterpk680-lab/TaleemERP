<?php

namespace Tests\Feature;

use App\Core\Tenancy\TenantContext;
use App\Models\Institution;
use App\Models\Sequence;
use App\Models\User;
use App\Modules\Students\AdmissionPrefix;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Admission number prefix: suggested from the school's name, never the same in two schools, set once. */
class AdmissionPrefixTest extends TestCase
{
    private function prefixes(): AdmissionPrefix
    {
        return app(AdmissionPrefix::class);
    }

    private function choose(Institution $school, User $by, string $code)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($by)->put("/app/{$school->slug}/settings/admission-prefix", ['code' => $code]);
    }

    /** What the first admission does with the number. */
    private function nextNumber(Institution $school): string
    {
        return app(TenantContext::class)->runAs($school->fresh(), fn () => $this->prefixes()->nextNumber(app(TenantContext::class)->require()));
    }

    public function test_a_short_name_is_suggested_from_the_schools_name(): void
    {
        foreach (['Al-Noor School' => 'ANS', 'Bright Future Academy' => 'BFA', 'Iqra School' => 'IQS', 'Beaconhouse' => 'BEA', 'City School of Science & Arts' => 'CSSA', '  the  Smart School (Boys) ' => 'TSSB'] as $name => $code) {
            $this->assertSame($code, $this->prefixes()->suggest(new Institution(['name' => $name])), $name);
        }
        // Never a rude word, and always something, also for a name in Urdu or in digits.
        $this->assertSame('ALSS', $this->prefixes()->suggest(new Institution(['name' => 'Al-Shams School'])));
        foreach (['النور اسکول', '786', '!!!'] as $name) {
            $this->assertMatchesRegularExpression('/^[A-Z]{2,6}$/', $this->prefixes()->suggest(new Institution(['name' => $name])));
        }
    }

    public function test_the_suggestion_is_never_one_another_school_has(): void
    {
        [$a, $ownerA] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->choose($a, $ownerA, 'ANS')->assertSessionHasNoErrors();

        [$b] = $this->makeInstitution('Al-Noor School', 'al-noor-lahore');
        $b->update(['city' => 'Lahore']);
        $this->assertSame('ANSL', $this->prefixes()->suggest($b));

        // Hundreds of schools with the same name still get different ones.
        $seen = ['ANS'];
        for ($i = 0; $i < 40; $i++) {
            $school = Institution::query()->create(['name' => 'Al-Noor School', 'slug' => "noor-{$i}", 'type' => 'school', 'status' => 'active']);
            $code = $this->prefixes()->suggest($school);
            $this->assertNotContains($code, $seen);
            $this->prefixes()->choose($school, $code);
            $seen[] = $code;
        }
    }

    public function test_two_schools_cannot_have_the_same_prefix(): void
    {
        [$a, $ownerA] = $this->makeInstitution('Al-Noor School', 'al-noor');
        [$b, $ownerB] = $this->makeInstitution('Ahmed National School', 'ahmed-national');
        $this->choose($a, $ownerA, 'ans')->assertSessionHasNoErrors();
        $this->assertSame('ANS-', $a->fresh()->settings['students']['admission_prefix']);

        $this->choose($b, $ownerB, 'ANS')->assertSessionHasErrors('code');
        $message = session('errors')->first('code');
        $this->assertStringContainsString($this->prefixes()->suggest($b), $message); // says a free one
        $this->assertStringNotContainsString('Noor', $message);                      // not whose it is
        $this->assertNull($b->fresh()->admission_code);

        // The database refuses it too (two schools saving in the same moment).
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('institutions')->where('id', $b->id)->update(['admission_code' => 'ans']);
    }

    public function test_only_two_to_six_letters_and_not_the_old_common_one(): void
    {
        [$a, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        foreach (['', 'A', 'TOOLONG', 'AN5', 'AN-S', 'A S', 'اے', 'ADM', 'adm'] as $bad) {
            $this->choose($a, $owner, $bad)->assertSessionHasErrors('code');
        }
        $teacher = $this->makeStaff($a, 'teacher');
        $this->choose($a, $teacher, 'ANS')->assertForbidden();
        $this->assertNull($a->fresh()->admission_code);
    }

    public function test_it_can_be_corrected_until_the_first_number_and_then_never_changes(): void
    {
        [$a, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        $this->choose($a, $owner, 'ANX')->assertSessionHasNoErrors();
        $this->choose($a, $owner, 'ANS')->assertSessionHasNoErrors(); // a typing mistake
        $this->get('/app/al-noor/settings')->assertInertia(fn (Assert $p) => $p->where('admissionPrefix.locked', false)->where('admissionPrefix.code', 'ANS'));
        $this->assertSame('ANS-00001', $this->nextNumber($a));

        $this->choose($a, $owner, 'NEW')->assertSessionHasErrors('code');
        $this->get('/app/al-noor/settings')->assertInertia(fn (Assert $p) => $p->where('admissionPrefix.locked', true));
        // Nor through the other student settings (an old open page still sends it).
        $this->put('/app/al-noor/settings/students', ['admission_prefix' => 'HACK-', 'require_b_form' => true, 'require_photo' => false])->assertSessionHasNoErrors();
        $this->assertTrue($a->fresh()->settings['students']['require_b_form']);
        $this->assertSame('ANS-00002', $this->nextNumber($a));
    }

    public function test_a_new_school_that_never_chose_gets_the_suggestion_at_the_first_number(): void
    {
        [$a, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        [$b] = $this->makeInstitution('Al-Noor School', 'al-noor-2');
        $this->actingAs($owner)->get('/app/al-noor/students/create')->assertInertia(fn (Assert $p) => $p->where('settings.admission_prefix', 'ANS-')->where('admissionPrefix.chosen', false));

        $this->assertSame('ANS-00001', $this->nextNumber($a));
        $this->assertSame('ans', $a->fresh()->admission_code);
        $second = $this->nextNumber($b);
        $this->assertStringEndsWith('-00001', $second);
        $this->assertNotSame('ANS-00001', $second);
    }

    public function test_a_school_with_old_numbers_keeps_them_until_it_chooses_once(): void
    {
        [$a, $owner] = $this->makeInstitution('Al-Noor School', 'al-noor');
        Sequence::query()->create(['institution_id' => $a->id, 'key' => 'admission', 'prefix' => 'ADM-', 'pad' => 5, 'next_value' => 42, 'reset_policy' => 'never']);

        $this->assertSame('ADM-00042', $this->nextNumber($a)); // nothing changes by itself
        $this->assertNull($a->fresh()->admission_code);

        $this->choose($a, $owner, 'ANS')->assertSessionHasNoErrors();
        $this->assertSame('ANS-00043', $this->nextNumber($a)); // goes on counting
        $this->choose($a, $owner, 'NEW')->assertSessionHasErrors('code');
    }

    public function test_the_migration_reserves_prefixes_schools_already_chose(): void
    {
        [$a] = $this->makeInstitution('School A', 'school-a');
        [$b] = $this->makeInstitution('School B', 'school-b');
        [$c] = $this->makeInstitution('School C', 'school-c');
        foreach ([[$a, 'GHS/'], [$b, 'ghs-'], [$c, 'ADM-']] as [$school, $prefix]) {
            $school->forceFill(['settings' => ['students' => ['admission_prefix' => $prefix]]])->save();
        }
        (require database_path('migrations/2027_01_22_000001_admission_code.php'))->up();

        $this->assertSame('ghs', $a->fresh()->admission_code);
        $this->assertNull($b->fresh()->admission_code); // the first school keeps it; the other goes on until it chooses
        $this->assertNull($c->fresh()->admission_code);
        $this->assertSame('GHS/', $a->fresh()->settings['students']['admission_prefix']);
    }
}
