<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_published_products_of_active_stores_are_listed(): void
    {
        $visible = Product::factory()->published()->create();
        Product::factory()->create(); // draft
        Product::factory()->published()->for(Store::factory()->state(['is_active' => false]))->create();

        $this->getJson('/api/v1/products')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id);
    }

    public function test_filters_by_store_category_price_and_size(): void
    {
        $bedroom = Category::create(['slug' => 'bedroom', 'name' => 'Bedroom']);
        $beds = Category::create(['slug' => 'beds', 'name' => 'Beds', 'parent_id' => $bedroom->id]);
        $sofas = Category::create(['slug' => 'sofas', 'name' => 'Sofas']);
        [$a, $b] = Store::factory()->count(2)->create();

        $bigBed = Product::factory()->published()->for($a)->create(['category_id' => $beds->id, 'price' => 120000, 'length' => 220, 'width' => 180]);
        $smallBed = Product::factory()->published()->for($b)->create(['category_id' => $beds->id, 'price' => 60000, 'length' => 190, 'width' => 90]);
        $sofa = Product::factory()->published()->for($b)->create(['category_id' => $sofas->id, 'price' => 90000, 'length' => 240, 'width' => 95]);

        $ids = fn (string $q) => collect($this->getJson("/api/v1/products?{$q}")->assertOk()->json('data'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$smallBed->id, $sofa->id], $ids("store_ids[]={$b->id}"));
        // Parent category includes its sub-categories.
        $this->assertSame([$bigBed->id, $smallBed->id], $ids("category_id={$bedroom->id}"));
        $this->assertSame([$smallBed->id, $sofa->id], $ids('max_price=100000'));
        // A 100 x 200 cm space fits the small bed in either orientation, but not the sofa.
        $this->assertSame([$smallBed->id], $ids('max_length=100&max_width=200'));
    }

    public function test_sorting_by_price(): void
    {
        Product::factory()->published()->create(['price' => 30000]);
        Product::factory()->published()->create(['price' => 10000]);
        Product::factory()->published()->create(['price' => 20000]);

        $prices = $this->getJson('/api/v1/products?sort=price_asc')->json('data.*.price');

        $this->assertSame([10000, 20000, 30000], array_map('intval', $prices));
    }

    public function test_stock_is_hidden_unless_the_merchant_shows_it(): void
    {
        $hidden = Product::factory()->published()->create(['stock_quantity' => 4, 'show_stock' => false]);
        $shown = Product::factory()->published()->create(['stock_quantity' => 7, 'show_stock' => true]);

        $this->getJson("/api/v1/products/{$hidden->id}")->assertOk()->assertJsonMissingPath('data.stock_quantity');
        $this->getJson("/api/v1/products/{$shown->id}")->assertOk()->assertJsonPath('data.stock_quantity', 7);
    }

    public function test_product_detail_includes_store_images_and_variants(): void
    {
        $product = Product::factory()->published()->create();
        $product->variants()->create(['color' => 'Gris', 'price_adjustment' => 3000]);

        $this->getJson("/api/v1/products/{$product->id}")->assertOk()
            ->assertJsonPath('data.store.id', $product->store_id)
            ->assertJsonCount(1, 'data.images')
            ->assertJsonPath('data.variants.0.color', 'Gris');
    }

    public function test_draft_product_detail_is_not_found(): void
    {
        $this->getJson('/api/v1/products/'.Product::factory()->create()->id)->assertNotFound();
    }
}
