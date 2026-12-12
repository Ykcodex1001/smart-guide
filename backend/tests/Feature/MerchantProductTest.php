<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Design;
use App\Models\Product;
use App\Models\Room;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\MakesGlbFiles;
use Tests\TestCase;

class MerchantProductTest extends TestCase
{
    use MakesGlbFiles, RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->store = Store::factory()->create();
        Sanctum::actingAs($this->store->owner);
    }

    private function productPayload(array $override = []): array
    {
        return [
            'name' => 'Lit Andalous',
            'category_id' => Category::create(['slug' => 'beds', 'name' => 'Beds'])->id,
            'price' => 85000,
            'length' => 200,
            'width' => 160,
            'height' => 110,
            ...$override,
        ];
    }

    public function test_full_flow_create_upload_model_and_publish(): void
    {
        $id = $this->postJson('/api/v1/merchant/products', $this->productPayload([
            'images' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('side.jpg')],
        ]))->assertCreated()
            ->assertJsonPath('data.is_published', false)
            ->assertJsonPath('data.dimensions.unit', 'cm')
            ->assertJsonPath('data.publish_blockers', ['model_3d'])
            ->json('data.id');

        $this->postJson("/api/v1/merchant/products/{$id}/publish")
            ->assertUnprocessable()->assertJsonPath('publish_blockers', ['model_3d']);

        $this->postJson("/api/v1/merchant/products/{$id}/model", ['model' => $this->fakeGlb()])
            ->assertOk()->assertJsonPath('data.scan_status', 'approved')->assertJsonPath('data.can_publish', true);

        Storage::disk('public')->assertExists(Product::find($id)->model_3d_url);

        $this->postJson("/api/v1/merchant/products/{$id}/publish")->assertOk()->assertJsonPath('data.is_published', true);

        // Now visible in the public catalog.
        $this->getJson('/api/v1/products')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
    }

    public function test_rejects_files_that_are_not_glb(): void
    {
        $product = Product::factory()->for($this->store)->create();

        $this->postJson("/api/v1/merchant/products/{$product->id}/model", [
            'model' => UploadedFile::fake()->createWithContent('fake.glb', 'not a model at all'),
        ])->assertUnprocessable()->assertJsonValidationErrors('model');
    }

    public function test_rejects_models_with_wrong_dimensions(): void
    {
        $product = Product::factory()->for($this->store)->create(['length' => 200, 'width' => 160, 'height' => 110]);

        // Built in centimeters instead of meters: 100x too big.
        $this->postJson("/api/v1/merchant/products/{$product->id}/model", ['model' => $this->fakeGlb(200, 160, 110)])
            ->assertUnprocessable()->assertJsonValidationErrors('model');

        // Wrong proportions.
        $this->postJson("/api/v1/merchant/products/{$product->id}/model", ['model' => $this->fakeGlb(2.0, 1.6, 0.5)])
            ->assertUnprocessable();

        // Rotated a quarter turn on the floor is fine (length and width swapped), as is 3% off.
        $this->postJson("/api/v1/merchant/products/{$product->id}/model", ['model' => $this->fakeGlb(1.6, 2.06, 1.1)])
            ->assertOk();
    }

    public function test_validation_requires_dimensions_and_price(): void
    {
        $this->postJson('/api/v1/merchant/products', ['name' => 'X'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id', 'price', 'length', 'width', 'height']);
    }

    public function test_merchant_cannot_touch_another_merchants_product(): void
    {
        $other = Product::factory()->create();

        $this->getJson("/api/v1/merchant/products/{$other->id}")->assertNotFound();
        $this->putJson("/api/v1/merchant/products/{$other->id}", ['price' => 1])->assertNotFound();
        $this->deleteJson("/api/v1/merchant/products/{$other->id}")->assertNotFound();
        $this->postJson("/api/v1/merchant/products/{$other->id}/publish")->assertNotFound();
    }

    public function test_listing_shows_only_own_products(): void
    {
        Product::factory()->for($this->store)->count(2)->create();
        Product::factory()->create();

        $this->getJson('/api/v1/merchant/products')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_product_used_in_a_design_cannot_be_deleted(): void
    {
        $product = Product::factory()->for($this->store)->published()->create();
        $customer = User::factory()->create();
        $room = $customer->rooms()->create(['name' => 'R', 'room_type' => 'bedroom', 'length' => 400, 'width' => 300, 'height' => 270]);
        $design = $customer->designs()->create(['room_id' => $room->id, 'name' => 'D', 'budget' => 250000]);
        $design->items()->create(['product_id' => $product->id, 'unit_price_snapshot' => $product->price]);

        $this->deleteJson("/api/v1/merchant/products/{$product->id}")->assertStatus(409);

        $this->postJson("/api/v1/merchant/products/{$product->id}/unpublish")->assertOk()
            ->assertJsonPath('data.is_published', false);
    }

    public function test_delete_removes_product_and_files(): void
    {
        $id = $this->postJson('/api/v1/merchant/products', $this->productPayload([
            'images' => [UploadedFile::fake()->image('a.jpg')],
        ]))->json('data.id');
        $image = Product::find($id)->images()->first()->url;

        $this->deleteJson("/api/v1/merchant/products/{$id}")->assertNoContent();

        $this->assertDatabaseMissing('products', ['id' => $id]);
        Storage::disk('public')->assertMissing($image);
    }

    public function test_published_product_keeps_its_last_image(): void
    {
        $product = Product::factory()->for($this->store)->published()->create();
        $image = $product->images()->first();

        $this->deleteJson("/api/v1/merchant/products/{$product->id}/images/{$image->id}")->assertUnprocessable();
    }

    public function test_variants(): void
    {
        $product = Product::factory()->for($this->store)->create(['price' => 50000]);

        $vid = $this->postJson("/api/v1/merchant/products/{$product->id}/variants", [
            'color' => 'Noyer', 'material' => 'Bois massif', 'price_adjustment' => 5000,
            'model' => $this->fakeGlb(2.0, 1.6, 1.0),
        ])->assertCreated()->assertJsonPath('data.price_adjustment', 5000)->json('data.id');

        $this->postJson("/api/v1/merchant/products/{$product->id}/variants", ['price_adjustment' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['color', 'material']);

        // Variant price cannot drop below zero.
        $this->putJson("/api/v1/merchant/products/{$product->id}/variants/{$vid}", ['price_adjustment' => -60000])
            ->assertUnprocessable();

        $this->putJson("/api/v1/merchant/products/{$product->id}/variants/{$vid}", ['color' => 'Blanc'])
            ->assertOk()->assertJsonPath('data.color', 'Blanc');

        $this->deleteJson("/api/v1/merchant/products/{$product->id}/variants/{$vid}")->assertNoContent();
    }

    public function test_customer_cannot_manage_products(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/merchant/products')->assertForbidden();
    }
}
