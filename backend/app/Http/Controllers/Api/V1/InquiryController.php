<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\InquiryResource;
use App\Models\PurchaseInquiry;
use App\Notifications\InquiryReceived;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer purchase inquiries. A design's products are grouped by merchant:
 * each store receives its own inquiry, priced at current catalog prices.
 */
class InquiryController extends Controller
{
    private const RELATIONS = ['store', 'customer', 'items.product'];

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'design_id' => ['required', 'integer'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $design = $request->user()->designs()->with(['items.product.store', 'items.variant'])->findOrFail($data['design_id']);
        $items = $design->items->filter(fn ($i) => $i->product->is_published && $i->product->store->is_active);

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['design_id' => __('api.inquiry_empty')]);
        }

        $inquiries = DB::transaction(function () use ($request, $design, $items, $data) {
            if ($design->design_status === 'suggestion') {
                $design->update(['design_status' => 'saved']);
            }

            return $items->groupBy(fn ($i) => $i->product->store_id)->map(function ($group, $storeId) use ($request, $design, $data) {
                // Same product + variant placed several times becomes one line.
                $lines = $group->groupBy(fn ($i) => $i->product_id.'-'.$i->variant_id)->map(fn ($same) => [
                    'product_id' => $same->first()->product_id,
                    'store_id' => $storeId,
                    'variant_id' => $same->first()->variant_id,
                    'quantity' => $same->sum('quantity'),
                    'price_snapshot' => $same->first()->product->priceWith($same->first()->variant),
                ])->values();

                $inquiry = PurchaseInquiry::forceCreate([
                    'customer_id' => $request->user()->id,
                    'design_id' => $design->id,
                    'store_id' => $storeId,
                    'total_price' => $lines->sum(fn ($l) => $l['price_snapshot'] * $l['quantity']),
                    'message' => $data['message'] ?? null,
                ]);
                $inquiry->items()->createMany($lines->all());

                return $inquiry->load(self::RELATIONS);
            })->values();
        });

        foreach ($inquiries as $inquiry) {
            $inquiry->store->owner->notify(new InquiryReceived($inquiry));
        }

        return InquiryResource::collection($inquiries)->response()->setStatusCode(201);
    }

    /** Customers see the inquiries they sent; merchants, those sent to their store. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', 'in:pending,contacted,confirmed,cancelled']]);

        return InquiryResource::collection(
            $this->visibleTo($request)
                ->with(self::RELATIONS)
                ->when($request->status, fn ($q, $s) => $q->where('status', $s))
                ->latest('id')
                ->paginate(20)
        );
    }

    public function show(Request $request, int $inquiry): InquiryResource
    {
        return new InquiryResource($this->visibleTo($request)->with(self::RELATIONS)->findOrFail($inquiry));
    }

    /** Merchant updates the status after contacting the customer; a customer may cancel. */
    public function update(Request $request, int $inquiry): InquiryResource
    {
        $inquiry = $this->visibleTo($request)->findOrFail($inquiry);
        $isMerchant = $inquiry->store->user_id === $request->user()->id;

        $data = $request->validate([
            'status' => ['required', $isMerchant ? 'in:pending,contacted,confirmed,cancelled' : 'in:cancelled'],
        ]);
        $inquiry->update($data);

        return new InquiryResource($inquiry->load(self::RELATIONS));
    }

    private function visibleTo(Request $request)
    {
        $user = $request->user();

        return PurchaseInquiry::query()->where(fn ($q) => $q
            ->where('customer_id', $user->id)
            ->orWhereHas('store', fn ($s) => $s->where('user_id', $user->id)));
    }
}
