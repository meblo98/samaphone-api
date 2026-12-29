<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\Shop;
use App\Models\User;

class DevicePolicy
{
    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('devices.view');
    }

    public function view(User $user, Device $device, Shop $shop): bool
    {
        return $device->tenant_id === $shop->tenant_id
            && $device->shop_id === $shop->getKey()
            && $this->hasShopMembership($user, $shop)
            && $user->can('devices.view');
    }

    public function create(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('devices.create');
    }

    public function update(User $user, Device $device, Shop $shop): bool
    {
        return $device->tenant_id === $shop->tenant_id
            && $device->shop_id === $shop->getKey()
            && $this->hasShopMembership($user, $shop)
            && $user->can('devices.update');
    }

    public function transferInventory(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('inventory.adjust');
    }

    public function viewInventory(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('devices.view');
    }

    public function adjustStatus(User $user, Device $device, Shop $shop): bool
    {
        return $device->tenant_id === $shop->tenant_id
            && $device->shop_id === $shop->getKey()
            && $this->hasShopMembership($user, $shop)
            && $user->can('inventory.adjust');
    }

    private function hasShopMembership(User $user, Shop $shop): bool
    {
        return $user->shops()
            ->whereKey($shop->getKey())
            ->wherePivot('is_active', true)
            ->exists();
    }
}
