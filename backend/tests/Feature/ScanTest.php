<?php

namespace Tests\Feature;

use App\Jobs\FinishScan;
use App\Jobs\PollScan;
use App\Jobs\ProcessScan;
use App\Models\Product;
use App\Models\ScanJob;
use App\Models\Store;
use App\Services\KiriEngine;
use App\Services\ScanPipeline;
use App\Support\GlbBox;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class ScanTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['services.kiri.key' => 'test-key', 'services.scan.provider' => 'kiri']);
        $this->store = Store::factory()->create();
        $this->product = Product::factory()->for($this->store)->create(['length' => 120, 'width' => 80, 'height' => 75]);
        Sanctum::actingAs($this->store->owner);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/private/scans'));
        parent::tearDown();
    }

    /** Pipeline double: capture check passes (or not); finish writes a calibrated box. */
    private function fakePipeline(bool $captureOk = true, bool $withinTolerance = true): void
    {
        $this->app->instance(ScanPipeline::class, new class($captureOk, $withinTolerance) extends ScanPipeline
        {
            public array $finishCalls = [];

            public function __construct(private bool $captureOk, private bool $within) {}

            public array $describeCalls = [];

            public function prepare(array $inputs, string $workDir, ?int $minImages = null): array
            {
                File::ensureDirectoryExists("$workDir/images");
                foreach ($inputs as $i => $in) {
                    copy($in, sprintf('%s/images/img_%04d.jpg', $workDir, $i));
                }

                return $this->captureOk
                    ? ['ok' => true, 'kept' => count($inputs), 'rejected' => 0, 'min_required' => 20, 'advice' => []]
                    : ['ok' => false, 'kept' => 3, 'rejected' => 17, 'min_required' => 20, 'rejection_reasons' => ['blurry' => 17], 'advice' => ['move_slower_or_hold_steady']];
            }

            public function describe(array $photos, string $category, string $name, array $dimsCm, string $specPath): array
            {
                $this->describeCalls[] = compact('photos', 'category', 'name', 'dimsCm');
                $spec = ['type' => 'bed', 'shape' => 'channel', 'count' => 7, 'rows' => 1, 'main_material' => 'velvet', 'main_color' => '#cdbeaa',
                    'secondary_material' => 'velvet', 'secondary_color' => '#cdbeaa', 'legs' => 'none', 'handles' => 'none',
                    'summary' => 'Lit à tête capitonnée en velours beige.', 'confidence' => 0.86, 'matches_category' => true];
                file_put_contents($specPath, json_encode($spec));

                return ['ok' => true, 'spec' => $spec, 'model' => 'claude-opus-5-6', 'usage' => ['input_tokens' => 4200, 'output_tokens' => 380]];
            }

            public function build(string $specPath, array $dimsCm, string $out): array
            {
                file_put_contents($out, GlbBox::make($dimsCm[0] / 100, $dimsCm[1] / 100, $dimsCm[2] / 100));

                return ['ok' => true, 'out' => $out];
            }

            public function finish(string $src, string $dst, array $dimsCm, array $corrections = []): array
            {
                $this->finishCalls[] = $corrections;
                file_put_contents($dst, GlbBox::make($dimsCm[0] / 100, $dimsCm[1] / 100, $dimsCm[2] / 100));

                return ['ok' => true, 'faces' => 12, 'textured' => true, 'calibration' => [
                    'measured_cm' => ['length' => $dimsCm[0], 'width' => $dimsCm[1], 'height' => $this->within ? $dimsCm[2] : $dimsCm[2] * 0.6],
                    'deviation_pct' => ['length' => 0, 'width' => 0, 'height' => $this->within ? 0 : -40],
                    'within_tolerance' => $this->within,
                ]];
            }
        });
    }

    private function photos(int $n = 20): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->image("p$i.jpg", 1280, 960), range(1, $n));
    }

    private function zipWithGlb(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('model/table.glb', GlbBox::make(0.3, 0.2, 0.19));
        $zip->addFromString('model/readme.txt', 'x');
        $zip->close();

        return file_get_contents($path);
    }

    private function upload(): ScanJob
    {
        Queue::fake();
        $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", ['method' => 'photos', 'photos' => $this->photos()])
            ->assertStatus(202)->assertJsonPath('data.status', 'uploaded')->assertJsonPath('data.provider', 'kiri');
        Queue::assertPushed(ProcessScan::class);

        return ScanJob::firstOrFail();
    }

    public function test_full_scan_flow_with_kiri(): void
    {
        $this->fakePipeline();
        $scan = $this->upload();
        $this->assertCount(20, glob($scan->path('uploads/*')));

        Http::fake([
            'api.kiriengine.app/api/v1/open/photo/image' => Http::response(['code' => 200, 'msg' => 'success', 'data' => ['serialize' => 'abc123', 'calculateType' => 1], 'ok' => true]),
            'api.kiriengine.app/api/v1/open/model/getStatus*' => Http::sequence()
                ->push(['code' => 200, 'data' => ['serialize' => 'abc123', 'status' => 0], 'ok' => true])
                ->push(['code' => 200, 'data' => ['serialize' => 'abc123', 'status' => 2], 'ok' => true]),
            'api.kiriengine.app/api/v1/open/model/getModelZip*' => Http::response(['code' => 200, 'data' => ['modelUrl' => 'https://cdn.kiri.test/m.zip', 'serialize' => 'abc123'], 'ok' => true]),
            'cdn.kiri.test/*' => Http::response($this->zipWithGlb()),
        ]);

        (new ProcessScan($scan))->handle(app(ScanPipeline::class), app(KiriEngine::class));
        $scan->refresh();
        $this->assertSame('reconstructing', $scan->status);
        $this->assertSame('abc123', $scan->provider_task_id);
        $this->assertSame('processing', $this->product->fresh()->scan_status);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'photo/image') && $r->hasHeader('Authorization', 'Bearer test-key'));

        // Still processing: polls again later.
        (new PollScan($scan))->handle(app(KiriEngine::class));
        Queue::assertPushed(PollScan::class);
        $this->assertSame('reconstructing', $scan->fresh()->status);

        // Done: download, extract the GLB, finish.
        (new PollScan($scan))->handle(app(KiriEngine::class));
        Queue::assertPushed(FinishScan::class);
        $this->assertFileExists($scan->path('raw.glb'));
        $this->assertSame('glTF', substr(file_get_contents($scan->path('raw.glb')), 0, 4));

        (new FinishScan($scan))->handle(app(ScanPipeline::class));
        $this->getJson("/api/v1/merchant/scans/{$scan->id}/status")
            ->assertOk()
            ->assertJsonPath('data.status', 'review')
            ->assertJsonPath('data.can_approve', true)
            ->assertJsonPath('data.calibration.within_tolerance', true);
        $this->assertSame('review', $this->product->fresh()->scan_status);

        // Approve: becomes the product's 3D model.
        $this->postJson("/api/v1/merchant/scans/{$scan->id}/approve")
            ->assertOk()->assertJsonPath('data.scan_status', 'approved');
        $product = $this->product->fresh();
        Storage::disk(Media::DISK)->assertExists($product->model_3d_url);
        $this->assertSame('approved', $scan->fresh()->status);
        $this->assertDirectoryDoesNotExist($scan->path());
    }

    public function test_photo_to_3d_with_claude_needs_only_a_few_photos(): void
    {
        $this->fakePipeline();
        config(['services.claude.key' => 'sk-test']);
        $this->product->update(['category_id' => \App\Models\Category::firstOrCreate(['slug' => 'beds'], ['name' => 'beds', 'name_translations' => ['en' => 'beds', 'fr' => 'beds', 'ar' => 'beds']])->id, 'length' => 180, 'width' => 218, 'height' => 130]);
        Http::fake(); // must not call KIRI

        $res = $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", [
            'method' => 'photos', 'engine' => 'claude', 'photos_count' => 4, 'photos' => $this->photos(4),
        ])->assertAccepted()->assertJsonPath('data.provider', 'claude');

        // Queue is synchronous in tests: describe -> build -> finish already ran.
        $scan = ScanJob::findOrFail($res->json('data.id'));
        $this->getJson("/api/v1/merchant/scans/{$scan->id}/status")
            ->assertJsonPath('data.status', 'review')
            ->assertJsonPath('data.can_approve', true)
            ->assertJsonPath('data.ai.spec.shape', 'channel')
            ->assertJsonPath('data.ai.summary', 'Lit à tête capitonnée en velours beige.');
        $calls = app(ScanPipeline::class)->describeCalls;
        $this->assertCount(1, $calls);
        $this->assertSame(['beds', [180.0, 218.0, 130.0]], [$calls[0]['category'], $calls[0]['dimsCm']]);
        Http::assertNothingSent();

        $this->postJson("/api/v1/merchant/scans/{$scan->id}/approve")->assertOk();
        $this->assertNotNull($this->product->fresh()->model_3d_url);
    }

    private function answers(array $override = []): array
    {
        return ['spec' => array_merge([
            'shape' => 'channel', 'count' => 9, 'rows' => 1, 'main_material' => 'velvet', 'main_color' => '#1E5C58',
            'secondary_material' => 'velvet', 'secondary_color' => '#1e5c58', 'legs' => 'none', 'handles' => 'none',
        ], $override)];
    }

    public function test_questionnaire_builds_a_model_without_photos(): void
    {
        $this->fakePipeline();
        $beds = \App\Models\Category::firstOrCreate(['slug' => 'beds'], ['name' => 'beds', 'name_translations' => ['en' => 'beds', 'fr' => 'beds', 'ar' => 'beds']]);
        $this->product->update(['category_id' => $beds->id, 'length' => 180, 'width' => 218, 'height' => 120]);
        config(['services.claude.key' => null]); // works without Claude

        $res = $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", ['method' => 'form', ...$this->answers()])
            ->assertAccepted()->assertJsonPath('data.provider', 'form');
        $this->getJson('/api/v1/merchant/scans/'.$res->json('data.id').'/status')
            ->assertJsonPath('data.status', 'review')
            ->assertJsonPath('data.ai.spec.type', 'bed')
            ->assertJsonPath('data.ai.spec.count', 9)
            ->assertJsonPath('data.ai.spec.main_color', '#1e5c58')
            ->assertJsonPath('data.ai.edited_by_merchant', true);

        // Wrong answers are refused.
        $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", ['method' => 'form', ...$this->answers(['legs' => 'chrome', 'count' => 40])])
            ->assertUnprocessable()->assertJsonValidationErrors(['spec.legs', 'spec.count']);
    }

    public function test_merchant_corrects_claudes_reading_and_the_model_is_rebuilt(): void
    {
        $this->fakePipeline();
        config(['services.claude.key' => 'sk-test']);
        $beds = \App\Models\Category::firstOrCreate(['slug' => 'beds'], ['name' => 'beds', 'name_translations' => ['en' => 'beds', 'fr' => 'beds', 'ar' => 'beds']]);
        $this->product->update(['category_id' => $beds->id, 'length' => 180, 'width' => 218, 'height' => 130]);
        $id = $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", ['method' => 'photos', 'engine' => 'claude', 'photos' => $this->photos(3)])->json('data.id');

        // Claude read 7 channels in beige; the merchant says 9, in emerald.
        $this->postJson("/api/v1/merchant/scans/$id/spec", $this->answers())->assertAccepted();
        $this->getJson("/api/v1/merchant/scans/$id/status")
            ->assertJsonPath('data.status', 'review')
            ->assertJsonPath('data.ai.spec.count', 9)
            ->assertJsonPath('data.ai.spec.main_color', '#1e5c58')
            ->assertJsonPath('data.ai.summary', 'Lit à tête capitonnée en velours beige.') // Claude's text kept
            ->assertJsonPath('data.ai.edited_by_merchant', true);

        // A KIRI scan has no questionnaire.
        $kiri = $this->product->scanJobs()->create(['method' => 'photos', 'provider' => 'kiri', 'status' => 'review', 'work_dir' => 'scans/x']);
        $this->postJson("/api/v1/merchant/scans/{$kiri->id}/spec", $this->answers())->assertConflict();
    }

    public function test_photo_to_3d_rules(): void
    {
        $this->fakePipeline();
        $beds = \App\Models\Category::firstOrCreate(['slug' => 'beds'], ['name' => 'beds', 'name_translations' => ['en' => 'beds', 'fr' => 'beds', 'ar' => 'beds']]);
        $this->product->update(['category_id' => $beds->id]);
        // No Claude key: clear message, nothing queued.
        config(['services.claude.key' => null]);
        $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", ['method' => 'photos', 'engine' => 'claude', 'photos' => $this->photos(3)], ['Accept-Language' => 'ar'])
            ->assertUnprocessable()->assertJsonPath('message', 'خدمة الذكاء الاصطناعي غير مهيأة (مفتاح Claude).');
        config(['services.claude.key' => 'sk-test']);
        // One photo is not enough, even for the AI.
        $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", ['method' => 'photos', 'engine' => 'claude', 'photos' => $this->photos(1)])->assertUnprocessable();
        // A category the builder does not make.
        $this->product->update(['category_id' => \App\Models\Category::firstOrCreate(['slug' => 'kitchen'], ['name' => 'kitchen', 'name_translations' => ['en' => 'kitchen', 'fr' => 'kitchen', 'ar' => 'kitchen']])->id]);
        $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", ['method' => 'photos', 'engine' => 'claude', 'photos' => $this->photos(3)])->assertUnprocessable();
        $this->assertSame(0, ScanJob::count());
    }

    public function test_bad_capture_is_stopped_before_using_cloud_credit(): void
    {
        $this->fakePipeline(captureOk: false);
        $scan = $this->upload();
        Http::fake();

        (new ProcessScan($scan))->handle(app(ScanPipeline::class), app(KiriEngine::class));

        Http::assertNothingSent();
        $this->getJson("/api/v1/merchant/scans/{$scan->id}/status")
            ->assertJsonPath('data.status', 'capture_rejected')
            ->assertJsonPath('data.capture.advice.0.code', 'move_slower_or_hold_steady');
        $this->assertSame('failed', $this->product->fresh()->scan_status);
    }

    public function test_lost_photos_are_reported_instead_of_scanning_fewer(): void
    {
        // The app sent 36 photos but only 20 arrived (PHP max_file_uploads).
        $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", [
            'method' => 'photos', 'photos_count' => 36, 'photos' => $this->photos(20),
        ], ['Accept-Language' => 'ar'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.photos.0', fn ($m) => str_contains($m, '20') && str_contains($m, '36'));
        $this->assertSame(0, $this->product->scanJobs()->count());

        $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", [
            'method' => 'photos', 'photos_count' => 20, 'photos' => $this->photos(20),
        ])->assertAccepted();
    }

    public function test_model_with_wrong_size_cannot_be_approved_and_can_be_reoriented(): void
    {
        $this->fakePipeline(withinTolerance: false);
        $scan = $this->upload();
        $scan->update(['status' => 'review', 'raw_model_path' => $scan->work_dir.'/raw.glb']);
        File::ensureDirectoryExists($scan->path());
        file_put_contents($scan->path('raw.glb'), GlbBox::make(1, 1, 1));
        (new FinishScan($scan))->handle(app(ScanPipeline::class));
        $this->postJson("/api/v1/merchant/scans/{$scan->id}/approve")
            ->assertUnprocessable()->assertJsonPath('calibration.deviation_pct.height', -40);

        $this->postJson("/api/v1/merchant/scans/{$scan->id}/adjust", ['corrections' => ['explode']])->assertUnprocessable();

        $this->postJson("/api/v1/merchant/scans/{$scan->id}/adjust", ['corrections' => ['flip', 'turn']])
            ->assertStatus(202)->assertJsonPath('data.status', 'finishing');
        Queue::assertPushed(FinishScan::class);
        $this->assertSame(['flip', 'turn'], $scan->fresh()->corrections);
    }

    public function test_kiri_failure_is_reported(): void
    {
        $this->fakePipeline();
        $scan = $this->upload();
        $scan->update(['status' => 'reconstructing', 'provider_task_id' => 'zzz']);
        Http::fake(['*getStatus*' => Http::response(['code' => 0, 'data' => ['status' => 1], 'ok' => true])]);

        (new PollScan($scan))->handle(app(KiriEngine::class));

        $this->getJson("/api/v1/merchant/scans/{$scan->id}/status")
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.failure_reason', 'reconstruction_failed');
    }

    public function test_webhook_only_triggers_a_status_check(): void
    {
        $this->fakePipeline();
        $scan = $this->upload();
        $scan->update(['status' => 'reconstructing', 'provider_task_id' => 'abc']);

        $this->postJson('/api/v1/webhooks/kiri', ['serialize' => 'abc', 'status' => 2])->assertOk();
        Queue::assertPushed(PollScan::class, fn ($job) => $job->scan->is($scan));
        $this->assertSame('reconstructing', $scan->fresh()->status); // nothing trusted from the payload

        $this->postJson('/api/v1/webhooks/kiri', ['serialize' => 'unknown', 'status' => 2])->assertOk();
    }

    public function test_validation_and_ownership(): void
    {
        Queue::fake();
        $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", ['method' => 'photos', 'photos' => $this->photos(5)])
            ->assertUnprocessable()->assertJsonValidationErrors('photos');

        $this->upload();
        $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", ['method' => 'photos', 'photos' => $this->photos()])
            ->assertStatus(409);

        $other = Store::factory()->create();
        Sanctum::actingAs($other->owner);
        $this->getJson('/api/v1/merchant/scans/'.ScanJob::first()->id.'/status')->assertNotFound();
    }

    public function test_falls_back_to_local_pipeline_without_a_kiri_key(): void
    {
        config(['services.kiri.key' => null]);
        Queue::fake();
        $this->postJson("/api/v1/merchant/products/{$this->product->id}/scan", ['method' => 'photos', 'photos' => $this->photos()])
            ->assertStatus(202)->assertJsonPath('data.provider', 'local');
    }

    /** Runs the real Python finishing step when its environment is installed. */
    public function test_real_finishing_calibrates_a_wrongly_sized_model(): void
    {
        if (! is_executable(config('services.scan.python'))) {
            $this->markTestSkipped('scan-processing virtualenv not installed');
        }
        $scan = $this->product->scanJobs()->create(['method' => 'photos', 'provider' => 'kiri', 'work_dir' => 'scans/test-real', 'status' => 'finishing']);
        File::ensureDirectoryExists($scan->path());
        // Reconstruction at a third of the real size.
        file_put_contents($scan->path('raw.glb'), GlbBox::make(0.4, 0.25, 0.2667));

        (new FinishScan($scan))->handle(app(ScanPipeline::class));

        $scan->refresh();
        $this->assertSame('review', $scan->status, (string) $scan->failure_reason);
        $this->assertTrue($scan->result_report['calibration']['within_tolerance']);
        $bounds = \App\Support\GlbInspector::bounds(Storage::disk(Media::DISK)->get($scan->preview_model_path));
        $this->assertEqualsWithDelta(1.2, $bounds['x'], 0.01);
        $this->assertEqualsWithDelta(0.75, $bounds['y'], 0.01);
        $this->assertEqualsWithDelta(0.8, $bounds['z'], 0.01);
    }
}
