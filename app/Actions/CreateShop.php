<?php

namespace App\Actions;

use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class CreateShop
{
    public function __construct(private ShopRoleProvisioner $roleProvisioner) {}

    /**
     * @param  array{name: string, address?: ?string, timezone?: string}  $attributes
     */
    public function handle(Tenant $tenant, User $creator, array $attributes): Shop
    {
        return DB::transaction(function () use ($tenant, $creator, $attributes): Shop {
            $membership = $tenant->users()->whereKey($creator->getKey());
            $tenantRole = $membership->value('tenant_user.role');

            if (! is_string($tenantRole) || ! in_array($tenantRole, ['owner', 'manager'], true)) {
                throw new AuthorizationException('Vous ne pouvez pas créer une boutique dans cette entreprise.');
            }

            $shop = $tenant->shops()->create([
                'name' => $attributes['name'],
                'address' => $attributes['address'] ?? null,
                'timezone' => $attributes['timezone'] ?? 'Africa/Dakar',
                'currency' => 'XOF',
            ]);

            $shop->users()->attach($creator->getKey(), [
                'invited_by' => $creator->getKey(),
                'is_active' => true,
            ]);

            $shopRole = $tenantRole === 'owner' ? 'owner' : 'manager';
            $this->roleProvisioner->initializeShop($shop, $creator, $shopRole);

            return $shop;
        });
    }
}
