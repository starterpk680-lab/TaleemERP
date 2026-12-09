<?php

namespace Database\Factories;

use App\Models\Institution;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'user_type' => User::TYPE_STAFF,
            'status' => User::STATUS_ACTIVE,
            'remember_token' => Str::random(10),
        ];
    }

    public function superAdmin(): static
    {
        return $this->state(['user_type' => User::TYPE_SUPER_ADMIN, 'institution_id' => null]);
    }

    public function forInstitution(Institution $institution): static
    {
        return $this->state(['institution_id' => $institution->id]);
    }

    public function owner(): static
    {
        return $this->state(['is_owner' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => User::STATUS_INACTIVE]);
    }

    public function unverified(): static
    {
        return $this->state(['email_verified_at' => null]);
    }
}
