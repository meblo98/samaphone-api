<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRefundRequest extends FormRequest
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
            'amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'method' => ['required', 'in:cash,wave,orange_money,bank_transfer,other'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'external_reference' => ['sometimes', 'nullable', 'string', 'max:160'],
        ];
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return [...parent::validationData(), 'idempotency_key' => $this->header('Idempotency-Key')];
    }
}
