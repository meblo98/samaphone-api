<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVariantRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'min:1', 'max:160'],
            'storage_gb' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'color' => ['sometimes', 'nullable', 'string', 'max:80'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:80'],
            'wholesale_price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000'],
            'is_active' => ['sometimes', 'boolean'],
        ];

        $tenant = $this->attributes->get(Tenant::class);
        $productPublicId = $this->route('product');
        $variantPublicId = $this->route('variant');
        if ($tenant instanceof Tenant) {
            $skuRule = Rule::unique('product_variants', 'sku')->where('tenant_id', $tenant->getKey());
            if (is_string($variantPublicId)) {
                $skuRule->ignore($variantPublicId, 'public_id');
            }
            $rules['sku'][] = $skuRule;

            if (is_string($productPublicId)) {
                $productId = $tenant->productModels()->where('public_id', $productPublicId)->value('id');
                if (is_numeric($productId)) {
                    $nameRule = Rule::unique('product_variants', 'name')->where('product_model_id', (int) $productId);
                    if (is_string($variantPublicId)) {
                        $nameRule->ignore($variantPublicId, 'public_id');
                    }
                    $rules['name'][] = $nameRule;
                }
            }
        }

        return $rules;
    }
}
