<?php

namespace App\Actions;

use App\Models\Device;
use App\Models\InventoryMovement;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdjustInventoryStatus
{
    public function handle(Device $device, Shop $shop, User $actor, string $targetStatus, string $reason): InventoryMovement
    {
        return DB::transaction(function () use ($device, $shop, $actor, $targetStatus, $reason): InventoryMovement {
            $lockedDevice = Device::query()->whereKey($device->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedDevice->shop_id !== $shop->getKey()) {
                throw (new ModelNotFoundException)->setModel(Device::class);
            }

            $fromStatus = $lockedDevice->status;
            $validTransition = ($fromStatus === 'in_stock' && $targetStatus === 'inspection')
                || ($fromStatus === 'inspection' && $targetStatus === 'in_stock');
            if (! $validTransition) {
                throw ValidationException::withMessages([
                    'target_status' => 'Seuls les passages entre stock disponible et inspection sont autorisés ici.',
                ]);
            }

            $lockedDevice->forceFill(['status' => $targetStatus])->save();
            $movement = new InventoryMovement([
                'movement_type' => 'status_adjustment',
                'from_status' => $fromStatus,
                'to_status' => $targetStatus,
                'reason' => $reason,
                'occurred_at' => now(),
            ]);
            $movement->tenant()->associate($lockedDevice->tenant_id);
            $movement->device()->associate($lockedDevice);
            $movement->shop()->associate($shop);
            $movement->fromShop()->associate($shop);
            $movement->toShop()->associate($shop);
            $movement->actor()->associate($actor);
            $movement->save();

            return $movement->load(['device', 'shop', 'fromShop', 'toShop']);
        });
    }
}
