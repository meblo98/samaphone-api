<?php

namespace App\Actions;

use App\Models\Device;
use App\Models\InventoryMovement;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferInventory
{
    /** @param list<string> $devicePublicIds
     * @return Collection<int, Device>
     */
    public function handle(Tenant $tenant, Shop $source, Shop $destination, User $actor, array $devicePublicIds): Collection
    {
        return DB::transaction(function () use ($tenant, $source, $destination, $actor, $devicePublicIds): Collection {
            $devices = $tenant->devices()
                ->where('shop_id', $source->getKey())
                ->whereIn('public_id', $devicePublicIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($devices->count() !== count($devicePublicIds)) {
                throw (new ModelNotFoundException)->setModel(Device::class);
            }

            foreach ($devices as $device) {
                if ($device->status !== 'in_stock') {
                    throw ValidationException::withMessages([
                        'device_ids' => 'Seuls les appareils disponibles peuvent être transférés.',
                    ]);
                }
            }

            foreach ($devices as $device) {
                $status = $device->status;
                $device->shop()->associate($destination);
                $device->save();

                $movement = new InventoryMovement([
                    'movement_type' => 'transfer',
                    'from_status' => $status,
                    'to_status' => $status,
                    'occurred_at' => now(),
                ]);
                $movement->tenant()->associate($tenant);
                $movement->device()->associate($device);
                $movement->shop()->associate($source);
                $movement->fromShop()->associate($source);
                $movement->toShop()->associate($destination);
                $movement->actor()->associate($actor);
                $movement->save();
            }

            return $devices;
        });
    }
}
