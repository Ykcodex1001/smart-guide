<?php

namespace App\Jobs;

use App\Models\ScanJob;
use App\Services\KiriEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;
use ZipArchive;

/**
 * Step 2 (KIRI): check the cloud task; when it is done, download the model
 * and hand it to FinishScan. Re-queues itself while the task is running.
 * Also triggered early by the KIRI webhook.
 */
class PollScan implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public ScanJob $scan) {}

    public function handle(KiriEngine $kiri): void
    {
        $scan = $this->scan->fresh();
        if ($scan->status !== 'reconstructing') {
            return; // already handled (e.g. by an earlier webhook-triggered poll)
        }

        $status = $kiri->status($scan->provider_task_id);
        $scan->update(['provider_status' => $status, 'polls' => $scan->polls + 1]);

        if ($status === KiriEngine::FAILED || $status === KiriEngine::EXPIRED) {
            $scan->fail($status === KiriEngine::FAILED ? 'reconstruction_failed' : 'reconstruction_expired');

            return;
        }

        if ($status !== KiriEngine::SUCCESSFUL) {
            if ($scan->polls >= config('services.scan.max_polls')) {
                $scan->fail('reconstruction_timeout');

                return;
            }
            self::dispatch($scan)->delay(now()->addSeconds(config('services.scan.poll_seconds')));

            return;
        }

        $zip = $scan->path('model.zip');
        $kiri->downloadModel($scan->provider_task_id, $zip);
        $glb = $this->extractGlb($zip, $scan->path('raw.glb'));
        @unlink($zip);
        if ($glb === null) {
            $scan->fail('model_missing_in_download');

            return;
        }

        $scan->update(['raw_model_path' => $scan->work_dir.'/raw.glb']);
        FinishScan::dispatch($scan);
    }

    /** The zip contains the GLB (and possibly other files); keep the largest .glb. */
    private function extractGlb(string $zipPath, string $destination): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            // Some providers return the GLB directly rather than zipped.
            return str_starts_with((string) file_get_contents($zipPath, false, null, 0, 4), 'glTF') && rename($zipPath, $destination) ? $destination : null;
        }
        $best = null;
        $bestSize = -1;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (str_ends_with(strtolower($stat['name']), '.glb') && $stat['size'] > $bestSize) {
                $best = $stat['name'];
                $bestSize = $stat['size'];
            }
        }
        if ($best === null) {
            $zip->close();

            return null;
        }
        file_put_contents($destination, $zip->getFromName($best));
        $zip->close();

        return $destination;
    }

    public function failed(Throwable $e): void
    {
        $this->scan->fail(str($e->getMessage())->limit(250)->toString());
    }
}
