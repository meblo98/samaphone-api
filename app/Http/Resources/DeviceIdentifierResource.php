<?php

namespace App\Http\Resources;

use App\Models\DeviceIdentifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeviceIdentifier */
class DeviceIdentifierResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->identifier_type,
            'value' => $this->identifier_value,
            'recorded_at' => $this->recorded_at,
            'released_at' => $this->released_at,
        ];
    }
}
