<?php

namespace App\Modules\Students;

use App\Core\Tenancy\TenantContext;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Parent and student logins, for one person or a whole class. One parent login covers every
 * child of the family. Parents sign in with their mobile number or CNIC, students with their
 * admission number (ans00001) or B-Form.
 */
class PortalLogins
{
    /** Easy to read on a printed slip: no l, 1, i, o or 0. */
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyz23456789';

    public function __construct(private TenantContext $tenant) {}

    public static function readablePassword(int $length = 8): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        return $out;
    }

    /** Why this parent cannot get a login, or null. */
    public function parentProblem(Guardian $guardian): ?string
    {
        if (! $guardian->phone && ! $guardian->cnic) {
            return 'Add the parent’s mobile number or CNIC first — they sign in with it.';
        }
        if ($guardian->phone && $this->accounts()->where('phone', $guardian->phone)->exists()) {
            return 'This mobile number is already used by another account in your institution.';
        }
        if (! $guardian->phone && $this->accounts()->where('username', $guardian->cnic)->exists()) {
            return 'This CNIC is already used by another account in your institution.';
        }

        return null;
    }

    public function studentUsername(Student $student): string
    {
        return Str::lower((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $student->admission_no));
    }

    public function studentProblem(Student $student): ?string
    {
        $username = $this->studentUsername($student);

        return match (true) {
            $username === '' => 'The admission number has no letters or digits to make a username from.',
            $this->accounts()->where('username', $username)->exists() => "The username {$username} is already taken.",
            default => null,
        };
    }

    /** Check parentProblem() first. */
    public function createParent(Guardian $guardian, string $password, User $by): User
    {
        return $this->create($guardian, ['name' => $guardian->name, 'phone' => $guardian->phone, 'username' => $guardian->phone ? null : $guardian->cnic, 'user_type' => User::TYPE_PARENT], $password, $by);
    }

    /** Check studentProblem() first. */
    public function createStudent(Student $student, string $password, User $by): User
    {
        return $this->create($student, ['name' => $student->name, 'username' => $this->studentUsername($student), 'user_type' => User::TYPE_STUDENT], $password, $by);
    }

    /** Has a login that was never used: a lost slip can be made again without disturbing anyone. */
    public static function neverUsed(User $user): bool
    {
        return $user->last_login_at === null && $user->must_change_password && $user->isActive();
    }

    /**
     * What there is to do for these students.
     *
     * @param  Collection<int, Student>  $students  with guardians.user, user and currentEnrollment
     * @param  'parents'|'students'  $who
     * @return array{ready: list<array<string, mixed>>, unused: list<array<string, mixed>>, in_use: int, blocked: list<array<string, mixed>>}
     */
    public function plan(Collection $students, string $who): array
    {
        $out = ['ready' => [], 'unused' => [], 'in_use' => 0, 'blocked' => []];
        $phones = $who === 'parents' ? $this->accounts()->whereNotNull('phone')->pluck('id', 'phone') : collect();
        $usernames = $this->accounts()->whereNotNull('username')->pluck('id', 'username');
        $groups = $who === 'parents'
            ? $students->groupBy(fn (Student $s) => $this->guardianFor($s)->id ?? 'none-'.$s->id)
            : $students->groupBy('id');

        foreach ($groups as $children) {
            /** @var Collection<int, Student> $children */
            $first = $children->first();
            $person = $who === 'parents' ? $this->guardianFor($first) : $first;
            $row = ['id' => $person?->id, 'student_id' => $first->id, 'name' => $person->name ?? $first->name, 'children' => $children->map(fn (Student $s) => ['name' => $s->name, 'class' => $s->currentEnrollment?->label()])->values()->all()];
            if ($person?->user) {
                self::neverUsed($person->user) ? $out['unused'][] = $row : $out['in_use']++;

                continue;
            }
            $reason = match (true) {
                $person === null => 'No parent or guardian is recorded.',
                $person instanceof Student => $usernames->has($this->studentUsername($person)) || $this->studentUsername($person) === '' ? $this->studentProblem($person) : null,
                ! $person->phone && ! $person->cnic => $this->parentProblem($person),
                $person->phone ? $phones->has($person->phone) : $usernames->has($person->cnic) => $this->parentProblem($person),
                default => null,
            };
            if ($reason !== null) {
                $out['blocked'][] = $row + ['reason' => $reason];

                continue;
            }
            $out['ready'][] = $row;
        }

        return $out;
    }

    /** The parent who gets the login: one who has it already, else the main contact, else another parent with a number. */
    private function guardianFor(Student $student): ?Guardian
    {
        $main = $student->primaryGuardian();

        return $student->guardians->first(fn (Guardian $g) => $g->user !== null)
            ?? ($main?->phone || $main?->cnic ? $main : null)
            ?? $student->guardians->first(fn (Guardian $g) => $g->phone || $g->cnic)
            ?? $main;
    }

    /** @param  array<string, mixed>  $attributes */
    private function create(Guardian|Student $person, array $attributes, string $password, User $by): User
    {
        return DB::transaction(function () use ($person, $attributes, $password, $by) {
            $user = new User([...$attributes, 'email' => null, 'password' => $password, 'status' => User::STATUS_ACTIVE, 'must_change_password' => true]);
            $user->institution_id = $this->tenant->id();
            $user->created_by = $by->id;
            $user->save();
            $person->forceFill(['user_id' => $user->id])->save();

            return $user;
        });
    }

    private function accounts()
    {
        return User::query()->where('institution_id', $this->tenant->id());
    }
}
