<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        return [
            'name' => 'Chambre parentale',
            'room_type' => 'bedroom',
            'length' => 420, 'width' => 360, 'height' => 270,
            'openings' => [
                ['opening_type' => 'door', 'wall_id' => 'north', 'position_x' => 20, 'width' => 90, 'height' => 210],
                ['opening_type' => 'window', 'wall_id' => 'east', 'position_x' => 120, 'position_y' => 100, 'width' => 120, 'height' => 120],
            ],
            ...$override,
        ];
    }

    public function test_customer_creates_and_updates_a_room_with_openings(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $id = $this->postJson('/api/v1/rooms', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.dimensions.length', 420)
            ->assertJsonCount(2, 'data.openings')
            ->json('data.id');

        $this->putJson("/api/v1/rooms/{$id}", ['openings' => [
            ['opening_type' => 'door', 'wall_id' => 'south', 'position_x' => 0, 'position_y' => 50, 'width' => 80, 'height' => 200],
        ]])->assertOk()
            ->assertJsonCount(1, 'data.openings')
            ->assertJsonPath('data.openings.0.position_y', 0); // doors start at the floor

        $this->getJson('/api/v1/rooms')->assertJsonCount(1, 'data');
    }

    public function test_openings_must_fit_on_their_wall(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/rooms', $this->payload(['openings' => [
            // The west wall is 360 cm long.
            ['opening_type' => 'window', 'wall_id' => 'west', 'position_x' => 300, 'position_y' => 100, 'width' => 120, 'height' => 100],
            ['opening_type' => 'window', 'wall_id' => 'north', 'position_x' => 0, 'position_y' => 200, 'width' => 100, 'height' => 100],
        ]]))->assertUnprocessable()
            ->assertJsonValidationErrors(['openings.0.width', 'openings.1.height']);
    }

    public function test_rooms_are_private(): void
    {
        $room = User::factory()->create()->rooms()->create(['name' => 'X', 'room_type' => 'bedroom', 'length' => 300, 'width' => 300, 'height' => 250]);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/rooms/{$room->id}")->assertNotFound();
        $this->deleteJson("/api/v1/rooms/{$room->id}")->assertNotFound();
    }

    public function test_merchants_cannot_use_rooms(): void
    {
        Sanctum::actingAs(User::factory()->merchant()->create());

        $this->getJson('/api/v1/rooms')->assertForbidden();
    }

    public function test_scan_media_is_private_and_deletable(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($owner = User::factory()->create());
        $id = $this->postJson('/api/v1/rooms', $this->payload())->json('data.id');

        $this->postJson("/api/v1/rooms/{$id}/scan", ['scan' => UploadedFile::fake()->create('walk.mp4', 500, 'video/mp4')])
            ->assertOk()->assertJsonPath('data.has_scan_media', true)->assertJsonMissingPath('data.scan_media_url');

        $path = $owner->rooms()->first()->scan_media_url;
        Storage::disk('local')->assertExists($path);
        $this->get("/api/v1/rooms/{$id}/scan")->assertOk();

        Sanctum::actingAs(User::factory()->create());
        $this->get("/api/v1/rooms/{$id}/scan")->assertNotFound();

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/v1/rooms/{$id}/scan")->assertOk()->assertJsonPath('data.has_scan_media', false);
        Storage::disk('local')->assertMissing($path);
    }
}
