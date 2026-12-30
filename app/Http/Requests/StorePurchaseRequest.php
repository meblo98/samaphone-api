<?php

namespace App\Http\Requests;

use App\Rules\ValidImei;
use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'min:16', 'max:128'],
            'supplier_id' => ['sometimes', 'nullable', 'uuid'],
            'counterparty_name' => ['required_without:supplier_id', 'nullable', 'string', 'min:2', 'max:160'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_variant_id' => ['required', 'uuid'],
            'items.*.condition' => ['required', 'in:new,excellent,good,fair,damaged'],
            'items.*.purchase_cost' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'items.*.imeis' => ['required', 'array', 'min:1', 'max:2'],
            'items.*.imeis.*' => ['required', 'string', 'distinct', 'regex:/^\d{15}$/', new ValidImei],
        ];
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return [...parent::validationData(), 'idempotency_key' => $this->header('Idempotency-Key')];
    }
}
