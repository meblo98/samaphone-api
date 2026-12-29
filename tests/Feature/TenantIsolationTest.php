<?php

use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

function attachTenantRole(User $user, Tenant $tenant, string $role): void
{
    $tenant->users()->attach($user->getKey(), [
        'role' => $role,
        'joined_at' => now(),
    ]);
}

test('shop listing requires an authenticated user', function () {
    $this->getJson('/api/v1/shops')
        ->assertUnauthorized();
});

test('tenant-scoped shop listing rejects a missing tenant selector', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/shops')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Sélectionnez une entreprise valide.');
});

test('tenant-scoped shop listing hides a tenant the user does not belong to', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();

    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops')
        ->assertNotFound()
        ->assertJsonPath('message', 'Entreprise introuvable.');
});

test('shop listing returns only active memberships from the resolved tenant', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    attachTenantRole($user, $tenant, 'owner');
    attachTenantRole($otherUser, $otherTenant, 'owner');

    $shop = $tenant->shops()->create(['name' => 'Plateau', 'currency' => 'XOF']);
    $otherShop = $otherTenant->shops()->create(['name' => 'Almadies', 'currency' => 'XOF']);
    $shop->users()->attach($user->getKey(), ['is_active' => true, 'invited_by' => $user->getKey()]);
    $otherShop->users()->attach($otherUser->getKey(), ['is_active' => true, 'invited_by' => $otherUser->getKey()]);

    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $shop->public_id);
});

test('manager creates a shop with shop-scoped permissions atomically', function () {
    $manager = User::factory()->create();
    $tenant = Tenant::factory()->create();
    attachTenantRole($manager, $tenant, 'manager');

    Sanctum::actingAs($manager);

    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops', [
            'name' => 'Boutique Plateau',
            'address' => 'Dakar',
            'timezone' => 'Africa/Dakar',
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Boutique Plateau')
        ->assertJsonPath('data.currency', 'XOF');

    $shop = Shop::query()->where('name', 'Boutique Plateau')->firstOrFail();
    $this->assertDatabaseHas('shop_user', [
        'shop_id' => $shop->getKey(),
        'user_id' => $manager->getKey(),
        'is_active' => true,
    ]);

    setPermissionsTeamId($shop->getKey());
    expect($manager->fresh()->hasRole('manager'))->toBeTrue()
        ->and($manager->fresh()->can('sales.retail.create'))->toBeTrue()
        ->and($manager->fresh()->can('team.manage'))->toBeFalse();
});

test('tenant member without shop management permission cannot create a shop', function () {
    $member = User::factory()->create();
    $tenant = Tenant::factory()->create();
    attachTenantRole($member, $tenant, 'member');

    Sanctum::actingAs($member);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops', ['name' => 'Non autorisée'])
        ->assertForbidden();

    $this->assertDatabaseCount('shops', 0);
});

test('shop lookup hides a shop from another tenant', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    attachTenantRole($user, $tenant, 'owner');
    $otherShop = $otherTenant->shops()->create(['name' => 'Privée', 'currency' => 'XOF']);

    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$otherShop->public_id)
        ->assertNotFound();
});

test('shop lookup forbids a tenant member without a role in that shop', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    attachTenantRole($user, $tenant, 'owner');
    $managedShop = $tenant->shops()->create(['name' => 'Autorisée', 'currency' => 'XOF']);
    $unassignedShop = $tenant->shops()->create(['name' => 'Sans rôle', 'currency' => 'XOF']);
    $managedShop->users()->attach($user->getKey(), ['is_active' => true, 'invited_by' => $user->getKey()]);
    $unassignedShop->users()->attach($user->getKey(), ['is_active' => true, 'invited_by' => $user->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($managedShop, $user, 'owner');

    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$unassignedShop->public_id)
        ->assertForbidden();
});
