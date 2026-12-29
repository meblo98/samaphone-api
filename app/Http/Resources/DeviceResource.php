<?php

namespace App\Http\Resources;

use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Device */
class DeviceResource extends JsonResource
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
            'status' => $this->status,
            'condition' => $this->condition,
            'purchase_cost' => $this->purchase_cost,
            'product_variant' => $this->whenLoaded('productVariant', fn (): array => [
                'id' => $this->productVariant->public_id,
                'name' => $this->productVariant->name,
                'storage_gb' => $this->productVariant->storage_gb,
                'color' => $this->productVariant->color,
                'product_model' => [
                    'id' => $this->productVariant->productModel->public_id,
                    'name' => $this->productVariant->productModel->name,
                    'model_number' => $this->productVariant->productModel->model_number,
                    'brand' => [
                        'id' => $this->productVariant->productModel->brand->public_id,
                        'name' => $this->productVariant->productModel->brand->name,
                    ],
                ],
            ]),
            'imeis' => DeviceIdentifierResource::collection($this->whenLoaded('identifiers')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
