<?php

use App\Actions\AdjustInventoryStatus;
use App\Actions\CreateShop;
use App\Actions\RegisterDevice;
use App\Models\Device;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop, variant: ProductVariant} */
function wholesaleOwnerContext(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);
    $brand = $tenant->brands()->create(['name' => 'Apple']);
    $product = $brand->productModels()->make(['name' => 'iPhone 14']);
    $product->tenant()->associate($tenant);
    $product->save();
    $variant = $product->variants()->make([
        'name' => '128 Go Bleu',
        'storage_gb' => 128,
        'color' => 'Bleu',
        'wholesale_price' => 120000,
    ]);
    $variant->tenant()->associate($tenant);
    $variant->save();

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant];
}

function addWholesaleDevice(User $user, Tenant $tenant, Shop $shop, ProductVariant $variant, string $imei, int $cost = 100000): Device
{
    return app(RegisterDevice::class)->handle($tenant, $shop, $user, $variant, [
        'condition' => 'good',
        'purchase_cost' => $cost,
        'imeis' => [$imei],
    ]);
}

/** @param list<array{device_id: string, selling_price: int, discount_amount?: int}> $items
 * @return array<string, mixed>
 */
function wholesalePayload(string $customerId, array $items): array
{
    return ['customer_id' => $customerId, 'items' => $items];
}

test('wholesale sale confirms every selected device and records per-device prices and discounts', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = wholesaleOwnerContext();
    $first = addWholesaleDevice($user, $tenant, $shop, $variant, '523456789012343', 100000);
    $second = addWholesaleDevice($user, $tenant, $shop, $variant, '523456789012350', 150000);
    $reseller = $tenant->customers()->create(['name' => 'Revendeur Sandaga', 'type' => 'reseller']);
    Sanctum::actingAs($user);
    $items = [
        ['device_id' => $first->public_id, 'selling_price' => 120000, 'discount_amount' => 5000],
        ['device_id' => $second->public_id, 'selling_price' => 180000],
    ];

    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'wholesale-sale-key-001')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/sales/wholesale', wholesalePayload($reseller->public_id, $items));

    $response->assertCreated()
        ->assertJsonPath('data.type', 'wholesale_sale')
        ->assertJsonPath('data.customer.id', $reseller->public_id)
        ->assertJsonPath('data.subtotal_amount', 300000)
        ->assertJsonPath('data.discount_amount', 5000)
        ->assertJsonPath('data.total_amount', 295000)
        ->assertJsonCount(2, 'data.items')
        ->assertJsonPath('data.items.0.gross_margin', 15000)
        ->assertJsonPath('data.items.1.gross_margin', 30000);

    $transaction = Transaction::query()->firstOrFail();
    expect($first->fresh()->status)->toBe('sold')
        ->and($second->fresh()->status)->toBe('sold');
    $this->assertDatabaseCount('transaction_items', 2);
    $this->assertDatabaseCount('inventory_movements', 4);
    $this->assertDatabaseHas('inventory_movements', [
        'transaction_id' => $transaction->getKey(),
        'movement_type' => 'wholesale_sale',
    ]);
});

test('a wholesale basket is all-or-nothing when one physical device is unavailable', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = wholesaleOwnerContext();
    $available = addWholesaleDevice($user, $tenant, $shop, $variant, '523456789012343');
    $inspection = addWholesaleDevice($user, $tenant, $shop, $variant, '523456789012350');
    app(AdjustInventoryStatus::class)->handle($inspection, $shop, $user, 'inspection', 'Contrôle demandé');
    $reseller = $tenant->customers()->create(['name' => 'Revendeur Médina', 'type' => 'reseller']);
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'wholesale-sale-key-002')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/sales/wholesale', wholesalePayload($reseller->public_id, [
            ['device_id' => $available->public_id, 'selling_price' => 110000],
            ['device_id' => $inspection->public_id, 'selling_price' => 110000],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items']);

    expect($available->fresh()->status)->toBe('in_stock')
        ->and($inspection->fresh()->status)->toBe('inspection');
    $this->assertDatabaseCount('transactions', 0);
    $this->assertDatabaseCount('transaction_items', 0);
});

test('wholesale sales require a reseller from the same tenant', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = wholesaleOwnerContext();
    $device = addWholesaleDevice($user, $tenant, $shop, $variant, '523456789012343');
    $individual = $tenant->customers()->create(['name' => 'Client particulier', 'type' => 'individual']);
    ['tenant' => $foreignTenant] = wholesaleOwnerContext();
    $foreignReseller = $foreignTenant->customers()->create(['name' => 'Revendeur étranger', 'type' => 'reseller']);
    Sanctum::actingAs($user);
    $url = '/api/v1/shops/'.$shop->public_id.'/sales/wholesale';
    $payload = wholesalePayload($individual->public_id, [['device_id' => $device->public_id, 'selling_price' => 120000]]);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'wholesale-sale-key-003')
        ->postJson($url, $payload)
        ->assertNotFound();
    $payload['customer_id'] = $foreignReseller->public_id;
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'wholesale-sale-key-004')
        ->postJson($url, $payload)
        ->assertNotFound();

    $this->assertDatabaseCount('transactions', 0);
});

test('seller can create a wholesale sale but only managers can apply a discount', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = wholesaleOwnerContext();
    $device = addWholesaleDevice($owner, $tenant, $shop, $variant, '523456789012343');
    $reseller = $tenant->customers()->create(['name' => 'Revendeur Parcelles', 'type' => 'reseller']);
    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    Sanctum::actingAs($seller);
    $url = '/api/v1/shops/'.$shop->public_id.'/sales/wholesale';

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'wholesale-sale-key-005')
        ->postJson($url, wholesalePayload($reseller->public_id, [
            ['device_id' => $device->public_id, 'selling_price' => 120000],
        ]))
        ->assertCreated();
});

test('sellers cannot submit a discounted wholesale price', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = wholesaleOwnerContext();
    $device = addWholesaleDevice($owner, $tenant, $shop, $variant, '523456789012343');
    $reseller = $tenant->customers()->create(['name' => 'Revendeur Pikine', 'type' => 'reseller']);
    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    Sanctum::actingAs($seller);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'wholesale-sale-key-006')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/sales/wholesale', wholesalePayload($reseller->public_id, [
            ['device_id' => $device->public_id, 'selling_price' => 120000, 'discount_amount' => 10000],
        ]))
        ->assertForbidden();

    $this->assertDatabaseCount('transactions', 0);
});
