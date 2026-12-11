<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'category_id' => Category::firstOrCreate(['slug' => 'beds'], ['name' => 'Beds'])->id,
            'name' => ucfirst(fake()->words(2, true)),
            'description' => fake()->sentence(),
            'price' => fake()->numberBetween(10, 200) * 1000,
            'length' => 200,
            'width' => 160,
            'height' => 100,
            'scan_status' => 'none',
            'is_published' => false,
        ];
    }

    /** Has an approved model and one image, and is published. */
    public function published(): static
    {
        return $this->state(['model_3d_url' => 'products/demo/model.glb', 'scan_status' => 'approved', 'is_published' => true])
            ->afterCreating(fn (Product $p) => $p->images()->create(['url' => 'products/demo/1.jpg']));
    }
}
