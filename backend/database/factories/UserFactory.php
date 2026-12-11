<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '0'.fake()->unique()->numerify('5########'),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Customer,
            'locale' => 'ar',
        ];
    }

    public function merchant(): static
    {
        return $this->state(['role' => UserRole::Merchant]);
    }

    public function admin(): static
    {
        return $this->state(['role' => UserRole::Admin]);
    }
}
