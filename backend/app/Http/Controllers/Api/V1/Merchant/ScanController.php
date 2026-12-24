<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Api\V1\Merchant\Concerns\OwnsProducts;
use App\Http\Controllers\Controller;
use App\Http\Resources\MerchantProductResource;
use App\Http\Resources\ScanJobResource;
use App\Jobs\BuildScanModel;
use App\Jobs\FinishScan;
use App\Jobs\ProcessScan;
use App\Models\ScanJob;
use App\Services\KiriEngine;
use App\Support\FurnitureSpec;
use App\Support\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Product digitization: the merchant films or photographs the product, the
 * platform reconstructs a 3D model, calibrates it to the product's real
 * dimensions, and the merchant approves it.
 */
class ScanController extends Controller
{
    use OwnsProducts;

    public const CORRECTIONS = ['flip', 'turn', 'tip_forward', 'tip_side', 'front_back'];

    public function store(Request $request, int $product, KiriEngine $kiri): JsonResponse
    {
        $product = $this->ownProduct($request, $product);
        if ($request->input('method') === 'form') {
            return $this->fromQuestionnaire($request, $product);
        }
        $data = $request->validate([
            'method' => ['required', Rule::in(['photos', 'video'])],
            // kiri: photogrammetry, an exact copy (20-300 photos); claude: photo -> 3D from a few photos.
            'engine' => ['nullable', Rule::in(['kiri', 'claude'])],
            'photos' => ['required_if:method,photos', 'array', 'min:'.($request->input('engine') === 'claude' ? config('services.claude.min_photos') : KiriEngine::MIN_IMAGES), 'max:'.KiriEngine::MAX_IMAGES],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
            'video' => ['required_if:method,video', 'file', 'mimetypes:video/mp4,video/quicktime,video/x-m4v,video/webm', 'max:512000'],
            // How many photos the app sent: PHP silently drops files above its
            // max_file_uploads limit (20 by default), so check none were lost.
            'photos_count' => ['nullable', 'integer', 'min:1', 'max:'.KiriEngine::MAX_IMAGES],
        ]);
        if ($data['method'] === 'photos' && isset($data['photos_count']) && count($request->file('photos', [])) < $data['photos_count']) {
            throw ValidationException::withMessages(['photos' => __('api.scan.upload_truncated', [
                'received' => count($request->file('photos', [])), 'sent' => $data['photos_count'],
            ])]);
        }

        abort_if($product->scanJobs()->whereIn('status', ScanJob::ACTIVE)->exists(), 409, __('api.scan.already_running'));

        if (($data['engine'] ?? null) === 'claude') {
            abort_if($data['method'] !== 'photos', 422, __('api.scan.claude_photos_only'));
            abort_unless(config('services.claude.key'), 422, __('api.scan.failure.claude_not_configured'));
            abort_unless(FurnitureSpec::typeFor($product->category?->slug), 422, __('api.scan.failure.unsupported_category'));
            $provider = 'claude';
        } else {
            $provider = config('services.scan.provider');
            if ($provider === 'kiri' && ! $kiri->configured()) {
                $provider = 'local';
            }
        }

        $scan = $product->scanJobs()->create([
            'method' => $data['method'],
            'provider' => $provider,
            'work_dir' => "scans/{$product->id}/".Str::uuid(),
        ]);

        $files = $data['method'] === 'video' ? [$request->file('video')] : $request->file('photos');
        foreach (array_values($files) as $i => $file) {
            $file->storeAs($scan->work_dir.'/uploads', sprintf('%04d.%s', $i, $file->extension()), 'local');
        }

        $product->syncScanStatus();
        ProcessScan::dispatch($scan);

        return (new ScanJobResource($scan->fresh()))->response()->setStatusCode(202);
    }

    public function index(Request $request, int $product): AnonymousResourceCollection
    {
        return ScanJobResource::collection($this->ownProduct($request, $product)->scanJobs()->latest('id')->get());
    }

    /** GET /merchant/scans/{id}/status */
    public function show(Request $request, int $scan): ScanJobResource
    {
        return new ScanJobResource($this->ownScan($request, $scan));
    }

    /** Re-orient the preview (e.g. upside down, front facing backwards). */
    /**
     * The merchant's questionnaire, without photos: shape, counts, materials,
     * colors, legs and handles. The model is built from the answers.
     */
    private function fromQuestionnaire(Request $request, $product): JsonResponse
    {
        $type = FurnitureSpec::typeFor($product->category?->slug);
        abort_unless($type, 422, __('api.scan.failure.unsupported_category'));
        $data = $request->validate(FurnitureSpec::rules('spec.'));
        abort_if($product->scanJobs()->whereIn('status', ScanJob::ACTIVE)->exists(), 409, __('api.scan.already_running'));

        $scan = $product->scanJobs()->create([
            'method' => 'form',
            'provider' => 'form',
            'work_dir' => "scans/{$product->id}/".Str::uuid(),
            'ai_spec' => FurnitureSpec::fromAnswers($data['spec'], $type),
            'submitted_at' => now(),
        ]);
        $product->syncScanStatus();
        BuildScanModel::dispatch($scan);

        return (new ScanJobResource($scan->fresh()))->response()->setStatusCode(202);
    }

    /**
     * Correct the description (Claude's reading or earlier answers) in the
     * questionnaire and rebuild the model from it.
     */
    public function describe(Request $request, int $scan): JsonResponse
    {
        $scan = $this->ownScan($request, $scan);
        abort_unless(in_array($scan->provider, ['claude', 'form'], true), 409, __('api.scan.not_editable'));
        abort_if(in_array($scan->status, ScanJob::ACTIVE, true) || $scan->status === 'approved', 409, __('api.scan.not_editable'));
        $type = FurnitureSpec::typeFor($scan->product->category?->slug);
        abort_unless($type, 422, __('api.scan.failure.unsupported_category'));
        $data = $request->validate(FurnitureSpec::rules('spec.'));

        $scan->update([
            'ai_spec' => FurnitureSpec::fromAnswers($data['spec'], $type, $scan->ai_spec),
            'failure_reason' => null,
            'completed_at' => null,
        ]);
        BuildScanModel::dispatch($scan);

        return (new ScanJobResource($scan->fresh()))->response()->setStatusCode(202);
    }

    public function adjust(Request $request, int $scan): JsonResponse
    {
        $scan = $this->ownScan($request, $scan);
        abort_unless($scan->status === 'review', 409, __('api.scan.not_in_review'));
        $data = $request->validate([
            'corrections' => ['present', 'array', 'max:6'],
            'corrections.*' => [Rule::in(self::CORRECTIONS)],
        ]);

        $scan->update(['corrections' => $data['corrections'], 'status' => 'finishing']);
        FinishScan::dispatch($scan);

        return (new ScanJobResource($scan->fresh()))->response()->setStatusCode(202);
    }

    /** Use the scanned model as the product's 3D model. */
    public function approve(Request $request, int $scan): MerchantProductResource
    {
        $scan = $this->ownScan($request, $scan);
        abort_unless($scan->status === 'review', 409, __('api.scan.not_in_review'));
        $calibration = $scan->result_report['calibration'] ?? [];
        if (! ($calibration['within_tolerance'] ?? false)) {
            abort(response()->json([
                'message' => __('api.scan.wrong_size'),
                'calibration' => $calibration,
            ], 422));
        }

        $product = $scan->product;
        $model = "products/{$product->id}/models/scan-{$scan->id}.glb";
        Storage::disk(Media::DISK)->copy($scan->preview_model_path, $model);
        $old = $product->model_3d_url;

        $scan->update(['status' => 'approved']);
        $product->update(['model_3d_url' => $model, 'scan_status' => 'approved']);
        if ($old !== $model) {
            Media::delete($old);
        }
        Media::delete($scan->preview_model_path);
        $scan->update(['preview_model_path' => null]);
        File::deleteDirectory($scan->path()); // raw photos are no longer needed

        return new MerchantProductResource($product->fresh(['category', 'store', 'images', 'variants']));
    }

    public function reject(Request $request, int $scan): ScanJobResource
    {
        $scan = $this->ownScan($request, $scan);
        abort_unless($scan->status === 'review', 409, __('api.scan.not_in_review'));

        Media::delete($scan->preview_model_path);
        File::deleteDirectory($scan->path());
        $scan->update(['status' => 'rejected', 'preview_model_path' => null]);
        $scan->product->syncScanStatus();

        return new ScanJobResource($scan);
    }

    private function ownScan(Request $request, int $id): ScanJob
    {
        return ScanJob::whereKey($id)
            ->whereHas('product', fn ($q) => $q->where('store_id', $this->ownStore($request)->id))
            ->firstOrFail();
    }
}
