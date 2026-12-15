<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ScanPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomImportTest extends TestCase
{
    use RefreshDatabase;

    /** A 4.20 x 3.60 m room, rotated by $deg and moved, as a scan would report it. */
    private function plan(float $deg = 30, array $shift = [5.0, -2.0]): array
    {
        $a = deg2rad($deg);
        $p = fn ($x, $z) => [round($x * cos($a) - $z * sin($a) + $shift[0], 4), round($x * sin($a) + $z * cos($a) + $shift[1], 4)];
        $corners = [[0, 0], [4.2, 0], [4.2, 3.6], [0, 3.6]];
        $walls = [];
        foreach ($corners as $i => $c) {
            $n = $corners[($i + 1) % 4];
            $walls[] = ['start' => $p(...$c), 'end' => $p(...$n), 'height' => 2.7];
        }

        return [
            'walls' => $walls,
            'openings' => [
                // Door on the z = 3.6 wall, from x = 3.0 to 3.9.
                ['type' => 'door', 'center' => $p(3.45, 3.6), 'width' => 0.9, 'height' => 2.1, 'bottom' => 0],
                // Window on the x = 4.2 wall, from z = 1.1 to 2.5, sill at 1.0 m.
                ['type' => 'window', 'center' => $p(4.2, 1.8), 'width' => 1.4, 'height' => 1.2, 'bottom' => 1.0],
            ],
        ];
    }

    private function assertRoom(array $data): void
    {
        $this->assertEqualsWithDelta(420, $data['dimensions']['length'], 0.5);
        $this->assertEqualsWithDelta(360, $data['dimensions']['width'], 0.5);
        $this->assertEqualsWithDelta(270, $data['dimensions']['height'], 0.5);

        $door = collect($data['openings'])->firstWhere('opening_type', 'door');
        $window = collect($data['openings'])->firstWhere('opening_type', 'window');
        // The scan has no notion of north: the room can come out turned 180°.
        $this->assertContains($door['wall_id'], ['north', 'south']);
        $this->assertContains(round($door['position_x']), [300.0, 30.0]);
        $this->assertEqualsWithDelta(90, $door['width'], 0.5);
        $this->assertContains($window['wall_id'], ['east', 'west']);
        $this->assertContains(round($window['position_x']), [110.0, 110.0]);
        $this->assertEqualsWithDelta(100, $window['position_y'], 0.5);
        // Door and window keep their relative placement (adjacent walls, door near the window's corner).
        $this->assertSame($door['wall_id'] === 'south', $window['wall_id'] === 'east');
    }

    public function test_imports_a_measured_floor_plan(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $res = $this->postJson('/api/v1/rooms/import', ['name' => 'Salon', 'room_type' => 'living-room', 'floor_plan' => $this->plan()])
            ->assertCreated()
            ->assertJsonPath('data.capture_source', 'floor_plan')
            ->assertJsonCount(0, 'warnings');
        $this->assertRoom($res->json('data'));
    }

    public function test_imports_an_android_arcore_scan_with_measured_colors(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'customer']));
        $plan = $this->plan() + ['source' => 'arcore'];
        $this->postJson('/api/v1/rooms/import', [
            'name' => 'Chambre', 'room_type' => 'bedroom', 'floor_plan' => $plan,
            'wall_color' => '#A8C3B0', 'floor_color' => '#b88150',
        ])
            ->assertCreated()
            ->assertJsonPath('data.capture_source', 'arcore')
            ->assertJsonPath('data.appearance.wall_color', '#a8c3b0')
            ->assertJsonPath('data.appearance.floor_color', '#b88150')
            ->assertJsonPath('data.appearance.from_photos', true);

        $this->postJson('/api/v1/rooms/import', ['name' => 'X', 'room_type' => 'bedroom', 'floor_plan' => $plan, 'wall_color' => 'green'])
            ->assertUnprocessable();
    }

    public function test_imports_an_apple_roomplan_scan(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $plan = $this->plan(-20, [1.5, 0.7]);
        $floorY = -1.4; // ARKit world origin is at the phone, not the floor
        $surface = function (array $start, array $end, float $height, float $bottom) use ($floorY) {
            $dx = $end[0] - $start[0];
            $dz = $end[1] - $start[1];
            $len = hypot($dx, $dz);
            [$ux, $uz] = [$dx / $len, $dz / $len];
            // Column-major 4x4: X axis along the surface, Y up, Z normal.
            return [
                'dimensions' => [$len, $height, 0],
                'transform' => [$ux, 0, $uz, 0, 0, 1, 0, 0, -$uz, 0, $ux, 0,
                    ($start[0] + $end[0]) / 2, $floorY + $bottom + $height / 2, ($start[1] + $end[1]) / 2, 1],
            ];
        };
        $walls = array_map(fn ($w) => $surface($w['start'], $w['end'], 2.7, 0), $plan['walls']);
        $opening = function (array $o, array $wall) use ($surface) {
            $dx = $wall['end'][0] - $wall['start'][0];
            $dz = $wall['end'][1] - $wall['start'][1];
            $len = hypot($dx, $dz);
            $h = $o['width'] / 2;
            $s = [$o['center'][0] - $dx / $len * $h, $o['center'][1] - $dz / $len * $h];
            $e = [$o['center'][0] + $dx / $len * $h, $o['center'][1] + $dz / $len * $h];

            return $surface($s, $e, $o['height'], $o['bottom']);
        };
        $captured = [
            'walls' => $walls,
            'doors' => [$opening($plan['openings'][0], $plan['walls'][2])],
            'windows' => [$opening($plan['openings'][1], $plan['walls'][1])],
            'openings' => [],
            'objects' => [],
        ];
        // RoomPlan may also encode matrices as 4 columns of 4.
        $captured['walls'][0]['transform'] = array_chunk($captured['walls'][0]['transform'], 4);

        $res = $this->postJson('/api/v1/rooms/import', ['name' => 'Chambre', 'room_type' => 'bedroom', 'captured_room' => $captured])
            ->assertCreated()
            ->assertJsonPath('data.capture_source', 'roomplan');
        $this->assertRoom($res->json('data'));
    }

    public function test_rejects_incomplete_scans(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $plan = $this->plan();
        $plan['walls'] = array_slice($plan['walls'], 0, 2);

        $this->postJson('/api/v1/rooms/import', ['name' => 'X', 'room_type' => 'bedroom', 'floor_plan' => $plan])
            ->assertUnprocessable();
    }

    public function test_l_shaped_room_is_flagged(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $w = fn ($a, $b) => ['start' => $a, 'end' => $b, 'height' => 2.6];
        $plan = ['walls' => [
            $w([0, 0], [5, 0]), $w([5, 0], [5, 2]), $w([5, 2], [3, 2]), $w([3, 2], [3, 4]), $w([3, 4], [0, 4]), $w([0, 4], [0, 0]),
        ]];

        $this->postJson('/api/v1/rooms/import', ['name' => 'L', 'room_type' => 'living-room', 'floor_plan' => $plan])
            ->assertCreated()
            ->assertJsonPath('warnings.0.code', 'not_rectangular');
    }

    public function test_colors_from_photos_are_stored_and_photos_deleted(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $room = $user->rooms()->create(['name' => 'R', 'room_type' => 'bedroom', 'length' => 400, 'width' => 350, 'height' => 270]);
        $seen = [];
        $this->app->instance(ScanPipeline::class, new class($seen) extends ScanPipeline
        {
            public function __construct(public array &$seen) {}

            public function colors(array $photos, array $walls = []): array
            {
                $this->seen = [$photos, $walls];

                return ['ok' => true, 'wall_color' => '#d8e4c9', 'floor_color' => '#b98a5a', 'wall_colors' => ['north' => '#ffffff']];
            }
        });

        $this->postJson("/api/v1/rooms/{$room->id}/photos", [
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
            'walls' => ['north', null],
        ])->assertOk()
            ->assertJsonPath('data.appearance.wall_color', '#d8e4c9')
            ->assertJsonPath('data.appearance.floor_color', '#b98a5a')
            ->assertJsonPath('data.appearance.wall_colors.north', '#ffffff')
            ->assertJsonPath('data.appearance.from_photos', true);

        [$photos, $walls] = $seen;
        $this->assertCount(2, $photos);
        $this->assertSame(['north', null], $walls);
        foreach ($photos as $p) {
            $this->assertFileDoesNotExist($p);
        }

        // The customer can correct a color by hand.
        $this->putJson("/api/v1/rooms/{$room->id}", ['wall_colors' => ['east' => '#123456']])
            ->assertOk()->assertJsonPath('data.appearance.wall_colors.east', '#123456');
    }
}
