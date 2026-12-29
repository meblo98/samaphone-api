<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Receivable;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Receivable>
 */
class ReceivableFactory extends Factory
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
            'transaction_id' => Transaction::factory(),
            'customer_id' => Customer::factory(),
            'original_amount' => 100000,
            'outstanding_amount' => 100000,
            'status' => 'open',
        ];
    }
}
