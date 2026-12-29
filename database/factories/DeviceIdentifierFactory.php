<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\DeviceIdentifier;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceIdentifier>
 */
class DeviceIdentifierFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'device_id' => Device::factory(),
            'identifier_type' => 'imei',
            'identifier_value' => fake()->unique()->numerify('###############'),
            'recorded_at' => now(),
            'released_at' => null,
        ];
    }

    public function forDevice(Device $device): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $device->tenant_id,
            'device_id' => $device->getKey(),
        ]);
    }
}
