<?php

namespace App\Actions;

use App\Models\IdempotencyKey;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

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
    ): array {
        $payload = [...$attributes, 'supplier_id' => $supplier?->public_id];
        $requestHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $keyHash = hash('sha256', $idempotencyKey);
        $existing = $this->findExisting($tenant, $shop, $actor, $keyHash);
        if ($existing instanceof IdempotencyKey) {
            return $this->replay($existing, $requestHash);
        }

        try {
            return DB::transaction(function () use ($tenant, $shop, $actor, $supplier, $attributes, $keyHash, $requestHash): array {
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
                    'payment_status' => 'unpaid',
                    'counterparty_name' => $attributes['counterparty_name'] ?? null,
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

                $idempotencyRecord = $tenant->idempotencyKeys()->make([
                    'key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                ]);
                $idempotencyRecord->shop()->associate($shop);
                $idempotencyRecord->user()->associate($actor);
                $idempotencyRecord->transaction()->associate($transaction);
                $idempotencyRecord->save();

                return [
                    'transaction' => $transaction->load(['supplier', 'items.device.productVariant.productModel.brand', 'items.device.identifiers']),
                    'replayed' => false,
                ];
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->findExisting($tenant, $shop, $actor, $keyHash);
            if (! $existing instanceof IdempotencyKey) {
                throw $exception;
            }

            return $this->replay($existing, $requestHash);
        }
    }

    private function findExisting(Tenant $tenant, Shop $shop, User $actor, string $keyHash): ?IdempotencyKey
    {
        return $tenant->idempotencyKeys()
            ->where('shop_id', $shop->getKey())
            ->where('user_id', $actor->getKey())
            ->where('key_hash', $keyHash)
            ->with(['transaction.supplier', 'transaction.items.device.productVariant.productModel.brand', 'transaction.items.device.identifiers'])
            ->first();
    }

    /** @return array{transaction: Transaction, replayed: bool} */
    private function replay(IdempotencyKey $existing, string $requestHash): array
    {
        if (! hash_equals($existing->request_hash, $requestHash)) {
            throw new ConflictHttpException('Cette clé d’idempotence a déjà été utilisée avec un autre contenu.');
        }

        return ['transaction' => $existing->transaction, 'replayed' => true];
    }
}
