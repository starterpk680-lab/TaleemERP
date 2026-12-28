<?php

namespace App\Modules\Students;

use App\Core\Numbering\SequenceGenerator;
use App\Core\Settings\InstitutionSettings;
use App\Models\Institution;
use App\Models\Sequence;
use App\Models\Students\Student;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A school's short name in front of its admission numbers: "ANS-00001".
 *
 *  - Suggested from the school's name, and only one no other school has. The unique column
 *    institutions.admission_code decides, also when two schools save in the same moment.
 *  - Set once: it can be corrected until the first number is given, then never again.
 *  - A new school that never chose gets the suggestion with its first number.
 *  - A school that already has numbers with the old common "ADM-" goes on with them until it chooses.
 *
 * Student usernames are made from the admission number, so this also keeps them apart.
 */
class AdmissionPrefix
{
    /** The prefix every school started with before; nobody can choose it. */
    private const COMMON = 'ADM';

    /** Never suggested, because it reads badly. */
    private const RUDE = ['ASS', 'SEX', 'TIT', 'CUM', 'FAG', 'PIG', 'DOG', 'DIE', 'KKK', 'FUK', 'FUC', 'SHI', 'GAY', 'NIG', 'BUM', 'PIS', 'KUT', 'GAN'];

    public function __construct(private SequenceGenerator $numbers, private InstitutionSettings $settings) {}

    /**
     * For the settings page and the admission form.
     *
     * @return array{code: string, prefix: string, chosen: bool, locked: bool, old: string|null}
     */
    public function state(Institution $school): array
    {
        $current = $this->current($school);
        $chosen = $school->admission_code !== null;
        $old = ! $chosen && $this->hasNumbers($school);
        $suggestion = $chosen ? null : $this->suggest($school);
        $prefix = $chosen || $old ? $current : $suggestion.'-';

        return [
            'code' => $chosen ? rtrim($current, '-/') : (string) $suggestion,
            'prefix' => $prefix,
            'chosen' => $chosen,
            'locked' => $this->locked($school),
            'old' => $old ? $current : null,
        ];
    }

    /** Nothing left to choose: chosen, or going on with older numbers. (For the setup list.) */
    public function settled(Institution $school): bool
    {
        return $school->admission_code !== null || $this->hasNumbers($school);
    }

    /** A free short name made from the school's name: "Al-Noor School" → ANS, or ANSL (Lahore) when ANS is taken. */
    public function suggest(Institution $school): string
    {
        foreach ($this->candidates((string) $school->name, (string) $school->city) as $code) {
            if (strlen($code) >= 2 && strlen($code) <= 6 && $code !== self::COMMON && ! Str::contains($code, self::RUDE) && ! $this->taken($code, $school->id)) {
                return $code;
            }
        }

        do {
            $code = Str::upper(Str::password(6, numbers: false, symbols: false));
        } while (Str::contains($code, self::RUDE) || $this->taken($code, $school->id));

        return $code;
    }

    /** @throws ValidationException when it is not free, not allowed, or already in use by this school's students */
    public function choose(Institution $school, string $code): void
    {
        $code = Str::upper(trim($code));
        if (! preg_match('/^[A-Z]{2,6}$/', $code)) {
            throw ValidationException::withMessages(['code' => 'Use 2 to 6 English letters, without spaces, numbers or signs.']);
        }
        if ($code === self::COMMON) {
            throw ValidationException::withMessages(['code' => 'ADM cannot be chosen, because many schools had it before. Use letters from your school\'s name.']);
        }

        try {
            DB::transaction(function () use ($school, $code) {
                $row = Institution::query()->lockForUpdate()->findOrFail($school->id);
                if ($this->locked($row)) {
                    throw ValidationException::withMessages(['code' => 'The prefix is already set and cannot be changed, because students have numbers with it.']);
                }
                $settings = $row->settings ?? [];
                $settings['students'] = [...($settings['students'] ?? []), 'admission_prefix' => $code.'-'];
                $row->forceFill(['admission_code' => Str::lower($code), 'settings' => $settings])->save();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => "Another school already uses {$code}. This one is free: {$this->suggest($school)}"]);
        }
        $school->refresh();
    }

    /**
     * The next admission number. Call inside a transaction.
     *
     * @param  array<string, mixed>  $avoid  numbers in small letters (as keys) that are about to be used
     */
    public function nextNumber(Institution $school, array $avoid = []): string
    {
        if ($school->admission_code === null && ! $this->hasNumbers($school)) {
            $this->takeSuggestion($school);
        }
        $prefix = $this->current($school);
        Sequence::query()->where('institution_id', $school->id)->where('key', 'admission')->where('prefix', '!=', $prefix)->update(['prefix' => $prefix]);

        do {
            $number = $this->numbers->next('admission', $school->id, $prefix);
        } while (isset($avoid[Str::lower($number)]) || self::used($number)); // skip numbers typed in by hand

        return $number;
    }

    /** Given to someone in this school, now or before a re-admission. */
    public static function used(string $number): bool
    {
        return Student::query()->withoutGlobalScope('branch')->withTrashed()->where(fn ($q) => $q->orWhereAdmissionNo($number))->exists();
    }

    private function takeSuggestion(Institution $school): void
    {
        for ($try = 1; ; $try++) {
            $school->refresh();
            if ($school->admission_code !== null) {
                return; // chosen in the meantime
            }
            try {
                $this->choose($school, $this->suggest($school));

                return;
            } catch (ValidationException $e) {
                if ($try === 5) {
                    throw $e; // five times taken by another school in the same moment
                }
            }
        }
    }

    private function current(Institution $school): string
    {
        return (string) $this->settings->get($school, 'students.admission_prefix', self::COMMON.'-');
    }

    /** Chosen, and a number was given with it. */
    private function locked(Institution $school): bool
    {
        return $school->admission_code !== null
            && Sequence::query()->where('institution_id', $school->id)->where('key', 'admission')->where('prefix', $this->current($school))->exists();
    }

    private function hasNumbers(Institution $school): bool
    {
        return Sequence::query()->where('institution_id', $school->id)->where('key', 'admission')->exists();
    }

    private function taken(string $code, ?int $exceptId): bool
    {
        return Institution::withTrashed()->where('admission_code', Str::lower($code))->when($exceptId, fn ($q, $id) => $q->whereKeyNot($id))->exists();
    }

    /** @return iterable<string> best first */
    private function candidates(string $name, string $city): iterable
    {
        $letters = fn (string $s) => preg_split('/[^A-Z]+/', Str::upper(Str::ascii($s)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_diff($letters($name), ['OF', 'AND', 'FOR'])) ?: ['SCHOOL'];
        $rest = implode('', array_map(fn ($w) => $w[0], array_slice($words, 1)));
        $start = fn (int $n) => substr(substr($words[0], 0, $n).$rest, 0, 4);

        $base = $start(max(1, 3 - strlen($rest))); // ANS · Iqra School: IQS · Beaconhouse: BEA
        $city = implode('', $letters($city));
        yield $base;
        if ($city !== '') {
            yield $base.$city[0];
            yield $base.substr($city, 0, 2);
        }
        yield $start(2);
        yield $start(3);
        foreach (range('A', 'Z') as $a) {
            yield $base.$a;
        }
        foreach (range('A', 'Z') as $a) {
            foreach (range('A', 'Z') as $b) {
                yield $base.$a.$b;
            }
        }
    }
}
