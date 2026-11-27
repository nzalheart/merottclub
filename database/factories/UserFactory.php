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
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'nickname' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => 'member',
            'phone' => fake()->optional(0.8)->e164PhoneNumber(),
            'address' => fake()->optional(0.7)->city() . ', ' . fake()->country(),
            'date_of_birth' => fake()->optional(0.6)->dateTimeBetween('-45 years', '-16 years')?->format('Y-m-d'),
            'status' => 'active',
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'admin',
        ]);
    }

    public function manager(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'manager',
        ]);
    }

    public function member(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'member',
            'status' => 'active',
        ]);
    }

    public function guest(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => User::ROLE_GUEST,
            'status' => 'active',
            'nickname' => null,
            'team' => fake()->optional(0.7)->company(),
            'password' => Hash::make(Str::random(64)),
        ]);
    }
}
