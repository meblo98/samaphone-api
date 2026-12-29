<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\Device;
use App\Models\InventoryMovement;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\IdempotencyService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class CreateWholesaleSale
{
    /**
     * @param  array{items: list<array{device_id: string, selling_price: int, discount_amount?: int}>, due_at?: string|null, notes?: string|null}  $attributes
     * @return array{transaction: Transaction, replayed: bool}
     */
    public function handle(
        Tenant $tenant,
        Shop $shop,
        User $actor,
        Customer $customer,
        string $idempotencyKey,
        array $attributes,
        IdempotencyService $idempotencyService,
    ): array {
        $payload = [...$attributes, 'customer_id' => $customer->public_id];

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

    /** @param array{items: list<array{device_id: string, selling_price: int, discount_amount?: int}>, due_at?: string|null, notes?: string|null} $attributes */
    private function create(Tenant $tenant, Shop $shop, User $actor, Customer $customer, array $attributes): Transaction
    {
        $deviceIds = array_map(static fn (array $item): string => $item['device_id'], $attributes['items']);
        $devices = $tenant->devices()
            ->where('shop_id', $shop->getKey())
            ->whereIn('public_id', $deviceIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('public_id');
        if ($devices->count() !== count($deviceIds)) {
            throw (new ModelNotFoundException)->setModel(Device::class);
        }

        foreach ($devices as $device) {
            if ($device->status !== 'in_stock') {
                throw ValidationException::withMessages([
                    'items' => 'Tous les appareils du panier doivent être disponibles en stock.',
                ]);
            }
        }

        $subtotalAmount = array_sum(array_map(
            static fn (array $item): int => $item['selling_price'],
            $attributes['items'],
        ));
        $discountAmount = array_sum(array_map(
            static fn (array $item): int => $item['discount_amount'] ?? 0,
            $attributes['items'],
        ));
        foreach ($attributes['items'] as $item) {
            if (($item['discount_amount'] ?? 0) > $item['selling_price']) {
                throw ValidationException::withMessages([
                    'items' => 'La remise d’un appareil ne peut pas dépasser son prix.',
                ]);
            }
        }

        $transaction = $tenant->transactions()->make([
            'type' => 'wholesale_sale',
            'status' => 'confirmed',
            'payment_status' => $subtotalAmount === $discountAmount ? 'paid' : 'unpaid',
            'subtotal_amount' => $subtotalAmount,
            'discount_amount' => $discountAmount,
            'total_amount' => $subtotalAmount - $discountAmount,
            'notes' => $attributes['notes'] ?? null,
            'occurred_at' => now(),
            'confirmed_at' => now(),
        ]);
        $transaction->shop()->associate($shop);
        $transaction->customer()->associate($customer);
        $transaction->actor()->associate($actor);
        $transaction->save();

        $receivable = $transaction->receivable()->make([
            'original_amount' => $subtotalAmount - $discountAmount,
            'outstanding_amount' => $subtotalAmount - $discountAmount,
            'status' => $subtotalAmount === $discountAmount ? 'paid' : 'open',
            'due_at' => $attributes['due_at'] ?? null,
            'closed_at' => $subtotalAmount === $discountAmount ? now() : null,
        ]);
        $receivable->tenant()->associate($tenant);
        $receivable->shop()->associate($shop);
        $receivable->customer()->associate($customer);
        $receivable->save();

        foreach ($attributes['items'] as $item) {
            $device = $devices->get($item['device_id']);
            if (! $device instanceof Device) {
                throw (new ModelNotFoundException)->setModel(Device::class);
            }

            $device->forceFill(['status' => 'sold'])->save();
            $transactionItem = $transaction->items()->make([
                'direction' => 'out',
                'unit_amount' => $item['selling_price'],
                'discount_amount' => $item['discount_amount'] ?? 0,
                'cost_snapshot' => $device->purchase_cost,
            ]);
            $transactionItem->device()->associate($device);
            $transactionItem->save();

            $movement = new InventoryMovement([
                'movement_type' => 'wholesale_sale',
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
        }

        return $transaction;
    }
}
