<?php

namespace App\Http\Requests;

use App\Models\Brand;
use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreProductRequest extends FormRequest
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
            'brand_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'model_number' => ['nullable', 'string', 'max:80'],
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
            $brandPublicId = $this->input('brand_id');
            $productName = $this->input('name');
            if (! $tenant instanceof Tenant || ! is_string($brandPublicId) || ! is_string($productName)) {
                return;
            }

            $brand = $tenant->brands()->where('public_id', $brandPublicId)->first();
            if ($brand instanceof Brand && $brand->productModels()->where('name', $productName)->exists()) {
                $validator->errors()->add('name', 'Ce modèle existe déjà sous cette marque.');
            }
        }];
    }
}
