<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shop>
 */
class ShopFactory extends Factory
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
            'name' => fake()->city().' Boutique',
            'address' => fake()->streetAddress(),
            'timezone' => 'Africa/Dakar',
            'currency' => 'XOF',
            'is_active' => true,
        ];
    }
}
