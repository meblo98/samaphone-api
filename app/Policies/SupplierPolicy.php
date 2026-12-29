<?php

namespace App\Policies;

use App\Models\Shop;
use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy
{
    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('suppliers.view');
    }

    public function view(User $user, Supplier $supplier, Shop $shop): bool
    {
        return $supplier->tenant_id === $shop->tenant_id
            && $this->hasShopMembership($user, $shop)
            && $user->can('suppliers.view');
    }

    public function create(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('suppliers.create');
    }

    public function update(User $user, Supplier $supplier, Shop $shop): bool
    {
        return $supplier->tenant_id === $shop->tenant_id
            && $this->hasShopMembership($user, $shop)
            && $user->can('suppliers.update');
    }

    private function hasShopMembership(User $user, Shop $shop): bool
    {
        return $user->shops()
            ->whereKey($shop->getKey())
            ->wherePivot('is_active', true)
            ->exists();
    }
}
