<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use App\Rules\ValidImei;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDeviceRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $imeiRules = ['required', 'string', 'distinct', 'regex:/^\d{15}$/', new ValidImei];
        $tenant = $this->attributes->get(Tenant::class);
        if ($tenant instanceof Tenant) {
            $imeiRules[] = Rule::unique('device_identifiers', 'identifier_value')
                ->where('tenant_id', $tenant->getKey())
                ->where('identifier_type', 'imei');
        }

        return [
            'product_variant_id' => ['required', 'uuid'],
            'condition' => ['required', 'in:new,excellent,good,fair,damaged'],
            'purchase_cost' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'imeis' => ['required', 'array', 'min:1', 'max:2'],
            'imeis.*' => $imeiRules,
        ];
    }
}
