<?php

namespace Database\Factories;

use App\Models\ProductModel;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_model_id' => ProductModel::factory(),
            'tenant_id' => fn (array $attributes): int => (int) ProductModel::query()->findOrFail($attributes['product_model_id'])->tenant_id,
            'name' => fake()->unique()->words(2, true),
            'storage_gb' => fake()->randomElement([64, 128, 256, 512]),
            'color' => fake()->colorName(),
            'sku' => fake()->unique()->bothify('SKU-####-??'),
            'wholesale_price' => fake()->numberBetween(50000, 500000),
            'is_active' => true,
        ];
    }
}
