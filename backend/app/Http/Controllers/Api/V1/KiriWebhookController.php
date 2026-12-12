<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\PollScan;
use App\Models\ScanJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * KIRI Engine calls this when a model's status changes. The payload is only
 * used as a hint: PollScan asks KIRI for the real status with our API key,
 * so a forged request cannot change any data.
 */
class KiriWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $serialize = (string) $request->input('serialize', '');
        $scan = $serialize !== '' ? ScanJob::where('provider_task_id', $serialize)->where('status', 'reconstructing')->first() : null;

        if ($scan) {
            PollScan::dispatch($scan);
        }

        return response()->json(['ok' => true]);
    }
}
