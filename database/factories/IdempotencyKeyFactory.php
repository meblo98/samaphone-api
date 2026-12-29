<?php

namespace Database\Factories;

use App\Models\IdempotencyKey;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IdempotencyKey>
 */
class IdempotencyKeyFactory extends Factory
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
            'user_id' => User::factory(),
            'transaction_id' => Transaction::factory(),
            'key_hash' => hash('sha256', fake()->uuid()),
            'request_hash' => hash('sha256', fake()->uuid()),
        ];
    }
}
