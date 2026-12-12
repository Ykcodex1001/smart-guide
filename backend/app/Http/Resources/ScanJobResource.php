<?php

namespace App\Http\Resources;

use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScanJobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $calibration = $this->result_report['calibration'] ?? null;
        $quality = $this->quality_report ?? [];

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'method' => $this->method,
            'status' => $this->status,
            'status_label' => __('api.scan.status.'.$this->status),
            'provider' => $this->provider,
            'preview_model_url' => Media::url($this->preview_model_path),
            'calibration' => $calibration,
            'can_approve' => $this->status === 'review' && ($calibration['within_tolerance'] ?? false),
            'corrections' => $this->corrections ?? [],
            'capture' => $quality ? [
                'images_kept' => $quality['kept'] ?? null,
                'images_rejected' => $quality['rejected'] ?? null,
                'min_required' => $quality['min_required'] ?? null,
                'rejection_reasons' => $quality['rejection_reasons'] ?? [],
                'advice' => collect($quality['advice'] ?? [])->map(fn ($a) => ['code' => $a, 'message' => __('api.scan.advice.'.$a)]),
            ] : null,
            'failure_reason' => $this->failure_reason,
            'failure_message' => $this->failure_reason ? __('api.scan.failure.'.str($this->failure_reason)->before(':')) : null,
            'created_at' => $this->created_at,
            'completed_at' => $this->completed_at,
        ];
    }
}
