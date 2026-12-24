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
            // Photo -> 3D: what Claude read from the photos, for the merchant to check.
            'ai' => $this->provider === 'claude' && $this->ai_spec ? [
                'summary' => $this->ai_spec['summary'] ?? null,
                'type' => $this->ai_spec['type'] ?? null,
                'shape' => $this->ai_spec['shape'] ?? null,
                'main_material' => $this->ai_spec['main_material'] ?? null,
                'main_color' => $this->ai_spec['main_color'] ?? null,
                'confidence' => $this->ai_spec['confidence'] ?? null,
            ] : null,
            'failure_reason' => $this->failure_reason,
            'failure_message' => $this->failure_reason ? __('api.scan.failure.'.str($this->failure_reason)->before(':')) : null,
            'created_at' => $this->created_at,
            'completed_at' => $this->completed_at,
        ];
    }
}
