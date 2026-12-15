<?php

namespace App\Jobs;

use App\Models\Design;
use App\Services\DesignRenderer;
use App\Support\Media;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Renders the photorealistic photo of a design (a few minutes on CPU). */
class RenderDesign implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public Design $design) {}

    public function handle(DesignRenderer $renderer): void
    {
        $design = $this->design->fresh();
        $design->update(['render_status' => 'rendering', 'render_error' => null]);
        try {
            $path = $renderer->render($design);
        } catch (Throwable $e) {
            report($e);
            $this->failed($e);

            return;
        }
        Media::delete($design->render_path);
        $design->update(['render_status' => 'done', 'render_path' => $path, 'rendered_at' => now()]);
    }

    public function failed(Throwable $e): void
    {
        $this->design->fresh()?->update(['render_status' => 'failed', 'render_error' => substr($e->getMessage(), 0, 250)]);
    }
}
