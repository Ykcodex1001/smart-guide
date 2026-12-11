<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Store> */
class StoreFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->merchant(),
            'store_name' => 'Meubles '.fake()->unique()->lastName(),
            'description' => fake()->sentence(),
            'address' => fake()->streetAddress(),
            'wilaya' => fake()->randomElement(['Alger', 'Oran', 'Constantine', 'Sétif', 'Blida']),
            'phone' => '0'.fake()->numerify('5########'),
            'is_active' => true,
        ];
    }
}
