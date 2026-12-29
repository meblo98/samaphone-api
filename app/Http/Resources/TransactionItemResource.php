<?php

namespace App\Http\Resources;

use App\Models\TransactionItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TransactionItem */
class TransactionItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'direction' => $this->direction,
            'unit_amount' => $this->unit_amount,
            'discount_amount' => $this->discount_amount,
            'cost_snapshot' => $this->cost_snapshot,
            'gross_margin' => $this->direction === 'out' && $this->cost_snapshot !== null
                ? $this->unit_amount - $this->discount_amount - $this->cost_snapshot
                : null,
            'device' => DeviceResource::make($this->whenLoaded('device')),
        ];
    }
}
