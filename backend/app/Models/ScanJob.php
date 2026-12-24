<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product digitization attempt: photos or a video go through capture
 * validation, reconstruction (KIRI Engine or the local pipeline), then
 * orientation + scale calibration, and wait for the merchant's approval.
 */
class ScanJob extends Model
{
    public const ACTIVE = ['uploaded', 'validating', 'reconstructing', 'finishing'];

    protected $fillable = [
        'method', 'status', 'provider', 'provider_task_id', 'provider_status', 'work_dir',
        'quality_report', 'ai_spec', 'result_report', 'corrections', 'raw_model_path', 'preview_model_path',
        'failure_reason', 'polls', 'submitted_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'quality_report' => 'array',
            'ai_spec' => 'array',
            'result_report' => 'array',
            'corrections' => 'array',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Absolute path of the job's private working directory. */
    public function path(string $relative = ''): string
    {
        return storage_path('app/private/'.$this->work_dir.($relative !== '' ? '/'.$relative : ''));
    }

    public function fail(string $reason): void
    {
        $this->update(['status' => 'failed', 'failure_reason' => $reason, 'completed_at' => now()]);
        $this->product->syncScanStatus();
    }
}
