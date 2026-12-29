<?php

namespace App\Actions;

use App\Models\Device;
use Illuminate\Support\Facades\DB;

class ReplaceDeviceIdentifiers
{
    /** @param list<string> $imeis */
    public function handle(Device $device, array $imeis): Device
    {
        return DB::transaction(function () use ($device, $imeis): Device {
            $lockedDevice = Device::query()->whereKey($device->getKey())->lockForUpdate()->firstOrFail();
            $activeIdentifiers = $lockedDevice->identifiers()
                ->where('identifier_type', 'imei')
                ->whereNull('released_at')
                ->lockForUpdate()
                ->get();
            $currentImeis = $activeIdentifiers->pluck('identifier_value')->all();

            foreach ($activeIdentifiers as $identifier) {
                if (! in_array($identifier->identifier_value, $imeis, true)) {
                    $identifier->forceFill(['released_at' => now()])->save();
                }
            }

            foreach ($imeis as $imei) {
                if (in_array($imei, $currentImeis, true)) {
                    continue;
                }

                $identifier = $lockedDevice->identifiers()->make([
                    'identifier_type' => 'imei',
                    'identifier_value' => $imei,
                    'recorded_at' => now(),
                ]);
                $identifier->tenant()->associate($lockedDevice->tenant_id);
                $identifier->save();
            }

            return $lockedDevice->load(['productVariant.productModel.brand', 'identifiers']);
        });
    }
}
