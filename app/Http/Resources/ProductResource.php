<?php

namespace App\Http\Resources;

use App\Models\ProductModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProductModel */
class ProductResource extends JsonResource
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
            'model_number' => $this->model_number,
            'is_active' => $this->is_active,
            'brand' => $this->whenLoaded('brand', fn () => BrandResource::make($this->brand)),
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
        ];
    }
}
