<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => User::ROLE_OPERASIONAL,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    /** Akun khusus Digital Marketing (seperti adminzahran). */
    public function marketing(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_MARKETING,
        ]);
    }

    /** Akun operasional tanpa Digital Marketing (seperti adminsyifa). */
    public function operasional(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_OPERASIONAL,
        ]);
    }

    public function tourLeader(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_TOUR_LEADER,
        ]);
    }

    public function owner(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_OWNER,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
