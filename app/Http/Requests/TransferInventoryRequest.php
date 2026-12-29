<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TransferInventoryRequest extends FormRequest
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
            'destination_shop_id' => ['required', 'uuid'],
            'device_ids' => ['required', 'array', 'min:1', 'max:100'],
            'device_ids.*' => ['required', 'string', 'uuid', 'distinct'],
        ];
    }
}
