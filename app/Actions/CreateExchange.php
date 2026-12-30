<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\Device;
use App\Models\DeviceIdentifier;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\IdempotencyService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class CreateExchange
{
    /**
     * @param array{
     *   incoming_items?: list<array{product_variant_id: string, condition: string, acquisition_value: int, imeis: list<string>}>,
     *   outgoing_items?: list<array{device_id: string, selling_price: int}>,
     *   due_at?: string|null,
     *   notes?: string|null
     * } $attributes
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

    /**
     * @param array{
     *   incoming_items?: list<array{product_variant_id: string, condition: string, acquisition_value: int, imeis: list<string>}>,
     *   outgoing_items?: list<array{device_id: string, selling_price: int}>,
     *   due_at?: string|null,
     *   notes?: string|null
     * } $attributes
     */
    private function create(Tenant $tenant, Shop $shop, User $actor, Customer $customer, array $attributes): Transaction
    {
        $incomingItems = $attributes['incoming_items'] ?? [];
        $outgoingItems = $attributes['outgoing_items'] ?? [];
        $deviceIds = array_map(static fn (array $item): string => $item['device_id'], $outgoingItems);
        $incomingImeis = array_values(array_unique(array_merge(...array_map(
            static fn (array $item): array => $item['imeis'],
            $incomingItems,
        ))));
        $knownIdentifiers = $tenant->deviceIdentifiers()
            ->where('identifier_type', 'imei')
            ->whereIn('identifier_value', $incomingImeis)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('identifier_value');
        $knownDeviceIds = $knownIdentifiers->pluck('device_id')->unique()->all();
        $lockedDevices = $tenant->devices()
            ->where(fn ($query) => $query
                ->where(fn ($outgoingQuery) => $outgoingQuery
                    ->whereIn('public_id', $deviceIds)
                    ->where('shop_id', $shop->getKey()))
                ->orWhereIn('id', $knownDeviceIds))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        $devices = $lockedDevices
            ->whereIn('public_id', $deviceIds)
            ->keyBy('public_id');
        if ($devices->count() !== count($deviceIds)) {
            throw (new ModelNotFoundException)->setModel(Device::class);
        }
        $knownIncomingDevices = $lockedDevices->whereIn('id', $knownDeviceIds)->keyBy('id');
        $variantIds = array_values(array_unique(array_map(
            static fn (array $item): string => $item['product_variant_id'],
            $incomingItems,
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

        foreach ($incomingItems as $item) {
            $matchingDevices = collect($item['imeis'])
                ->map(fn (string $imei): ?DeviceIdentifier => $knownIdentifiers->get($imei))
                ->filter()
                ->pluck('device_id')
                ->unique();
            if ($matchingDevices->count() > 1) {
                throw ValidationException::withMessages([
                    'incoming_items' => 'Les IMEI reçus doivent appartenir au même appareil.',
                ]);
            }
            if ($matchingDevices->isNotEmpty()) {
                $knownDevice = $knownIncomingDevices->get($matchingDevices->first());
                if (! $knownDevice instanceof Device) {
                    throw (new ModelNotFoundException)->setModel(Device::class);
                }
                if (in_array($knownDevice->public_id, $deviceIds, true)) {
                    throw ValidationException::withMessages([
                        'incoming_items' => 'Un même appareil ne peut pas être reçu et remis dans le même échange.',
                    ]);
                }
                if ($knownDevice->status !== 'sold' && $knownDevice->status !== 'returned') {
                    throw ValidationException::withMessages([
                        'incoming_items' => 'Un appareil déjà suivi ne peut être repris que s’il a été vendu ou retourné.',
                    ]);
                }
                if ($knownDevice->product_variant_id !== $variants->get($item['product_variant_id'])?->getKey()) {
                    throw ValidationException::withMessages([
                        'incoming_items' => 'La variante déclarée ne correspond pas à l’appareil identifié par son IMEI.',
                    ]);
                }

                $activeImeis = $knownDevice->identifiers()
                    ->where('identifier_type', 'imei')
                    ->whereNull('released_at')
                    ->orderBy('id')
                    ->pluck('identifier_value')
                    ->all();
                $providedImeis = $item['imeis'];
                sort($activeImeis);
                sort($providedImeis);
                if ($activeImeis !== $providedImeis) {
                    throw ValidationException::withMessages([
                        'incoming_items' => 'Les IMEI d’un appareil déjà connu doivent correspondre à ses identifiants actifs.',
                    ]);
                }
            }
            foreach ($item['imeis'] as $imei) {
                $identifier = $knownIdentifiers->get($imei);
                if ($identifier instanceof DeviceIdentifier && $identifier->released_at !== null) {
                    throw ValidationException::withMessages([
                        'incoming_items' => 'Un IMEI historisé ne peut pas être réattribué à un autre appareil.',
                    ]);
                }
            }
        }

        foreach ($devices as $device) {
            if ($device->status !== 'in_stock') {
                throw ValidationException::withMessages([
                    'outgoing_items' => 'Tous les appareils remis au client doivent être disponibles en stock.',
                ]);
            }
        }

        // Existing sold devices reuse their physical row, preserving IMEI history.
        $incomingAmount = array_sum(array_map(
            static fn (array $item): int => $item['acquisition_value'],
            $incomingItems,
        ));
        $outgoingAmount = array_sum(array_map(
            static fn (array $item): int => $item['selling_price'],
            $outgoingItems,
        ));
        $balanceDirection = match (true) {
            $outgoingAmount > $incomingAmount => 'customer_owes',
            $incomingAmount > $outgoingAmount => 'shop_owes',
            default => 'even',
        };
        $balanceAmount = abs($outgoingAmount - $incomingAmount);

        $transaction = $tenant->transactions()->make([
            'type' => 'exchange',
            'status' => 'confirmed',
            'payment_status' => $balanceAmount === 0 ? 'paid' : 'unpaid',
            'subtotal_amount' => 0,
            'discount_amount' => 0,
            'incoming_amount' => $incomingAmount,
            'outgoing_amount' => $outgoingAmount,
            'balance_direction' => $balanceDirection,
            'total_amount' => $balanceAmount,
            'notes' => $attributes['notes'] ?? null,
            'occurred_at' => now(),
            'confirmed_at' => now(),
        ]);
        $transaction->shop()->associate($shop);
        $transaction->customer()->associate($customer);
        $transaction->actor()->associate($actor);
        $transaction->save();

        if ($balanceDirection === 'customer_owes') {
            $receivable = $transaction->receivable()->make([
                'original_amount' => $balanceAmount,
                'outstanding_amount' => $balanceAmount,
                'status' => 'open',
                'due_at' => $attributes['due_at'] ?? null,
            ]);
            $receivable->tenant()->associate($tenant);
            $receivable->shop()->associate($shop);
            $receivable->customer()->associate($customer);
            $receivable->save();
        }

        foreach ($incomingItems as $item) {
            $variant = $variants->get($item['product_variant_id']);
            if (! $variant instanceof ProductVariant) {
                throw (new ModelNotFoundException)->setModel(ProductVariant::class);
            }
            $status = in_array($item['condition'], ['fair', 'damaged'], true) ? 'inspection' : 'in_stock';
            $matchingDeviceId = collect($item['imeis'])
                ->map(fn (string $imei): ?DeviceIdentifier => $knownIdentifiers->get($imei))
                ->filter()
                ->pluck('device_id')
                ->first();
            if ($matchingDeviceId !== null) {
                $device = $knownIncomingDevices->get($matchingDeviceId);
                if (! $device instanceof Device) {
                    throw (new ModelNotFoundException)->setModel(Device::class);
                }
                $previousStatus = $device->status;
                $previousShopId = $device->shop_id;
                $device->forceFill([
                    'shop_id' => $shop->getKey(),
                    'condition' => $item['condition'],
                    'status' => $status,
                    'purchase_cost' => $item['acquisition_value'],
                ])->save();
            } else {
                $device = $tenant->devices()->make([
                    'condition' => $item['condition'],
                    'status' => $status,
                    'purchase_cost' => $item['acquisition_value'],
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
                $previousStatus = null;
                $previousShopId = null;
            }

            $transactionItem = $transaction->items()->make([
                'direction' => 'in',
                'unit_amount' => $item['acquisition_value'],
                'discount_amount' => 0,
                'cost_snapshot' => $item['acquisition_value'],
            ]);
            $transactionItem->device()->associate($device);
            $transactionItem->save();

            $movement = new InventoryMovement([
                'movement_type' => 'exchange_in',
                'to_status' => $status,
                'occurred_at' => now(),
            ]);
            $movement->tenant()->associate($tenant);
            $movement->device()->associate($device);
            $movement->shop()->associate($shop);
            if ($previousShopId !== null) {
                $movement->fromShop()->associate($previousShopId);
            }
            $movement->toShop()->associate($shop);
            $movement->actor()->associate($actor);
            $movement->transaction()->associate($transaction);
            if ($previousStatus !== null) {
                $movement->from_status = $previousStatus;
            }
            $movement->save();
        }

        foreach ($outgoingItems as $item) {
            $device = $devices->get($item['device_id']);
            if (! $device instanceof Device) {
                throw (new ModelNotFoundException)->setModel(Device::class);
            }
            $device->forceFill(['status' => 'sold'])->save();
            $transactionItem = $transaction->items()->make([
                'direction' => 'out',
                'unit_amount' => $item['selling_price'],
                'discount_amount' => 0,
                'cost_snapshot' => $device->purchase_cost,
            ]);
            $transactionItem->device()->associate($device);
            $transactionItem->save();

            $movement = new InventoryMovement([
                'movement_type' => 'exchange_out',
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
