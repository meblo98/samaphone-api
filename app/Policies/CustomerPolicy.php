<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\Shop;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('customers.view');
    }

    public function view(User $user, Customer $customer, Shop $shop): bool
    {
        return $customer->tenant_id === $shop->tenant_id
            && $this->hasShopMembership($user, $shop)
            && $user->can('customers.view');
    }

    public function create(User $user, Shop $shop): bool
    {
        return $this->hasShopMembership($user, $shop) && $user->can('customers.create');
    }

    public function update(User $user, Customer $customer, Shop $shop): bool
    {
        return $customer->tenant_id === $shop->tenant_id
            && $this->hasShopMembership($user, $shop)
            && $user->can('customers.update');
    }

    private function hasShopMembership(User $user, Shop $shop): bool
    {
        return $user->shops()
            ->whereKey($shop->getKey())
            ->wherePivot('is_active', true)
            ->exists();
    }
}
