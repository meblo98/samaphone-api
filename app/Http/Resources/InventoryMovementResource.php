<?php

namespace App\Http\Resources;

use App\Models\InventoryMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InventoryMovement */
class InventoryMovementResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'type' => $this->movement_type,
            'from_status' => $this->from_status,
            'to_status' => $this->to_status,
            'reason' => $this->reason,
            'device_id' => $this->whenLoaded('device', fn () => $this->device->public_id),
            'shop_id' => $this->whenLoaded('shop', fn () => $this->shop->public_id),
            'from_shop_id' => $this->whenLoaded('fromShop', fn () => $this->fromShop?->public_id),
            'to_shop_id' => $this->whenLoaded('toShop', fn () => $this->toShop?->public_id),
            'actor_user_id' => $this->whenLoaded('actor', fn () => $this->actor?->public_id),
            'occurred_at' => $this->occurred_at,
        ];
    }
}
