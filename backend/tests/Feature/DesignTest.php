<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Design;
use App\Models\Product;
use App\Models\Room;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Runs the real Python design engine. */
class DesignTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Room $room;

    private Store $storeA;

    private Store $storeB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CategorySeeder::class);
        [$this->storeA, $this->storeB] = Store::factory()->count(2)->create();

        $this->product($this->storeA, 'beds', 85000, 200, 160, 110);
        $this->product($this->storeB, 'beds', 42000, 190, 90, 95);
        $this->product($this->storeA, 'wardrobes', 98000, 150, 60, 210);
        $this->product($this->storeB, 'wardrobes', 60000, 100, 55, 200);
        $this->product($this->storeA, 'nightstands', 12000, 45, 40, 55);
        $this->product($this->storeB, 'dressers', 36000, 120, 45, 85);

        $this->customer = User::factory()->create();
        $this->room = $this->customer->rooms()->create(['name' => 'Chambre', 'room_type' => 'bedroom', 'length' => 420, 'width' => 360, 'height' => 270]);
        $this->room->openings()->create(['opening_type' => 'door', 'wall_id' => 'south', 'position_x' => 300, 'position_y' => 0, 'width' => 90, 'height' => 210]);
        Sanctum::actingAs($this->customer);
    }

    private function product(Store $store, string $category, float $price, float $l, float $w, float $h): Product
    {
        return Product::factory()->published()->for($store)->create([
            'category_id' => Category::where('slug', $category)->value('id'),
            'price' => $price, 'length' => $l, 'width' => $w, 'height' => $h,
        ]);
    }

    private function generate(array $override = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/designs/generate', ['room_id' => $this->room->id, 'budget' => 250000, ...$override]);
    }

    public function test_generates_designs_within_budget_from_real_products(): void
    {
        $res = $this->generate()->assertCreated();

        foreach ($res->json('data') as $design) {
            $this->assertLessThanOrEqual(250000, $design['total_price']);
            $this->assertFalse($design['over_budget']);
            $this->assertSame('suggestion', $design['design_status']);
            $this->assertContains('beds', array_column($design['items'], 'category'));
            foreach ($design['items'] as $item) {
                $this->assertTrue(Product::whereKey($item['product_id'])->published()->exists());
            }
            $this->assertEqualsWithDelta($design['total_price'], array_sum(array_column($design['by_store'], 'subtotal')), 0.01);
        }
    }

    public function test_single_store_design_uses_only_that_store(): void
    {
        $res = $this->generate(['store_ids' => [$this->storeB->id]])->assertCreated();

        foreach ($res->json('data') as $design) {
            $this->assertSame([$this->storeB->id], array_unique(array_column(array_column($design['items'], 'store'), 'id')));
        }
    }

    public function test_budget_too_low_is_explained_in_the_users_language(): void
    {
        $this->generate(['budget' => 20000])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'budget_too_low')
            ->assertJsonPath('error.min_price', 42000);

        $msg = $this->postJson('/api/v1/designs/generate', ['room_id' => $this->room->id, 'budget' => 20000], ['Accept-Language' => 'ar'])
            ->json('message');
        $this->assertStringContainsString('42 000', $msg);
        $this->assertStringContainsString('الميزانية', $msg);
    }

    public function test_regenerating_replaces_previous_suggestions_but_keeps_saved_designs(): void
    {
        $first = $this->generate()->json('data.0.id');
        $this->putJson("/api/v1/designs/{$first}", ['design_status' => 'saved', 'name' => 'Ma chambre'])->assertOk();

        $this->generate()->assertCreated();

        $this->assertSame('saved', Design::find($first)->design_status);
        $this->getJson('/api/v1/designs')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ma chambre');
        $this->assertGreaterThan(0, count($this->getJson('/api/v1/designs?status=suggestion')->json('data')));
    }

    public function test_cannot_generate_for_someone_elses_room(): void
    {
        $other = User::factory()->create()->rooms()->create(['name' => 'X', 'room_type' => 'bedroom', 'length' => 400, 'width' => 400, 'height' => 250]);

        $this->generate(['room_id' => $other->id])->assertNotFound();
    }

    public function test_edit_move_replace_remove_and_live_total(): void
    {
        $design = $this->generate()->json('data.0');
        $id = $design['id'];
        $total = $design['total_price'];
        $nightstand = Product::whereHas('category', fn ($q) => $q->where('slug', 'nightstands'))->first();

        // Add a product in a free spot: total rises by its price.
        $added = $this->postJson("/api/v1/designs/{$id}/products", [
            'product_id' => $nightstand->id, 'position' => ['x' => 2.1, 'z' => 1.8], 'rotation_y' => 0,
        ]);
        if ($added->status() === 422) {
            // That spot was taken by the generated layout: try the room center with a quarter turn.
            $added = $this->postJson("/api/v1/designs/{$id}/products", [
                'product_id' => $nightstand->id, 'position' => ['x' => 3.0, 'z' => 1.6], 'rotation_y' => 90,
            ]);
        }
        $added->assertCreated();
        $this->assertEqualsWithDelta($total + 12000, $added->json('data.total_price'), 0.01);
        $itemId = collect($added->json('data.items'))->sortByDesc('id')->first()['id'];

        // Moving through a wall is refused.
        $this->putJson("/api/v1/designs/{$id}/products/{$itemId}/position", ['position' => ['x' => 0.0, 'z' => 1.8]])
            ->assertUnprocessable()->assertJsonPath('issues.0.code', 'outside_room');

        // Remove: total goes back.
        $this->deleteJson("/api/v1/designs/{$id}/products/{$itemId}")->assertOk()->assertJsonPath('data.total_price', $total);

        // Replace the bed with the cheaper one from another store.
        $bedItem = collect($design['items'])->firstWhere('category', 'beds');
        $cheapBed = Product::where('price', 42000)->first();
        if ($bedItem['product_id'] !== $cheapBed->id) {
            $this->putJson("/api/v1/designs/{$id}/products/{$bedItem['id']}", ['product_id' => $cheapBed->id])
                ->assertOk()
                ->assertJsonPath('data.total_price', $total - 85000 + 42000);
        }
    }

    public function test_cannot_add_unpublished_products(): void
    {
        $id = $this->generate()->json('data.0.id');
        $draft = Product::factory()->for($this->storeA)->create();

        $this->postJson("/api/v1/designs/{$id}/products", ['product_id' => $draft->id, 'position' => ['x' => 2, 'z' => 2]])
            ->assertUnprocessable()->assertJsonValidationErrors('product_id');
    }

    public function test_over_budget_warning_with_cheaper_alternatives(): void
    {
        $design = $this->generate(['store_ids' => [$this->storeA->id], 'budget' => 250000])->json('data.0');
        $this->putJson("/api/v1/designs/{$design['id']}", ['budget' => 100000])->assertJsonPath('data.over_budget', true);
        // A cheaper bed of the same size exists in another store.
        $this->product($this->storeB, 'beds', 50000, 200, 160, 100);

        $res = $this->postJson("/api/v1/designs/{$design['id']}/validate-budget")->assertOk()
            ->assertJsonPath('over_budget', true);
        $this->assertNotEmpty($res->json('message'));
        $this->assertContains(50000, array_map('intval', array_column(array_column($res->json('suggestions'), 'with'), 'price')));
    }

    public function test_recalculate_picks_up_current_prices(): void
    {
        $design = $this->generate()->json('data.0');
        $bed = Product::find(collect($design['items'])->firstWhere('category', 'beds')['product_id']);
        $bed->update(['price' => $bed->price + 5000]);

        $this->postJson("/api/v1/designs/{$design['id']}/recalculate")->assertOk()
            ->assertJsonPath('data.total_price', $design['total_price'] + 5000)
            ->assertJsonCount(1, 'price_changes');
    }

    public function test_realistic_photo_renders_exactly_the_designs_products(): void
    {
        Storage::fake(Media::DISK);
        foreach (Product::all() as $p) {
            Storage::disk(Media::DISK)->put("products/{$p->id}/model.glb", 'glb');
            $p->update(['model_3d_url' => "products/{$p->id}/model.glb"]);
        }
        $this->room->update(['wall_color' => '#95c9a6', 'floor_color' => '#b88150']);
        $design = $this->generate()->assertCreated()->json('data.0');

        $scene = null;
        Process::fake(function (PendingProcess $process) use (&$scene) {
            $cmd = $process->command;
            $scene = json_decode(file_get_contents($cmd[2]), true);
            $img = imagecreatetruecolor(8, 8);
            imagepng($img, $cmd[3]);

            return Process::result();
        });

        $this->getJson("/api/v1/designs/{$design['id']}/render")->assertOk()->assertJsonPath('data.status', 'none');
        $res = $this->postJson("/api/v1/designs/{$design['id']}/render")->assertAccepted();
        // The queue runs synchronously in tests: the photo is ready.
        $res = $this->getJson("/api/v1/designs/{$design['id']}/render")->assertOk()
            ->assertJsonPath('data.status', 'done')
            ->assertJsonPath('data.stale', false);
        $this->assertStringEndsWith('.jpg', $res->json('data.url'));
        Storage::disk(Media::DISK)->assertExists(Design::find($design['id'])->render_path);

        // Same products, same places, the room's real size, colors and door.
        $this->assertCount(count($design['items']), $scene['items']);
        foreach ($design['items'] as $i => $item) {
            $this->assertEqualsWithDelta($item['position']['x'], $scene['items'][$i]['x'], 0.001);
            $this->assertStringEndsWith("products/{$item['product_id']}/model.glb", $scene['items'][$i]['model']);
        }
        $this->assertEqualsWithDelta(4.2, $scene['room']['length'], 0.001);
        $this->assertSame('#95c9a6', $scene['room']['wall_color']);
        $this->assertSame(['type' => 'door', 'wall' => 'south', 'start' => 3, 'width' => 0.9, 'bottom' => 0, 'height' => 2.1], $scene['room']['openings'][0]);

        // Someone else's design: not found.
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/v1/designs/{$design['id']}/render")->assertNotFound();
    }

    public function test_failed_render_is_reported(): void
    {
        $design = $this->generate()->assertCreated()->json('data.0');
        // No 3D models on these products: the render cannot run.
        $this->postJson("/api/v1/designs/{$design['id']}/render", [], ['Accept-Language' => 'ar'])->assertAccepted();
        $this->getJson("/api/v1/designs/{$design['id']}/render", ['Accept-Language' => 'ar'])
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.message', 'تعذر إنشاء الصورة الواقعية. حاول مرة أخرى.');
    }
}
