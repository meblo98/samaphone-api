<?php

use App\Actions\CreateShop;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop} */
function customerOwnerWithShop(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop];
}

test('customer CRUD is shared across shops in one tenant and filters inactive records', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = customerOwnerWithShop();
    Sanctum::actingAs($user);

    $created = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/customers', [
            'name' => 'Awa Ndiaye',
            'type' => 'reseller',
            'phone' => '+221 77 000 00 00',
            'email' => 'awa@example.com',
            'address' => 'Dakar',
        ]);

    $created->assertCreated()
        ->assertJsonPath('data.name', 'Awa Ndiaye')
        ->assertJsonPath('data.type', 'reseller')
        ->assertJsonMissingPath('data.tenant_id');

    $customerId = $created->json('data.id');
    expect($customerId)->toBeString();

    $secondShop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Médina']);
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$secondShop->public_id.'/customers/'.$customerId)
        ->assertOk()
        ->assertJsonPath('data.email', 'awa@example.com');

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson('/api/v1/shops/'.$secondShop->public_id.'/customers/'.$customerId, [
            'phone' => '+221 76 111 11 11',
            'is_active' => false,
        ])
        ->assertOk()
        ->assertJsonPath('data.phone', '+221 76 111 11 11')
        ->assertJsonPath('data.is_active', false);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/customers?is_active=0')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $customerId);
});

test('customer listing searches within the selected tenant and applies type filters', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = customerOwnerWithShop();
    Sanctum::actingAs($user);

    $matching = $tenant->customers()->create([
        'name' => 'Moussa Revendeur',
        'type' => 'reseller',
        'phone' => '+221 77 222 22 22',
    ]);
    $tenant->customers()->create(['name' => 'Fatou Diop', 'type' => 'individual']);
    $foreignTenant = Tenant::factory()->create();
    $foreignTenant->customers()->create(['name' => 'Moussa Revendeur', 'type' => 'reseller']);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/customers?q=Moussa&type=reseller')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $matching->public_id);
});

test('a customer from a different tenant is hidden behind a not found response', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = customerOwnerWithShop();
    $foreignCustomer = Customer::factory()->create();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/customers/'.$foreignCustomer->public_id)
        ->assertNotFound();
});

test('the tenant id in a request body cannot move a customer into another tenant', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = customerOwnerWithShop();
    $foreignTenant = Tenant::factory()->create();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/customers', [
            'name' => 'Ndeye Fall',
            'tenant_id' => $foreignTenant->getKey(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.type', 'individual')
        ->assertJsonPath('data.is_active', true);

    $this->assertDatabaseHas('customers', [
        'name' => 'Ndeye Fall',
        'tenant_id' => $tenant->getKey(),
    ]);
});

test('a cashier can read customers but cannot create or update them', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'member']);
    $shop = $tenant->shops()->create(['name' => 'Boutique Médina']);
    $shop->users()->attach($user->getKey(), ['is_active' => true, 'invited_by' => $user->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $user, 'cashier');
    $customer = $tenant->customers()->create(['name' => 'Aminata Sow']);
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/customers')
        ->assertOk();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/customers', ['name' => 'Nouveau Client'])
        ->assertForbidden();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson('/api/v1/shops/'.$shop->public_id.'/customers/'.$customer->public_id, ['name' => 'Nouveau Nom'])
        ->assertForbidden();
});

test('customer creation validates contact fields and never persists invalid input', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = customerOwnerWithShop();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/customers', [
            'name' => 'Awa Ndiaye',
            'type' => 'wholesale',
            'email' => 'not-an-email',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['type', 'email']);

    $this->assertDatabaseCount('customers', 0);
});
