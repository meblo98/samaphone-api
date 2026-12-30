<?php

use App\Actions\CreateShop;
use App\Models\Device;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop, variant: ProductVariant} */
function deviceOwnerContext(): array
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

test('registering a device stores one or two IMEIs and a product snapshot', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = deviceOwnerContext();
    Sanctum::actingAs($user);

    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/devices', [
            'product_variant_id' => $variant->public_id,
            'condition' => 'new',
            'purchase_cost' => 250000,
            'imeis' => ['567890123456781', '567890123456799'],
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'in_stock')
        ->assertJsonPath('data.purchase_cost', 250000)
        ->assertJsonPath('data.product_variant.product_model.brand.name', 'Apple')
        ->assertJsonCount(2, 'data.imeis');

    $device = Device::query()->firstOrFail();
    $this->assertDatabaseHas('devices', [
        'id' => $device->getKey(),
        'tenant_id' => $tenant->getKey(),
        'shop_id' => $shop->getKey(),
        'status' => 'in_stock',
    ]);
    $this->assertDatabaseCount('device_identifiers', 2);
    $this->assertDatabaseHas('inventory_movements', [
        'tenant_id' => $tenant->getKey(),
        'device_id' => $device->getKey(),
        'shop_id' => $shop->getKey(),
        'to_shop_id' => $shop->getKey(),
        'movement_type' => 'initial_stock',
        'actor_user_id' => $user->getKey(),
    ]);
});

test('IMEIs are unique within a tenant but can exist in separate tenants', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = deviceOwnerContext();
    Sanctum::actingAs($user);
    $payload = [
        'product_variant_id' => $variant->public_id,
        'condition' => 'good',
        'purchase_cost' => 150000,
        'imeis' => ['567890123456781'],
    ];

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/devices', $payload)
        ->assertCreated();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/devices', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['imeis.0']);

    ['user' => $otherUser, 'tenant' => $otherTenant, 'shop' => $otherShop, 'variant' => $otherVariant] = deviceOwnerContext();
    Sanctum::actingAs($otherUser);
    $payload['product_variant_id'] = $otherVariant->public_id;

    $this->withHeader('X-Tenant-ID', $otherTenant->public_id)
        ->postJson('/api/v1/shops/'.$otherShop->public_id.'/devices', $payload)
        ->assertCreated();
});

test('replacing IMEIs retains released values in device history', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = deviceOwnerContext();
    Sanctum::actingAs($user);

    $created = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/devices', [
            'product_variant_id' => $variant->public_id,
            'condition' => 'good',
            'purchase_cost' => 120000,
            'imeis' => ['567890123456781', '567890123456799'],
        ])
        ->assertCreated();
    $deviceId = $created->json('data.id');

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson('/api/v1/shops/'.$shop->public_id.'/devices/'.$deviceId.'/identifiers', [
            'imeis' => ['567890123456781', '567890123456807'],
        ])
        ->assertOk()
        ->assertJsonCount(3, 'data.imeis');

    $history = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/devices/'.$deviceId.'/history')
        ->assertOk()
        ->assertJsonCount(3, 'data');

    expect($history->json('data.1.released_at'))->not->toBeNull();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson('/api/v1/shops/'.$shop->public_id.'/devices/'.$deviceId.'/identifiers', [
            'imeis' => ['490154203237517'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['imeis.0']);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson('/api/v1/shops/'.$shop->public_id.'/devices/'.$deviceId.'/identifiers', [
            'imeis' => ['567890123456799'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['imeis.0']);
});

test('inventory search matches exact IMEI and status filters', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = deviceOwnerContext();
    Sanctum::actingAs($user);
    $created = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/devices', [
            'product_variant_id' => $variant->public_id,
            'condition' => 'excellent',
            'purchase_cost' => 310000,
            'imeis' => ['567890123456781'],
        ])
        ->assertCreated();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/devices?imei=567890123456781&status=in_stock')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $created->json('data.id'));

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/devices?imei=490154203237517')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['imei']);
});

test('sellers can inspect devices but cannot register or update one', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = deviceOwnerContext();
    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $user->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    Sanctum::actingAs($user);
    $device = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/devices', [
            'product_variant_id' => $variant->public_id,
            'condition' => 'new',
            'purchase_cost' => 300000,
            'imeis' => ['567890123456781'],
        ])
        ->assertCreated()
        ->json('data.id');
    Sanctum::actingAs($seller);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/devices/'.$device)
        ->assertOk();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson('/api/v1/shops/'.$shop->public_id.'/devices/'.$device, ['condition' => 'damaged'])
        ->assertForbidden();
});

test('invalid IMEI strings and foreign product variants are rejected', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = deviceOwnerContext();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/devices', [
            'product_variant_id' => $variant->public_id,
            'condition' => 'new',
            'purchase_cost' => 100000,
            'imeis' => ['123'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['imeis.0']);

    ['variant' => $foreignVariant] = deviceOwnerContext();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/devices', [
            'product_variant_id' => $foreignVariant->public_id,
            'condition' => 'new',
            'purchase_cost' => 100000,
            'imeis' => ['490154203237518'],
        ])
        ->assertNotFound();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/devices', [
            'product_variant_id' => $variant->public_id,
            'condition' => 'new',
            'purchase_cost' => 100000,
            'imeis' => ['490154203237517'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['imeis.0']);
});
