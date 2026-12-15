<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\RenderDesign;
use App\Models\Design;
use App\Support\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Realistic photo of a design: start a render, then poll its status. */
class DesignRenderController extends Controller
{
    public function store(Request $request, Design $design): JsonResponse
    {
        $this->authorizeOwner($request, $design);
        if (in_array($design->render_status, ['queued', 'rendering'], true)) {
            return response()->json(['data' => $this->payload($design)], 202);
        }
        abort_if($design->items()->doesntExist(), 422, __('api.render.empty'));

        $design->update(['render_status' => 'queued', 'render_error' => null]);
        RenderDesign::dispatch($design);

        return response()->json(['data' => $this->payload($design->fresh())], 202);
    }

    public function show(Request $request, Design $design): JsonResponse
    {
        $this->authorizeOwner($request, $design);

        return response()->json(['data' => $this->payload($design)]);
    }

    private function payload(Design $design): array
    {
        $lastChange = $design->items()->max('updated_at');

        return [
            'status' => $design->render_status ?? 'none',
            'url' => $design->render_status === 'done' ? Media::url($design->render_path) : null,
            'rendered_at' => $design->rendered_at,
            // The design changed after this photo was made.
            'stale' => $design->rendered_at !== null && $lastChange !== null && $design->rendered_at->lt($lastChange),
            'message' => match ($design->render_status) {
                'queued', 'rendering' => __('api.render.working'),
                'failed' => __('api.render.failed'),
                default => null,
            },
        ];
    }

    private function authorizeOwner(Request $request, Design $design): void
    {
        abort_unless($design->user_id === $request->user()->id, 404);
    }
}
