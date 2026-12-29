<?php

namespace App\Actions;

use App\Models\Device;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RegisterDevice
{
    /** @param array{condition: string, purchase_cost: int, imeis: list<string>} $attributes */
    public function handle(Tenant $tenant, Shop $shop, User $actor, ProductVariant $variant, array $attributes): Device
    {
        return DB::transaction(function () use ($tenant, $shop, $actor, $variant, $attributes): Device {
            $device = $tenant->devices()->make([
                'condition' => $attributes['condition'],
                'status' => 'in_stock',
                'purchase_cost' => $attributes['purchase_cost'],
            ]);
            $device->shop()->associate($shop);
            $device->productVariant()->associate($variant);
            $device->save();

            foreach ($attributes['imeis'] as $imei) {
                $identifier = $device->identifiers()->make([
                    'identifier_type' => 'imei',
                    'identifier_value' => $imei,
                    'recorded_at' => now(),
                ]);
                $identifier->tenant()->associate($tenant);
                $identifier->save();
            }

            $movement = new InventoryMovement([
                'movement_type' => 'initial_stock',
                'to_status' => 'in_stock',
                'occurred_at' => now(),
            ]);
            $movement->tenant()->associate($tenant);
            $movement->device()->associate($device);
            $movement->shop()->associate($shop);
            $movement->toShop()->associate($shop);
            $movement->actor()->associate($actor);
            $movement->save();

            return $device->load(['productVariant.productModel.brand', 'identifiers']);
        });
    }
}
