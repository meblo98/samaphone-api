<?php

namespace App\Http\Requests;

use App\Models\Device;
use App\Models\DeviceIdentifier;
use App\Models\Tenant;
use App\Rules\ValidImei;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReplaceDeviceIdentifiersRequest extends FormRequest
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
            'imeis' => ['required', 'array', 'min:1', 'max:2'],
            'imeis.*' => ['required', 'string', 'distinct', 'regex:/^\d{15}$/', new ValidImei],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $tenant = $this->attributes->get(Tenant::class);
            $devicePublicId = $this->route('device');
            $imeis = $this->input('imeis');
            if (! $tenant instanceof Tenant || ! is_string($devicePublicId) || ! is_array($imeis)) {
                return;
            }

            $device = $tenant->devices()->where('public_id', $devicePublicId)->first();
            if (! $device instanceof Device) {
                return;
            }

            foreach ($imeis as $index => $imei) {
                if (! is_string($imei)) {
                    continue;
                }

                $existing = $tenant->deviceIdentifiers()
                    ->where('identifier_type', 'imei')
                    ->where('identifier_value', $imei)
                    ->first();

                if ($existing instanceof DeviceIdentifier
                    && ($existing->device_id !== $device->getKey() || $existing->released_at !== null)) {
                    $validator->errors()->add('imeis.'.$index, 'Cet IMEI a déjà été utilisé dans cette entreprise.');
                }
            }
        }];
    }
}
