<?php

namespace App\Http\Requests;

use App\Rules\ValidImei;
use Illuminate\Foundation\Http\FormRequest;

class DeviceIndexRequest extends FormRequest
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
        return [
            'q' => ['sometimes', 'string', 'max:100'],
            'imei' => ['sometimes', 'string', 'regex:/^\d{15}$/', new ValidImei],
            'status' => ['sometimes', 'in:in_stock,inspection,reserved,sold,returned,removed'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
