<?php

use App\Actions\CreateShop;
use App\Actions\RegisterDevice;
use App\Models\Device;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop, variant: ProductVariant} */
function inventoryOwnerContext(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);
    $brand = $tenant->brands()->create(['name' => 'Apple']);
    $product = $brand->productModels()->make(['name' => 'iPhone 16']);
    $product->tenant()->associate($tenant);
    $product->save();
    $variant = $product->variants()->make(['name' => '128 Go Noir', 'storage_gb' => 128, 'color' => 'Noir']);
    $variant->tenant()->associate($tenant);
    $variant->save();

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant];
}

function addInventoryDevice(User $user, Tenant $tenant, Shop $shop, ProductVariant $variant, string $imei): Device
{
    return app(RegisterDevice::class)->handle($tenant, $shop, $user, $variant, [
        'condition' => 'good',
        'purchase_cost' => 200000,
        'imeis' => [$imei],
    ]);
}

test('inventory summary groups devices by variant and status', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = inventoryOwnerContext();
    addInventoryDevice($user, $tenant, $shop, $variant, '567890123456781');
    addInventoryDevice($user, $tenant, $shop, $variant, '567890123456799');
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/inventory')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.total', 2)
        ->assertJsonPath('data.0.by_status.in_stock', 2)
        ->assertJsonPath('data.0.product_variant.id', $variant->public_id);
});

test('inventory transfer changes the device shop and records an immutable movement', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $source, 'variant' => $variant] = inventoryOwnerContext();
    $destination = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Médina']);
    $device = addInventoryDevice($user, $tenant, $source, $variant, '567890123456781');
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$source->public_id.'/inventory/transfers', [
            'destination_shop_id' => $destination->public_id,
            'device_ids' => [$device->public_id],
        ])
        ->assertOk()
        ->assertJsonPath('data.0.id', $device->public_id);

    expect($device->fresh()->shop_id)->toBe($destination->getKey());
    $this->assertDatabaseHas('inventory_movements', [
        'device_id' => $device->getKey(),
        'movement_type' => 'transfer',
        'from_shop_id' => $source->getKey(),
        'to_shop_id' => $destination->getKey(),
        'from_status' => 'in_stock',
        'to_status' => 'in_stock',
    ]);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$destination->public_id.'/inventory/movements?movement_type=transfer')
        ->assertOk()
        ->assertJsonPath('data.0.to_shop_id', $destination->public_id);
});

test('a transfer to another tenant or an unavailable device is rejected without partial movement', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $source, 'variant' => $variant] = inventoryOwnerContext();
    $device = addInventoryDevice($user, $tenant, $source, $variant, '567890123456781');
    $availableDevice = addInventoryDevice($user, $tenant, $source, $variant, '567890123456799');
    ['shop' => $foreignShop] = inventoryOwnerContext();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$source->public_id.'/inventory/transfers', [
            'destination_shop_id' => $foreignShop->public_id,
            'device_ids' => [$device->public_id],
        ])
        ->assertNotFound();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$source->public_id.'/inventory/adjustments', [
            'device_id' => $device->public_id,
            'target_status' => 'inspection',
            'reason' => 'Contrôle à effectuer',
        ])
        ->assertCreated();
    $destination = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Médina']);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$source->public_id.'/inventory/transfers', [
            'destination_shop_id' => $destination->public_id,
            'device_ids' => [$device->public_id, $availableDevice->public_id],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['device_ids']);

    expect($device->fresh()->shop_id)->toBe($source->getKey())
        ->and($device->fresh()->status)->toBe('inspection')
        ->and($availableDevice->fresh()->shop_id)->toBe($source->getKey());
    $this->assertDatabaseCount('inventory_movements', 3);
});

test('status adjustments allow only inspection transitions and record a reason', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = inventoryOwnerContext();
    $device = addInventoryDevice($user, $tenant, $shop, $variant, '567890123456781');
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/inventory/adjustments', [
            'device_id' => $device->public_id,
            'target_status' => 'inspection',
            'reason' => 'Contrôle à effectuer',
        ])
        ->assertCreated()
        ->assertJsonPath('data.from_status', 'in_stock')
        ->assertJsonPath('data.to_status', 'inspection')
        ->assertJsonPath('data.reason', 'Contrôle à effectuer');

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/inventory/adjustments', [
            'device_id' => $device->public_id,
            'target_status' => 'in_stock',
            'reason' => 'Inspection terminée',
        ])
        ->assertCreated()
        ->assertJsonPath('data.to_status', 'in_stock');

    $this->assertDatabaseHas('inventory_movements', [
        'device_id' => $device->getKey(),
        'movement_type' => 'status_adjustment',
        'reason' => 'Inspection terminée',
    ]);
});

test('inventory actions require the adjust permission', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = inventoryOwnerContext();
    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    $device = addInventoryDevice($owner, $tenant, $shop, $variant, '567890123456781');
    Sanctum::actingAs($seller);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/inventory')
        ->assertOk();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/inventory/adjustments', [
            'device_id' => $device->public_id,
            'target_status' => 'inspection',
            'reason' => 'Contrôle à effectuer',
        ])
        ->assertForbidden();
});
