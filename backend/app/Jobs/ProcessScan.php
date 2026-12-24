<?php

namespace App\Jobs;

use App\Models\ScanJob;
use App\Services\KiriEngine;
use App\Services\ScanPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Step 1: validate the capture, then start the reconstruction.
 * Bad captures are stopped here, before any cloud credit is spent.
 */
class ProcessScan implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(public ScanJob $scan) {}

    public function handle(ScanPipeline $pipeline, KiriEngine $kiri): void
    {
        $scan = $this->scan;
        $scan->update(['status' => 'validating']);
        $scan->product->syncScanStatus();

        $inputs = glob($scan->path('uploads/*')) ?: [];
        $ai = $scan->provider === 'claude';
        $report = $pipeline->prepare($inputs, $scan->path(), $ai ? config('services.claude.min_photos') : null);
        $scan->update(['quality_report' => collect($report)->except(['images', 'rejected_images'])->all()]);

        if (! ($report['ok'] ?? false)) {
            $scan->update(['status' => 'capture_rejected', 'failure_reason' => $report['error'] ?? 'capture_insufficient', 'completed_at' => now()]);
            $scan->product->syncScanStatus();

            return;
        }

        $images = glob($scan->path('images/*')) ?: [];
        sort($images);

        if ($ai) {
            $this->fromPhotos($scan, $images, $pipeline);

            return;
        }

        if ($scan->provider === 'kiri') {
            $images = $this->spread($images, KiriEngine::MAX_IMAGES);
            $serialize = $kiri->submitImages($images);
            $scan->update(['status' => 'reconstructing', 'provider_task_id' => $serialize, 'submitted_at' => now()]);
            $scan->product->syncScanStatus();
            PollScan::dispatch($scan)->delay(now()->addSeconds(config('services.scan.poll_seconds')));

            return;
        }

        // Local experimental pipeline (runs in this job).
        $scan->update(['status' => 'reconstructing', 'submitted_at' => now()]);
        $p = $scan->product;
        $result = $pipeline->local($scan->path(), [(float) $p->length, (float) $p->width, (float) $p->height]);
        if (! is_file($scan->path('product.glb'))) {
            $scan->fail($result['error'] ?? 'reconstruction_failed');

            return;
        }
        rename($scan->path('product.glb'), $scan->path('raw.glb'));
        $scan->update(['raw_model_path' => $scan->work_dir.'/raw.glb']);
        FinishScan::dispatchSync($scan);
    }

    /**
     * Photo -> 3D: Claude describes the piece from a few photos, the builder
     * makes it at the product's real dimensions, then the usual finishing and
     * merchant review run on it.
     */
    private function fromPhotos(ScanJob $scan, array $images, ScanPipeline $pipeline): void
    {
        $p = $scan->product()->with('category')->first();
        $dims = [(float) $p->length, (float) $p->width, (float) $p->height];
        $scan->update(['status' => 'reconstructing', 'submitted_at' => now()]);
        $scan->product->syncScanStatus();

        $described = $pipeline->describe($images, (string) $p->category?->slug, (string) $p->name, $dims, $scan->path('spec.json'));
        if (! ($described['ok'] ?? false)) {
            $scan->update(['ai_spec' => $described['spec'] ?? null]);
            $scan->fail($described['error'] ?? 'claude_error');

            return;
        }
        $scan->update(['ai_spec' => $described['spec'] + ['model' => $described['model'] ?? null, 'usage' => $described['usage'] ?? null]]);

        $built = $pipeline->build($scan->path('spec.json'), $dims, $scan->path('raw.glb'));
        if (! ($built['ok'] ?? false) || ! is_file($scan->path('raw.glb'))) {
            $scan->fail($built['error'] ?? 'build_failed');

            return;
        }
        $scan->update(['raw_model_path' => $scan->work_dir.'/raw.glb']);
        FinishScan::dispatchSync($scan);
    }

    /** Keep at most $max images, evenly spread over the capture. */
    private function spread(array $images, int $max): array
    {
        if (count($images) <= $max) {
            return $images;
        }
        $step = count($images) / $max;

        return array_map(fn ($i) => $images[(int) floor($i * $step)], range(0, $max - 1));
    }

    public function failed(Throwable $e): void
    {
        $this->scan->fail(str($e->getMessage())->limit(250)->toString());
    }
}
