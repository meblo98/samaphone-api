<?php

namespace App\Http\Requests;

use App\Rules\ValidImei;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreExchangeRequest extends FormRequest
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
            'customer_id' => ['required', 'uuid'],
            'due_at' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'incoming_items' => ['sometimes', 'array', 'max:100'],
            'incoming_items.*.product_variant_id' => ['required', 'uuid'],
            'incoming_items.*.condition' => ['required', 'in:new,excellent,good,fair,damaged'],
            'incoming_items.*.acquisition_value' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'incoming_items.*.imeis' => ['required', 'array', 'min:1', 'max:2'],
            'incoming_items.*.imeis.*' => ['required', 'string', 'distinct', 'regex:/^\d{15}$/', new ValidImei],
            'outgoing_items' => ['sometimes', 'array', 'max:100'],
            'outgoing_items.*.device_id' => ['required', 'uuid', 'distinct'],
            'outgoing_items.*.selling_price' => ['required', 'integer', 'min:0', 'max:100000000000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $incomingItems = $this->input('incoming_items', []);
            $outgoingItems = $this->input('outgoing_items', []);
            if (is_array($incomingItems) && is_array($outgoingItems) && count($incomingItems) === 0 && count($outgoingItems) === 0) {
                $validator->errors()->add('incoming_items', 'Sélectionnez au moins un appareil reçu ou remis au client.');
            }
        });
    }

    /** @return array<string, mixed> */
    public function validationData(): array
    {
        return [...parent::validationData(), 'idempotency_key' => $this->header('Idempotency-Key')];
    }
}
