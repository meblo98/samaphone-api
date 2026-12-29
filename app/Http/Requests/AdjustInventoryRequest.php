<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdjustInventoryRequest extends FormRequest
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
            'device_id' => ['required', 'uuid'],
            'target_status' => ['required', 'in:in_stock,inspection'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }
}
