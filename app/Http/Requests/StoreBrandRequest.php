<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBrandRequest extends FormRequest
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
        $tenant = $this->attributes->get(Tenant::class);
        $nameRule = Rule::unique('brands', 'name');
        if ($tenant instanceof Tenant) {
            $nameRule->where('tenant_id', $tenant->getKey());
        }

        return [
            'name' => ['required', 'string', 'min:2', 'max:120', $nameRule],
        ];
    }
}
