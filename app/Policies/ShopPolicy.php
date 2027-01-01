<?php

namespace App\Policies;

use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;

class ShopPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user, Tenant $tenant): bool
    {
        return $user->tenants()->whereKey($tenant->getKey())->exists();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Shop $shop): bool
    {
        return $user->shops()
            ->whereKey($shop->getKey())
            ->where('shops.tenant_id', $shop->tenant_id)
            ->wherePivot('is_active', true)
            ->exists()
            && $user->can('shops.view');
    }

    public function viewCatalog(User $user, Shop $shop): bool
    {
        return $this->view($user, $shop) && $user->can('catalog.view');
    }

    public function createCatalog(User $user, Shop $shop): bool
    {
        return $this->view($user, $shop) && $user->can('catalog.create');
    }

    public function updateCatalog(User $user, Shop $shop): bool
    {
        return $this->view($user, $shop) && $user->can('catalog.update');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user, Tenant $tenant): bool
    {
        return $user->tenants()
            ->whereKey($tenant->getKey())
            ->wherePivotIn('role', ['owner', 'manager'])
            ->exists();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Shop $shop): bool
    {
        return $this->view($user, $shop)
            && $user->hasAnyRole(['owner', 'manager'])
            && $user->can('shops.manage');
    }

    public function manageTeam(User $user, Shop $shop): bool
    {
        return $this->view($user, $shop) && $user->can('team.manage');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Shop $shop): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Shop $shop): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Shop $shop): bool
    {
        return false;
    }
}
