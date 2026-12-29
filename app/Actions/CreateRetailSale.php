<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\IdempotencyService;
use Illuminate\Validation\ValidationException;

class CreateRetailSale
{
    /**
     * @param  array{device_id: string, selling_price: int, discount_amount?: int, due_at?: string|null, notes?: string|null}  $attributes
     * @return array{transaction: Transaction, replayed: bool}
     */
    public function handle(
        Tenant $tenant,
        Shop $shop,
        User $actor,
        ?Customer $customer,
        string $idempotencyKey,
        array $attributes,
        IdempotencyService $idempotencyService,
    ): array {
        $payload = [...$attributes, 'customer_id' => $customer?->public_id];

        return $idempotencyService->execute(
            $tenant,
            $shop,
            $actor,
            $idempotencyKey,
            $payload,
            fn (): Transaction => $this->create($tenant, $shop, $actor, $customer, $attributes),
            ['customer', 'items.device.productVariant.productModel.brand', 'items.device.identifiers'],
        );
    }

    /** @param array{device_id: string, selling_price: int, discount_amount?: int, due_at?: string|null, notes?: string|null} $attributes */
    private function create(Tenant $tenant, Shop $shop, User $actor, ?Customer $customer, array $attributes): Transaction
    {
        $device = $tenant->devices()
            ->where('shop_id', $shop->getKey())
            ->where('public_id', $attributes['device_id'])
            ->lockForUpdate()
            ->firstOrFail();
        if ($device->status !== 'in_stock') {
            throw ValidationException::withMessages([
                'device_id' => 'Cet appareil n’est plus disponible à la vente.',
            ]);
        }

        $discountAmount = $attributes['discount_amount'] ?? 0;
        if ($discountAmount > $attributes['selling_price']) {
            throw ValidationException::withMessages([
                'discount_amount' => 'La remise ne peut pas dépasser le prix affiché.',
            ]);
        }

        $transaction = $tenant->transactions()->make([
            'type' => 'retail_sale',
            'status' => 'confirmed',
            'payment_status' => $attributes['selling_price'] === $discountAmount ? 'paid' : 'unpaid',
            'subtotal_amount' => $attributes['selling_price'],
            'discount_amount' => $discountAmount,
            'total_amount' => $attributes['selling_price'] - $discountAmount,
            'notes' => $attributes['notes'] ?? null,
            'occurred_at' => now(),
            'confirmed_at' => now(),
        ]);
        $transaction->shop()->associate($shop);
        $transaction->customer()->associate($customer);
        $transaction->actor()->associate($actor);
        $transaction->save();

        $receivable = $transaction->receivable()->make([
            'original_amount' => $attributes['selling_price'] - $discountAmount,
            'outstanding_amount' => $attributes['selling_price'] - $discountAmount,
            'status' => $attributes['selling_price'] === $discountAmount ? 'paid' : 'open',
            'due_at' => $attributes['due_at'] ?? null,
            'closed_at' => $attributes['selling_price'] === $discountAmount ? now() : null,
        ]);
        $receivable->tenant()->associate($tenant);
        $receivable->shop()->associate($shop);
        $receivable->customer()->associate($customer);
        $receivable->save();

        $device->forceFill(['status' => 'sold'])->save();
        $transactionItem = $transaction->items()->make([
            'direction' => 'out',
            'unit_amount' => $attributes['selling_price'],
            'discount_amount' => $discountAmount,
            'cost_snapshot' => $device->purchase_cost,
        ]);
        $transactionItem->device()->associate($device);
        $transactionItem->save();

        $movement = new InventoryMovement([
            'movement_type' => 'retail_sale',
            'from_status' => 'in_stock',
            'to_status' => 'sold',
            'occurred_at' => now(),
        ]);
        $movement->tenant()->associate($tenant);
        $movement->device()->associate($device);
        $movement->shop()->associate($shop);
        $movement->fromShop()->associate($shop);
        $movement->actor()->associate($actor);
        $movement->transaction()->associate($transaction);
        $movement->save();

        return $transaction;
    }
}
