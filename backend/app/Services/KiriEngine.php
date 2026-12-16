<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * KIRI Engine API client (photogrammetry in the cloud).
 * Docs: https://docs.kiriengine.app — models are kept on their servers for
 * 3 days, download links last 60 minutes.
 */
class KiriEngine
{
    public const UPLOADING = -1;
    public const PROCESSING = 0;
    public const FAILED = 1;
    public const SUCCESSFUL = 2;
    public const QUEUING = 3;
    public const EXPIRED = 4;

    public const MIN_IMAGES = 20;
    public const MAX_IMAGES = 300;

    public function configured(): bool
    {
        return (bool) config('services.kiri.key');
    }

    /**
     * Start a Photo Scan from 20-300 images. Auto object masking removes the
     * background and floor; the output is GLB.
     *
     * @param  list<string>  $paths  absolute file paths
     * @return string the task's serial number
     */
    public function submitImages(array $paths): string
    {
        $request = $this->client()->asMultipart()->timeout(600);
        foreach ($paths as $path) {
            $request = $request->attach('imagesFiles', fopen($path, 'r'), basename($path));
        }

        $response = $request->post('/v1/open/photo/image', [
            'modelQuality' => (string) config('services.kiri.model_quality'),
            'textureQuality' => (string) config('services.kiri.texture_quality'),
            'fileFormat' => 'glb',
            'isMask' => '1',
            'textureSmoothing' => '0',
        ]);

        // A credit is spent as soon as KIRI accepts the photos: keep its task
        // reference whenever it is there, even if the reply looks unusual.
        $serialize = $response->json('data.serialize');
        if ($response->successful() && is_string($serialize) && $serialize !== '') {
            return $serialize;
        }

        return $this->data($response)['serialize'] ?? throw new RuntimeException('kiri_no_serialize');
    }

    public function status(string $serialize): int
    {
        $response = $this->client()->get('/v1/open/model/getStatus', ['serialize' => $serialize]);

        return (int) ($this->data($response)['status'] ?? throw new RuntimeException('kiri_no_status'));
    }

    /** Download the finished model's zip to $destination. */
    public function downloadModel(string $serialize, string $destination): void
    {
        $url = $this->data($this->client()->get('/v1/open/model/getModelZip', ['serialize' => $serialize]))['modelUrl']
            ?? throw new RuntimeException('kiri_no_model_url');

        $response = Http::timeout(600)->sink($destination)->get($url);
        if (! $response->successful()) {
            throw new RuntimeException('kiri_download_failed: HTTP '.$response->status());
        }
    }

    private function client(): PendingRequest
    {
        if (! $this->configured()) {
            throw new RuntimeException('kiri_not_configured');
        }

        return Http::baseUrl(rtrim(config('services.kiri.base_url'), '/'))
            ->withToken(config('services.kiri.key'))
            ->acceptJson()
            ->timeout(60);
    }

    private function data($response): array
    {
        $body = $response->json() ?? [];
        // The live API answers {"code": 200, "msg": "success", "ok": true, "data": ...}
        // (the docs show code 0): accept either, and anything flagged ok.
        $ok = ($body['ok'] ?? false) === true || in_array($body['code'] ?? null, [0, 200], true);
        if (! $response->successful() || ! $ok) {
            $reason = match ($response->status()) {
                401 => 'kiri_unauthorized',
                403 => 'kiri_no_credit',
                default => 'kiri_error',
            };
            throw new RuntimeException($reason.': '.($body['msg'] ?? 'HTTP '.$response->status()));
        }

        return $body['data'] ?? [];
    }
}
