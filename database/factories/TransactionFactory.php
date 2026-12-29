<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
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
            'public_id' => (string) Str::uuid(),
            'type' => 'purchase',
            'status' => 'draft',
            'payment_status' => 'unpaid',
            'subtotal_amount' => 0,
            'discount_amount' => 0,
            'total_amount' => 0,
            'occurred_at' => now(),
        ];
    }
}
