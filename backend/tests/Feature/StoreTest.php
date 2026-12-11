<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_creates_and_updates_their_store(): void
    {
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->merchant()->create());

        $this->getJson('/api/v1/merchant/store')->assertNotFound();

        $this->postJson('/api/v1/merchant/store', [
            'store_name' => 'Meubles El Djazair',
            'wilaya' => 'Alger',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ])->assertCreated()->assertJsonPath('data.store_name', 'Meubles El Djazair');

        Storage::disk('public')->assertExists(Store::first()->logo);

        $this->postJson('/api/v1/merchant/store', ['store_name' => 'Second'])->assertStatus(409);

        $this->putJson('/api/v1/merchant/store', ['description' => 'Salons et chambres'])
            ->assertOk()
            ->assertJsonPath('data.description', 'Salons et chambres')
            ->assertJsonPath('data.store_name', 'Meubles El Djazair');
    }

    public function test_customer_cannot_use_merchant_endpoints(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/merchant/store', ['store_name' => 'X'])->assertForbidden();
    }

    public function test_guest_cannot_use_merchant_endpoints(): void
    {
        $this->getJson('/api/v1/merchant/store')->assertUnauthorized();
    }

    public function test_public_store_listing_hides_inactive_stores(): void
    {
        Store::factory()->create(['store_name' => 'Meubles Oran', 'wilaya' => 'Oran']);
        $hidden = Store::factory()->create(['is_active' => false]);

        $this->getJson('/api/v1/stores')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/stores?wilaya=Alger')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/stores/{$hidden->id}")->assertNotFound();
    }

    public function test_categories_are_localized(): void
    {
        $this->seed(CategorySeeder::class);

        $this->getJson('/api/v1/categories', ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'bedroom')
            ->assertJsonPath('data.0.name', 'غرفة النوم')
            ->assertJsonPath('data.0.children.0.name', 'أسرّة');
    }
}
