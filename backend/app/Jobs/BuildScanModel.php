<?php

namespace App\Jobs;

use App\Models\ScanJob;
use App\Services\ScanPipeline;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Builds the 3D model from the scan's description (Claude's reading and/or
 * the merchant's questionnaire) at the product's real size, then the usual
 * finishing and review.
 */
class BuildScanModel implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public ScanJob $scan) {}

    public function handle(ScanPipeline $pipeline): void
    {
        $scan = $this->scan->fresh();
        $p = $scan->product;
        $dims = [(float) $p->length, (float) $p->width, (float) $p->height];
        $scan->update(['status' => 'reconstructing']);
        $p->syncScanStatus();

        @mkdir($scan->path(), 0775, true);
        file_put_contents($scan->path('spec.json'), json_encode($scan->ai_spec));
        @unlink($scan->path('raw.glb'));
        $built = $pipeline->build($scan->path('spec.json'), $dims, $scan->path('raw.glb'));
        if (! ($built['ok'] ?? false) || ! is_file($scan->path('raw.glb'))) {
            $scan->fail($built['error'] ?? 'build_failed');

            return;
        }
        $scan->update(['raw_model_path' => $scan->work_dir.'/raw.glb', 'corrections' => []]);
        FinishScan::dispatchSync($scan);
    }

    public function failed(Throwable $e): void
    {
        $this->scan->fail(str($e->getMessage())->limit(250)->toString());
    }
}
