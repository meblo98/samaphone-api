<?php

namespace App\Actions;

use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\IdempotencyService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CreatePurchase
{
    /**
     * @param array{
     *   counterparty_name?: string|null,
     *   notes?: string|null,
     *   items: list<array{product_variant_id: string, condition: string, purchase_cost: int, imeis: list<string>}>
     * } $attributes
     * @return array{transaction: Transaction, replayed: bool}
     */
    public function handle(
        Tenant $tenant,
        Shop $shop,
        User $actor,
        ?Supplier $supplier,
        string $idempotencyKey,
        array $attributes,
        IdempotencyService $idempotencyService,
    ): array {
        $payload = [...$attributes, 'supplier_id' => $supplier?->public_id];

        return $idempotencyService->execute(
            $tenant,
            $shop,
            $actor,
            $idempotencyKey,
            $payload,
            fn (): Transaction => $this->create($tenant, $shop, $actor, $supplier, $attributes),
            ['supplier', 'items.device.productVariant.productModel.brand', 'items.device.identifiers'],
        );
    }

    /**
     * @param array{
     *   counterparty_name?: string|null,
     *   notes?: string|null,
     *   items: list<array{product_variant_id: string, condition: string, purchase_cost: int, imeis: list<string>}>
     * } $attributes
     */
    private function create(Tenant $tenant, Shop $shop, User $actor, ?Supplier $supplier, array $attributes): Transaction
    {
        $variantIds = array_values(array_unique(array_map(
            static fn (array $item): string => $item['product_variant_id'],
            $attributes['items'],
        )));
        $variants = $tenant->productVariants()
            ->whereIn('public_id', $variantIds)
            ->where('is_active', true)
            ->lockForUpdate()
            ->get()
            ->keyBy('public_id');

        if ($variants->count() !== count($variantIds)) {
            throw (new ModelNotFoundException)->setModel(ProductVariant::class);
        }

        $totalAmount = array_sum(array_map(
            static fn (array $item): int => $item['purchase_cost'],
            $attributes['items'],
        ));
        $transaction = $tenant->transactions()->make([
            'type' => 'purchase',
            'status' => 'confirmed',
            'payment_status' => $totalAmount === 0 ? 'paid' : 'unpaid',
            'counterparty_name' => $attributes['counterparty_name'] ?? null,
            'subtotal_amount' => $totalAmount,
            'discount_amount' => 0,
            'total_amount' => $totalAmount,
            'notes' => $attributes['notes'] ?? null,
            'occurred_at' => now(),
            'confirmed_at' => now(),
        ]);
        $transaction->shop()->associate($shop);
        $transaction->supplier()->associate($supplier);
        $transaction->actor()->associate($actor);
        $transaction->save();

        foreach ($attributes['items'] as $item) {
            $variant = $variants->get($item['product_variant_id']);
            if (! $variant instanceof ProductVariant) {
                throw (new ModelNotFoundException)->setModel(ProductVariant::class);
            }

            $device = $tenant->devices()->make([
                'condition' => $item['condition'],
                'status' => 'in_stock',
                'purchase_cost' => $item['purchase_cost'],
            ]);
            $device->shop()->associate($shop);
            $device->productVariant()->associate($variant);
            $device->save();

            foreach ($item['imeis'] as $imei) {
                $identifier = $device->identifiers()->make([
                    'identifier_type' => 'imei',
                    'identifier_value' => $imei,
                    'recorded_at' => now(),
                ]);
                $identifier->tenant()->associate($tenant);
                $identifier->save();
            }

            $transactionItem = $transaction->items()->make([
                'direction' => 'in',
                'unit_amount' => $item['purchase_cost'],
                'discount_amount' => 0,
                'cost_snapshot' => $item['purchase_cost'],
            ]);
            $transactionItem->device()->associate($device);
            $transactionItem->save();

            $movement = new InventoryMovement([
                'movement_type' => 'purchase',
                'to_status' => 'in_stock',
                'occurred_at' => now(),
            ]);
            $movement->tenant()->associate($tenant);
            $movement->device()->associate($device);
            $movement->shop()->associate($shop);
            $movement->toShop()->associate($shop);
            $movement->actor()->associate($actor);
            $movement->transaction()->associate($transaction);
            $movement->save();
        }

        return $transaction;
    }
}
