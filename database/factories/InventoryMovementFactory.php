<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\InventoryMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryMovement>
 */
class InventoryMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'device_id' => Device::factory(),
            'tenant_id' => fn (array $attributes): int => (int) Device::query()->findOrFail($attributes['device_id'])->tenant_id,
            'shop_id' => fn (array $attributes): int => (int) Device::query()->findOrFail($attributes['device_id'])->shop_id,
            'from_shop_id' => null,
            'to_shop_id' => fn (array $attributes): int => (int) Device::query()->findOrFail($attributes['device_id'])->shop_id,
            'actor_user_id' => null,
            'movement_type' => 'initial_stock',
            'occurred_at' => now(),
        ];
    }
}
