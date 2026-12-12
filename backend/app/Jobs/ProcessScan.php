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
        $report = $pipeline->prepare($inputs, $scan->path());
        $scan->update(['quality_report' => collect($report)->except(['images', 'rejected_images'])->all()]);

        if (! ($report['ok'] ?? false)) {
            $scan->update(['status' => 'capture_rejected', 'failure_reason' => $report['error'] ?? 'capture_insufficient', 'completed_at' => now()]);
            $scan->product->syncScanStatus();

            return;
        }

        $images = glob($scan->path('images/*')) ?: [];
        sort($images);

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
