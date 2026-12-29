<?php

namespace App\Http\Requests;

use App\Models\Brand;
use App\Models\ProductModel;
use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'brand_id' => ['sometimes', 'required', 'uuid'],
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:160'],
            'model_number' => ['sometimes', 'nullable', 'string', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $tenant = $this->attributes->get(Tenant::class);
            $productPublicId = $this->route('product');
            if (! $tenant instanceof Tenant || ! is_string($productPublicId)) {
                return;
            }

            $product = $tenant->productModels()->where('public_id', $productPublicId)->first();
            if (! $product instanceof ProductModel) {
                return;
            }

            $brandPublicId = $this->input('brand_id');
            $brand = is_string($brandPublicId)
                ? $tenant->brands()->where('public_id', $brandPublicId)->first()
                : $product->brand;
            $productName = $this->input('name', $product->name);

            if ($brand instanceof Brand && is_string($productName)
                && $brand->productModels()
                    ->where('name', $productName)
                    ->where('id', '!=', $product->getKey())
                    ->exists()) {
                $validator->errors()->add('name', 'Ce modèle existe déjà sous cette marque.');
            }
        }];
    }
}
