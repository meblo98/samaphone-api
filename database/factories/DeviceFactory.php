<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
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
            'shop_id' => Shop::factory(),
            'product_variant_id' => ProductVariant::factory(),
            'condition' => 'good',
            'status' => 'in_stock',
            'purchase_cost' => fake()->numberBetween(10000, 1500000),
        ];
    }

    public function forInventory(Shop $shop, ProductVariant $variant): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $shop->tenant_id,
            'shop_id' => $shop->getKey(),
            'product_variant_id' => $variant->getKey(),
        ]);
    }
}
