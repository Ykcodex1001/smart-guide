<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DesignResource;
use App\Models\Design;
use App\Models\Product;
use App\Models\Room;
use App\Services\DesignEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DesignController extends Controller
{
    public const STRATEGY_NAMES = ['balanced' => 'Balanced', 'economy' => 'Economy', 'premium' => 'Premium'];

    public function __construct(private DesignEngine $engine) {}

    /**
     * Generate design suggestions for a room from real products of the
     * chosen stores (all active stores when none are chosen). Previous
     * unsaved suggestions for the room are replaced.
     */
    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'room_id' => ['required', 'integer'],
            'budget' => ['required', 'numeric', 'min:1000', 'max:100000000'],
            'store_ids' => ['nullable', 'array', 'max:50'],
            'store_ids.*' => ['integer', Rule::exists('stores', 'id')->where('is_active', true)],
            'categories' => ['nullable', 'array', 'max:10'],
            'categories.*' => ['string', 'exists:categories,slug'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        $room = $request->user()->rooms()->with('openings')->findOrFail($data['room_id']);
        $storeIds = $data['store_ids'] ?? [];

        $products = Product::available()
            ->with('category')
            ->when($storeIds, fn ($q) => $q->whereIn('store_id', $storeIds))
            ->get();

        $result = $this->engine->generate($room, (float) $data['budget'], $products, $data['categories'] ?? null);

        if (! ($result['ok'] ?? false)) {
            $error = $result['error'] ?? ['code' => 'engine_error'];

            return response()->json([
                'message' => __('api.design.'.$error['code'], [
                    'category' => $error['category'] ?? '',
                    'min_price' => number_format((float) ($error['min_price'] ?? 0), 0, '.', ' '),
                ]),
                'error' => $error,
            ], 422);
        }

        $designs = DB::transaction(function () use ($request, $room, $data, $result, $products, $storeIds) {
            $request->user()->designs()->where('room_id', $room->id)->where('design_status', 'suggestion')->delete();
            $byId = $products->keyBy('id');

            return collect($result['options'])->map(function (array $option) use ($request, $room, $data, $byId, $storeIds) {
                $design = $request->user()->designs()->create([
                    'room_id' => $room->id,
                    'name' => trim(($data['name'] ?? $room->name).' · '.self::STRATEGY_NAMES[$option['strategy']]),
                    'budget' => $data['budget'],
                    'design_status' => 'suggestion',
                ]);
                foreach ($option['items'] as $item) {
                    $design->items()->create([
                        'product_id' => $item['product_id'],
                        'position_x' => $item['position']['x'],
                        'position_y' => $item['position']['y'],
                        'position_z' => $item['position']['z'],
                        'rotation_y' => $item['rotation_y'],
                        'quantity' => 1,
                        'unit_price_snapshot' => $byId[$item['product_id']]->price,
                    ]);
                }
                $design->stores()->sync($storeIds ?: collect($option['items'])->pluck('store_id')->unique()->all());
                $design->recalculateTotal();

                return $design->load(Design::RELATIONS);
            });
        });

        // Privacy: drop the room scan once it has served its purpose, unless the customer chose to keep it.
        if ($room->scan_media_url && ! $room->retain_scan_media) {
            Storage::disk('local')->delete($room->scan_media_url);
            $room->update(['scan_media_url' => null]);
        }

        return DesignResource::collection($designs)->response()->setStatusCode(201);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:saved,suggestion,draft'], 'room_id' => ['nullable', 'integer']]);

        $designs = $request->user()->designs()
            ->with(Design::RELATIONS)
            ->when($request->status, fn ($q, $s) => $q->where('design_status', $s), fn ($q) => $q->where('design_status', '!=', 'suggestion'))
            ->when($request->room_id, fn ($q, $id) => $q->where('room_id', $id))
            ->latest('updated_at')
            ->paginate(20);

        return DesignResource::collection($designs);
    }

    public function show(Request $request, Design $design): DesignResource
    {
        $this->authorizeOwner($request, $design);

        return new DesignResource($design->load(Design::RELATIONS));
    }

    /** Rename, change the budget, or save a suggestion (design_status=saved). */
    public function update(Request $request, Design $design): DesignResource
    {
        $this->authorizeOwner($request, $design);
        $design->update($request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'budget' => ['sometimes', 'numeric', 'min:1000', 'max:100000000'],
            'design_status' => ['sometimes', 'in:saved,draft'],
        ]));

        return new DesignResource($design->load(Design::RELATIONS));
    }

    public function destroy(Request $request, Design $design): JsonResponse
    {
        $this->authorizeOwner($request, $design);
        $design->delete();

        return response()->json(null, 204);
    }

    private function authorizeOwner(Request $request, Design $design): void
    {
        abort_unless($design->user_id === $request->user()->id, 404);
    }
}
