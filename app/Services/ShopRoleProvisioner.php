<?php

namespace App\Services;

use App\Models\Shop;
use App\Models\User;
use Spatie\Permission\Contracts\Permission as PermissionContract;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ShopRoleProvisioner
{
    /** @var array<string, list<string>> */
    private const ROLE_PERMISSIONS = [
        'owner' => [
            'shops.view', 'shops.manage', 'team.manage', 'catalog.view', 'catalog.create', 'catalog.update',
            'customers.view', 'customers.create', 'customers.update',
            'suppliers.view', 'suppliers.create', 'suppliers.update', 'devices.view', 'devices.create',
            'devices.update', 'inventory.adjust', 'purchases.create', 'sales.retail.create',
            'sales.wholesale.create', 'exchanges.create', 'payments.view', 'payments.create',
            'payments.refund', 'receivables.view', 'receivables.collect', 'transactions.view',
            'transactions.cancel', 'sales.discount', 'audit.view', 'dashboard.view',
        ],
        'manager' => [
            'shops.view', 'shops.manage', 'catalog.view', 'catalog.create', 'catalog.update', 'customers.view',
            'customers.create', 'customers.update', 'suppliers.view',
            'suppliers.create', 'suppliers.update', 'devices.view', 'devices.create', 'devices.update',
            'inventory.adjust', 'purchases.create', 'sales.retail.create', 'sales.wholesale.create',
            'exchanges.create', 'payments.view', 'payments.create', 'payments.refund', 'receivables.view',
            'receivables.collect', 'transactions.view', 'transactions.cancel', 'sales.discount', 'dashboard.view',
        ],
        'seller' => [
            'shops.view', 'catalog.view', 'customers.view', 'customers.create', 'devices.view', 'sales.retail.create',
            'sales.wholesale.create', 'exchanges.create', 'transactions.view', 'dashboard.view',
        ],
        'cashier' => [
            'shops.view', 'catalog.view', 'customers.view', 'devices.view', 'sales.retail.create', 'payments.view',
            'payments.create', 'receivables.view', 'receivables.collect', 'transactions.view',
        ],
        'inventory-manager' => [
            'shops.view', 'catalog.view', 'catalog.create', 'catalog.update', 'suppliers.view', 'suppliers.create',
            'devices.view', 'devices.create', 'devices.update',
            'inventory.adjust', 'purchases.create', 'transactions.view', 'dashboard.view',
        ],
    ];

    /**
     * Provision shop-specific roles and attach the creator's least-privilege role.
     */
    public function initializeShop(Shop $shop, User $creator, string $creatorRole): void
    {
        setPermissionsTeamId($shop->getKey());

        /** @var array<string, PermissionContract> $permissions */
        $permissions = [];
        foreach (self::ROLE_PERMISSIONS as $rolePermissions) {
            foreach ($rolePermissions as $permissionName) {
                $permissions[$permissionName] = Permission::findOrCreate($permissionName, 'web');
            }
        }

        foreach (self::ROLE_PERMISSIONS as $roleName => $rolePermissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions(array_map(
                static fn (string $permissionName): PermissionContract => $permissions[$permissionName],
                $rolePermissions,
            ));
        }

        $creator->unsetRelation('roles')->unsetRelation('permissions');
        $creator->assignRole($creatorRole);
    }
}
