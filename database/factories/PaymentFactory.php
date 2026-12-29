<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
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
            'actor_user_id' => User::factory(),
            'direction' => 'in',
            'method' => 'cash',
            'amount' => 100000,
            'idempotency_key_hash' => hash('sha256', fake()->uuid()),
            'request_hash' => hash('sha256', fake()->uuid()),
            'paid_at' => now(),
        ];
    }
}
