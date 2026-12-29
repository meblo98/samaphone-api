<?php

use App\Actions\CreateShop;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop} */
function supplierOwnerWithShop(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop];
}

test('supplier records are shared across tenant shops and can be searched and deactivated', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = supplierOwnerWithShop();
    Sanctum::actingAs($user);

    $created = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/suppliers', [
            'name' => 'Dakar Télécom',
            'contact_name' => 'Mamadou Ba',
            'phone' => '+221 77 000 00 00',
            'email' => 'ACHAT@EXAMPLE.COM',
            'address' => 'Dakar',
        ]);

    $created->assertCreated()
        ->assertJsonPath('data.email', 'achat@example.com')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonMissingPath('data.tenant_id');

    $supplierId = $created->json('data.id');
    expect($supplierId)->toBeString();
    $secondShop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Médina']);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$secondShop->public_id.'/suppliers?q=Télécom')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $supplierId);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson('/api/v1/shops/'.$secondShop->public_id.'/suppliers/'.$supplierId, [
            'contact_name' => 'Mariam Ba',
            'is_active' => false,
        ])
        ->assertOk()
        ->assertJsonPath('data.contact_name', 'Mariam Ba')
        ->assertJsonPath('data.is_active', false);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/suppliers?is_active=0')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $supplierId);
});

test('a supplier in a different tenant is not visible', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = supplierOwnerWithShop();
    $foreignSupplier = Supplier::factory()->create();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/suppliers/'.$foreignSupplier->public_id)
        ->assertNotFound();
});

test('supplier creation ignores tenant ids sent by the client', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = supplierOwnerWithShop();
    $foreignTenant = Tenant::factory()->create();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/suppliers', [
            'name' => 'Fournisseur local',
            'tenant_id' => $foreignTenant->getKey(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.is_active', true);

    $this->assertDatabaseHas('suppliers', [
        'name' => 'Fournisseur local',
        'tenant_id' => $tenant->getKey(),
    ]);
});

test('inventory managers can create suppliers but cannot update them', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'member']);
    $shop = $tenant->shops()->create(['name' => 'Boutique Médina']);
    $shop->users()->attach($user->getKey(), ['is_active' => true, 'invited_by' => $user->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $user, 'inventory-manager');
    $supplier = $tenant->suppliers()->create(['name' => 'Grossiste Dakar']);
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/suppliers', ['name' => 'Nouveau grossiste'])
        ->assertCreated();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson('/api/v1/shops/'.$shop->public_id.'/suppliers/'.$supplier->public_id, ['name' => 'Renommé'])
        ->assertForbidden();
});

test('cashiers cannot view supplier records', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'member']);
    $shop = $tenant->shops()->create(['name' => 'Boutique Médina']);
    $shop->users()->attach($user->getKey(), ['is_active' => true, 'invited_by' => $user->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $user, 'cashier');
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/suppliers')
        ->assertForbidden();
});

test('supplier creation validates name and email fields', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = supplierOwnerWithShop();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/suppliers', [
            'name' => 'X',
            'email' => 'not-an-email',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'email']);

    $this->assertDatabaseCount('suppliers', 0);
});
