<?php

namespace Database\Factories;

use App\Models\Brand;
use App\Models\ProductModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductModel>
 */
class ProductModelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'brand_id' => Brand::factory(),
            'tenant_id' => fn (array $attributes): int => (int) Brand::query()->findOrFail($attributes['brand_id'])->tenant_id,
            'name' => fake()->unique()->words(2, true),
            'model_number' => fake()->bothify('SM-####'),
            'is_active' => true,
        ];
    }
}
