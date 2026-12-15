<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use App\Services\ScanPipeline;
use App\Support\RoomGeometry;
use App\Support\RoomScanImporter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Customer rooms. Scan media is private: stored on the non-public "local"
 * disk and only streamed back to the room's owner.
 */
class RoomController extends Controller
{
    private const SCAN_DISK = 'local';

    public function index(Request $request): AnonymousResourceCollection
    {
        return RoomResource::collection($request->user()->rooms()->with('openings')->latest('id')->paginate(20));
    }

    public function store(RoomRequest $request): JsonResponse
    {
        $room = DB::transaction(function () use ($request) {
            $room = $request->user()->rooms()->create($request->safe()->except('openings'));
            $room->openings()->createMany($this->openings($request));

            return $room;
        });

        return (new RoomResource($room->load('openings')))->response()->setStatusCode(201);
    }

    /**
     * Create a room from a scan: Apple RoomPlan's CapturedRoom (iOS LiDAR)
     * or a measured floor plan. Real dimensions and door/window positions
     * come from the scan; the customer can still correct them afterwards.
     */
    public function import(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'room_type' => ['required', Rule::in(RoomRequest::ROOM_TYPES)],
            'captured_room' => ['required_without:floor_plan', 'array'],
            'captured_room.walls' => ['required_with:captured_room', 'array', 'min:3', 'max:60'],
            'captured_room.doors' => ['sometimes', 'array', 'max:40'],
            'captured_room.windows' => ['sometimes', 'array', 'max:40'],
            'captured_room.openings' => ['sometimes', 'array', 'max:40'],
            'floor_plan' => ['required_without:captured_room', 'array'],
            'floor_plan.walls' => ['required_with:floor_plan', 'array', 'min:3', 'max:60'],
            'floor_plan.walls.*.start' => ['required', 'array', 'size:2'],
            'floor_plan.walls.*.end' => ['required', 'array', 'size:2'],
            'floor_plan.walls.*.height' => ['required', 'numeric', 'between:1.8,6'],
            'floor_plan.openings' => ['sometimes', 'array', 'max:40'],
            'floor_plan.openings.*.type' => ['required', Rule::in(['door', 'window', 'opening'])],
            'floor_plan.openings.*.center' => ['required', 'array', 'size:2'],
            'floor_plan.openings.*.width' => ['required', 'numeric', 'gt:0'],
            'floor_plan.openings.*.height' => ['required', 'numeric', 'gt:0'],
            'floor_plan.openings.*.bottom' => ['nullable', 'numeric', 'min:0'],
            'floor_plan.source' => ['sometimes', Rule::in(['arcore', 'drawn'])],
            // Colors measured during an AR scan (camera pixels at the aimed point).
            'wall_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'floor_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        // validate() keeps only keys that have rules: pass the full scan on.
        $scan = $request->has('captured_room') ? ['captured_room' => $request->input('captured_room')] : ['floor_plan' => $request->input('floor_plan')];
        try {
            $room = RoomScanImporter::import($scan);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['scan' => __('api.room_scan.'.$e->getMessage())]);
        }
        foreach (['length' => [100, 3000], 'width' => [100, 3000], 'height' => [180, 600]] as $k => [$min, $max]) {
            if ($room[$k] < $min || $room[$k] > $max) {
                throw ValidationException::withMessages(['scan' => __('api.room_scan.implausible_size')]);
            }
        }

        $model = DB::transaction(function () use ($request, $data, $room) {
            $model = $request->user()->rooms()->create([
                'name' => $data['name'],
                'room_type' => $data['room_type'],
                'capture_source' => isset($data['captured_room']) ? 'roomplan' : (($data['floor_plan']['source'] ?? null) === 'arcore' ? 'arcore' : 'floor_plan'),
                'wall_color' => isset($data['wall_color']) ? strtolower($data['wall_color']) : null,
                'floor_color' => isset($data['floor_color']) ? strtolower($data['floor_color']) : null,
                'length' => $room['length'],
                'width' => $room['width'],
                'height' => $room['height'],
            ]);
            $model->openings()->createMany($room['openings']);

            return $model;
        });

        return (new RoomResource($model->load('openings')))
            ->additional(['warnings' => collect($room['warnings'])->map(fn ($w) => ['code' => $w, 'message' => __('api.room_scan.'.$w)])])
            ->response()->setStatusCode(201);
    }

    /**
     * Real wall and floor colors from a few photos of the room. Photos are
     * analysed and deleted right away (they show the inside of a home).
     * walls[i] optionally names the wall photo i faces.
     */
    public function photos(Request $request, Room $room, ScanPipeline $pipeline): RoomResource
    {
        $this->authorizeOwner($request, $room);
        $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:12'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
            'walls' => ['sometimes', 'array'],
            'walls.*' => ['nullable', Rule::in(RoomGeometry::WALLS)],
        ]);

        $dir = storage_path('app/private/room-photos/'.Str::uuid());
        File::ensureDirectoryExists($dir);
        try {
            $paths = [];
            foreach (array_values($request->file('photos')) as $i => $photo) {
                $paths[] = $photo->move($dir, sprintf('%02d.%s', $i, $photo->extension()))->getPathname();
            }
            $walls = $request->input('walls', []);
            $result = $pipeline->colors($paths, $walls ? array_pad(array_slice($walls, 0, count($paths)), count($paths), null) : []);
        } finally {
            File::deleteDirectory($dir);
        }

        if (! ($result['ok'] ?? false)) {
            throw ValidationException::withMessages(['photos' => __('api.room_scan.photos_unreadable')]);
        }
        $room->update([
            'wall_color' => $result['wall_color'],
            'floor_color' => $result['floor_color'],
            'wall_colors' => array_merge($room->wall_colors ?? [], $result['wall_colors'] ?? []),
        ]);

        return new RoomResource($room->load('openings'));
    }

    public function show(Request $request, Room $room): RoomResource
    {
        $this->authorizeOwner($request, $room);

        return new RoomResource($room->load('openings'));
    }

    public function update(RoomRequest $request, Room $room): RoomResource
    {
        $this->authorizeOwner($request, $room);

        DB::transaction(function () use ($request, $room) {
            $room->update($request->safe()->except('openings'));
            if ($request->has('openings')) {
                $room->openings()->delete();
                $room->openings()->createMany($this->openings($request));
            }
        });

        if ($room->wasChanged('retain_scan_media') && ! $room->retain_scan_media) {
            $this->deleteScan($room);
        }

        return new RoomResource($room->load('openings'));
    }

    public function destroy(Request $request, Room $room): JsonResponse
    {
        $this->authorizeOwner($request, $room);
        $this->deleteScan($room);
        $room->delete();

        return response()->json(null, 204);
    }

    /** Upload the room scan video/photo (reference only, never public). */
    public function uploadScan(Request $request, Room $room): RoomResource
    {
        $this->authorizeOwner($request, $room);
        $request->validate([
            'scan' => ['required', 'file', 'max:204800', 'mimetypes:video/mp4,video/quicktime,image/jpeg,image/png,application/zip'],
        ]);

        $this->deleteScan($room);
        $room->update([
            'scan_media_url' => $request->file('scan')->store("rooms/{$room->user_id}/{$room->id}", self::SCAN_DISK),
        ]);

        return new RoomResource($room->load('openings'));
    }

    public function downloadScan(Request $request, Room $room): StreamedResponse
    {
        $this->authorizeOwner($request, $room);
        abort_unless($room->scan_media_url, 404);

        return Storage::disk(self::SCAN_DISK)->download($room->scan_media_url);
    }

    public function destroyScan(Request $request, Room $room): RoomResource
    {
        $this->authorizeOwner($request, $room);
        $this->deleteScan($room);

        return new RoomResource($room->load('openings'));
    }

    private function authorizeOwner(Request $request, Room $room): void
    {
        abort_unless($room->user_id === $request->user()->id, 404);
    }

    private function deleteScan(Room $room): void
    {
        if ($room->scan_media_url) {
            Storage::disk(self::SCAN_DISK)->delete($room->scan_media_url);
            $room->update(['scan_media_url' => null]);
        }
    }

    private function openings(RoomRequest $request): array
    {
        return collect($request->validated('openings', []))->map(fn ($o) => [
            ...$o,
            'position_y' => $o['opening_type'] === 'door' ? 0 : ($o['position_y'] ?? 0),
        ])->all();
    }
}
