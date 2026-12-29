<?php

namespace App\Http\Resources;

use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProductVariant */
class ProductVariantResource extends JsonResource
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
            'name' => $this->name,
            'storage_gb' => $this->storage_gb,
            'color' => $this->color,
            'sku' => $this->sku,
            'wholesale_price' => $this->wholesale_price,
            'is_active' => $this->is_active,
        ];
    }
}
