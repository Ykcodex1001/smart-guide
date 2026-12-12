<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DesignResource;
use App\Models\Design;
use App\Models\DesignProduct;
use App\Models\Product;
use App\Services\DesignEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Editing a design: add, move/rotate, replace and remove products.
 * Every change is checked against the room (walls, doors, windows, other
 * furniture) and the total price is recalculated immediately.
 * Undo/redo lives in the app; it replays these calls.
 */
class DesignItemController extends Controller
{
    public function __construct(private DesignEngine $engine) {}

    public function store(Request $request, Design $design): JsonResponse
    {
        $this->authorizeOwner($request, $design);
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            ...$this->placementRules(true),
        ]);
        [$product, $variant] = $this->resolveProduct($data);

        $this->applyAndCheck($design, function () use ($design, $data, $product, $variant) {
            $design->stores()->syncWithoutDetaching([$product->store_id]);

            return $design->items()->create([
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                ...$this->placement($data),
                'quantity' => 1,
                'unit_price_snapshot' => $product->priceWith($variant),
            ]);
        });

        return $this->respond($design, 201);
    }

    /** Move and/or rotate a placed product. */
    public function move(Request $request, Design $design, DesignProduct $item): JsonResponse
    {
        $this->authorizeItem($request, $design, $item);
        $data = $request->validate($this->placementRules(false));

        $this->applyAndCheck($design, function () use ($item, $data) {
            $item->update($this->placement($data, $item));

            return $item;
        });

        return $this->respond($design);
    }

    /** Swap a placed product for another product or variant at the same spot. */
    public function replace(Request $request, Design $design, DesignProduct $item): JsonResponse
    {
        $this->authorizeItem($request, $design, $item);
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
        ]);
        [$product, $variant] = $this->resolveProduct($data);

        $this->applyAndCheck($design, function () use ($design, $item, $product, $variant) {
            $design->stores()->syncWithoutDetaching([$product->store_id]);
            $item->update([
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
                'unit_price_snapshot' => $product->priceWith($variant),
            ]);

            return $item;
        });

        return $this->respond($design);
    }

    public function destroy(Request $request, Design $design, DesignProduct $item): JsonResponse
    {
        $this->authorizeItem($request, $design, $item);
        $item->delete();
        $design->recalculateTotal();

        return $this->respond($design);
    }

    /**
     * Budget check. When over budget, suggests cheaper products of the same
     * category that fit in the same footprint.
     */
    public function validateBudget(Request $request, Design $design): JsonResponse
    {
        $this->authorizeOwner($request, $design);
        $design->load(Design::RELATIONS);
        $over = round((float) $design->total_price - (float) $design->budget, 2);

        $suggestions = [];
        if ($over > 0) {
            foreach ($design->items->sortByDesc('unit_price_snapshot') as $item) {
                $p = $item->product;
                $cheaper = Product::available()
                    ->where('category_id', $p->category_id)
                    ->where('price', '<', $item->unit_price_snapshot)
                    ->where('height', '<=', $p->height)
                    ->where(fn ($q) => $q
                        ->where(fn ($q) => $q->where('length', '<=', $p->length)->where('width', '<=', $p->width))
                        ->orWhere(fn ($q) => $q->where('length', '<=', $p->width)->where('width', '<=', $p->length)))
                    ->with('store')
                    ->orderBy('price')
                    ->limit(3)
                    ->get();

                foreach ($cheaper as $alt) {
                    $suggestions[] = [
                        'design_item_id' => $item->id,
                        'replace' => ['product_id' => $p->id, 'name' => $p->name, 'price' => (float) $item->unit_price_snapshot],
                        'with' => ['product_id' => $alt->id, 'name' => $alt->name, 'price' => (float) $alt->price, 'store_name' => $alt->store->store_name],
                        'saving' => round($item->unit_price_snapshot - $alt->price, 2),
                    ];
                }
            }
            usort($suggestions, fn ($a, $b) => $b['saving'] <=> $a['saving']);
        }

        return response()->json([
            'budget' => (float) $design->budget,
            'total_price' => (float) $design->total_price,
            'remaining_budget' => round(-$over, 2),
            'over_budget' => $over > 0,
            'message' => $over > 0 ? __('api.over_budget', ['amount' => number_format($over, 0, '.', ' ')]) : null,
            'suggestions' => array_slice($suggestions, 0, 10),
        ]);
    }

    /**
     * Refresh price snapshots with current catalog prices. Products that are
     * no longer available are reported, not removed.
     */
    public function recalculate(Request $request, Design $design): JsonResponse
    {
        $this->authorizeOwner($request, $design);
        $changes = [];
        $unavailable = [];

        foreach ($design->items()->with(['product.store', 'variant'])->get() as $item) {
            $p = $item->product;
            if (! $p->is_published || ! $p->store->is_active) {
                $unavailable[] = ['design_item_id' => $item->id, 'product_id' => $p->id, 'name' => $p->name];

                continue;
            }
            $current = $p->priceWith($item->variant);
            if ($current !== (float) $item->unit_price_snapshot) {
                $changes[] = ['design_item_id' => $item->id, 'product_id' => $p->id, 'old_price' => (float) $item->unit_price_snapshot, 'new_price' => $current];
                $item->update(['unit_price_snapshot' => $current]);
            }
        }
        $design->recalculateTotal();

        return $this->respond($design, 200, ['price_changes' => $changes, 'unavailable' => $unavailable]);
    }

    // --- helpers ---------------------------------------------------------------

    private function placementRules(bool $required): array
    {
        $r = $required ? 'required' : 'sometimes';

        return [
            'position' => [$r, 'array'],
            'position.x' => [$r, 'numeric', 'between:0,100'],
            'position.z' => [$r, 'numeric', 'between:0,100'],
            // Furniture snaps to quarter turns, matching the 3D editor.
            'rotation_y' => [$required ? 'nullable' : 'sometimes', 'integer', 'in:0,90,180,270'],
        ];
    }

    private function placement(array $data, ?DesignProduct $current = null): array
    {
        return [
            'position_x' => $data['position']['x'] ?? $current?->position_x ?? 0,
            'position_y' => 0,
            'position_z' => $data['position']['z'] ?? $current?->position_z ?? 0,
            'rotation_y' => $data['rotation_y'] ?? $current?->rotation_y ?? 0,
        ];
    }

    /** @return array{0: Product, 1: \App\Models\ProductVariant|null} */
    private function resolveProduct(array $data): array
    {
        $product = Product::available()->find($data['product_id'])
            ?? throw ValidationException::withMessages(['product_id' => __('api.product_unavailable')]);

        $variant = null;
        if (! empty($data['variant_id'])) {
            $variant = $product->variants()->find($data['variant_id'])
                ?? throw ValidationException::withMessages(['variant_id' => __('validation.exists', ['attribute' => 'variant'])]);
        }

        return [$product, $variant];
    }

    /**
     * Apply a change, then validate the layout. If the changed product
     * collides with a wall, door, window or other furniture, the change is
     * rolled back and the problems are returned.
     */
    private function applyAndCheck(Design $design, callable $change): void
    {
        try {
            DB::transaction(function () use ($design, $change) {
                $changed = $change();
                $issues = $this->issuesFor($design, $changed->id);
                if ($issues !== []) {
                    // Leaving by exception rolls the change back.
                    throw new PlacementRejected($issues);
                }
                $design->recalculateTotal();
            });
        } catch (PlacementRejected $e) {
            abort(response()->json(['message' => __('api.placement_invalid'), 'issues' => $e->issues], 422));
        }
    }

    private function issuesFor(Design $design, int $itemId): array
    {
        $room = $design->room()->with('openings')->first();
        $items = $design->items()->with('product')->get()->map(fn (DesignProduct $i) => [
            'key' => $i->id,
            'length' => (float) $i->product->length,
            'width' => (float) $i->product->width,
            'height' => (float) $i->product->height,
            'position' => ['x' => (float) $i->position_x, 'z' => (float) $i->position_z],
            'rotation_y' => (float) $i->rotation_y,
        ])->all();

        $result = $this->engine->validate($room, $items);

        return array_values(array_filter(
            $result['issues'] ?? [],
            fn ($issue) => $issue['key'] === $itemId || ($issue['with'] ?? null) === $itemId
        ));
    }

    private function respond(Design $design, int $status = 200, array $extra = []): JsonResponse
    {
        return (new DesignResource($design->fresh(Design::RELATIONS)))
            ->additional($extra)
            ->response()
            ->setStatusCode($status);
    }

    private function authorizeOwner(Request $request, Design $design): void
    {
        abort_unless($design->user_id === $request->user()->id, 404);
    }

    private function authorizeItem(Request $request, Design $design, DesignProduct $item): void
    {
        $this->authorizeOwner($request, $design);
        abort_unless($item->design_id === $design->id, 404);
    }
}

/** A change that would put furniture through a wall, door, window or other furniture. */
final class PlacementRejected extends RuntimeException
{
    public function __construct(public readonly array $issues)
    {
        parent::__construct('Placement rejected');
    }
}
