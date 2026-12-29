<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVariantRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'min:1', 'max:160'],
            'storage_gb' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'color' => ['nullable', 'string', 'max:80'],
            'sku' => ['nullable', 'string', 'max:80'],
            'wholesale_price' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
        ];

        $tenant = $this->attributes->get(Tenant::class);
        $productPublicId = $this->route('product');
        if ($tenant instanceof Tenant) {
            $rules['sku'][] = Rule::unique('product_variants', 'sku')->where('tenant_id', $tenant->getKey());

            if (is_string($productPublicId)) {
                $productId = $tenant->productModels()->where('public_id', $productPublicId)->value('id');
                if (is_numeric($productId)) {
                    $rules['name'][] = Rule::unique('product_variants', 'name')->where('product_model_id', (int) $productId);
                }
            }
        }

        return $rules;
    }
}
