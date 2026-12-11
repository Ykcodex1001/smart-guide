<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role->value,
            'profile_image' => $this->profile_image,
            'locale' => $this->locale,
            'has_store' => $this->store !== null,
            'created_at' => $this->created_at,
        ];
    }
}
