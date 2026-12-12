<?php

namespace App\Jobs;

use App\Models\ScanJob;
use App\Services\ScanPipeline;
use App\Support\Media;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Step 3: orient + calibrate the raw model to the product's dimensions and
 * publish a preview for the merchant. Re-run when the merchant applies
 * orientation corrections.
 */
class FinishScan implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public ScanJob $scan) {}

    public function handle(ScanPipeline $pipeline): void
    {
        $scan = $this->scan->fresh();
        $product = $scan->product;
        $scan->update(['status' => 'finishing']);

        $tmp = $scan->path('preview.glb');
        $report = $pipeline->finish(
            $scan->path('raw.glb'),
            $tmp,
            [(float) $product->length, (float) $product->width, (float) $product->height],
            $scan->corrections ?? []
        );
        if (! ($report['ok'] ?? false) || ! is_file($tmp)) {
            $scan->fail($report['error'] ?? 'finishing_failed');

            return;
        }

        // Preview lives on the public disk so the app's 3D viewer can load it.
        Media::delete($scan->preview_model_path);
        $preview = "products/{$product->id}/scans/{$scan->id}-".substr(md5((string) microtime(true)), 0, 8).'.glb';
        Storage::disk(Media::DISK)->put($preview, file_get_contents($tmp));
        @unlink($tmp);

        $scan->update([
            'status' => 'review',
            'preview_model_path' => $preview,
            'result_report' => collect($report)->except(['glb'])->all(),
            'completed_at' => now(),
        ]);
        $product->syncScanStatus();
    }

    public function failed(Throwable $e): void
    {
        $this->scan->fail(str($e->getMessage())->limit(250)->toString());
    }
}
