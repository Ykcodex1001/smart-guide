<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InquiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_multi_store_design_sends_one_inquiry_per_merchant(): void
    {
        [$a, $b] = Store::factory()->count(2)->create();
        $bed = Product::factory()->published()->for($a)->create(['price' => 80000]);
        $stand = Product::factory()->published()->for($b)->create(['price' => 10000]);

        $customer = User::factory()->create();
        $room = $customer->rooms()->create(['name' => 'R', 'room_type' => 'bedroom', 'length' => 400, 'width' => 400, 'height' => 270]);
        $design = $customer->designs()->create(['room_id' => $room->id, 'name' => 'D', 'budget' => 200000, 'design_status' => 'suggestion']);
        $design->items()->create(['product_id' => $bed->id, 'unit_price_snapshot' => 80000]);
        $design->items()->create(['product_id' => $stand->id, 'unit_price_snapshot' => 10000, 'position_x' => 0.5]);
        $design->items()->create(['product_id' => $stand->id, 'unit_price_snapshot' => 10000, 'position_x' => 3.5]);

        Sanctum::actingAs($customer);
        $res = $this->postJson('/api/v1/inquiries', ['design_id' => $design->id, 'message' => 'Disponible ?'])
            ->assertCreated()->assertJsonCount(2, 'data');

        $forB = collect($res->json('data'))->firstWhere('store.id', $b->id);
        $this->assertSame(20000.0, (float) $forB['total_price']);
        $this->assertSame(2, $forB['items'][0]['quantity']);
        $this->assertSame('saved', $design->fresh()->design_status);

        // Merchant B sees only their inquiry, with the customer's contact, and is notified.
        Sanctum::actingAs($b->owner);
        $this->getJson('/api/v1/inquiries')->assertJsonCount(1, 'data')->assertJsonPath('data.0.customer.phone', $customer->phone);
        $this->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.data.type', 'inquiry_received');

        $this->putJson("/api/v1/inquiries/{$forB['id']}", ['status' => 'confirmed'])->assertOk()->assertJsonPath('data.status', 'confirmed');

        // Merchant A cannot see B's inquiry.
        Sanctum::actingAs($a->owner);
        $this->getJson("/api/v1/inquiries/{$forB['id']}")->assertNotFound();

        // The customer can only cancel.
        Sanctum::actingAs($customer);
        $this->putJson("/api/v1/inquiries/{$forB['id']}", ['status' => 'confirmed'])->assertUnprocessable();
        $this->putJson("/api/v1/inquiries/{$forB['id']}", ['status' => 'cancelled'])->assertOk();
    }

    public function test_inquiry_uses_current_prices(): void
    {
        $store = Store::factory()->create();
        $product = Product::factory()->published()->for($store)->create(['price' => 50000]);
        $customer = User::factory()->create();
        $room = $customer->rooms()->create(['name' => 'R', 'room_type' => 'bedroom', 'length' => 400, 'width' => 400, 'height' => 270]);
        $design = $customer->designs()->create(['room_id' => $room->id, 'name' => 'D', 'budget' => 100000]);
        $design->items()->create(['product_id' => $product->id, 'unit_price_snapshot' => 45000]);

        Sanctum::actingAs($customer);
        $this->postJson('/api/v1/inquiries', ['design_id' => $design->id])
            ->assertCreated()->assertJsonPath('data.0.total_price', 50000);
    }
}
