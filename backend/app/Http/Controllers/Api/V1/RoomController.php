<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\Room;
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
