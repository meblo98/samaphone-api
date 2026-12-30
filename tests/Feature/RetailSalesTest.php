<?php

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
function retailOwnerContext(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);
    $brand = $tenant->brands()->create(['name' => 'Samsung']);
    $product = $brand->productModels()->make(['name' => 'Galaxy S24']);
    $product->tenant()->associate($tenant);
    $product->save();
    $variant = $product->variants()->make(['name' => '256 Go Gris', 'storage_gb' => 256, 'color' => 'Gris']);
    $variant->tenant()->associate($tenant);
    $variant->save();

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant];
}

function addRetailDevice(User $user, Tenant $tenant, Shop $shop, ProductVariant $variant, string $imei = '512345678901232'): Device
{
    return app(RegisterDevice::class)->handle($tenant, $shop, $user, $variant, [
        'condition' => 'excellent',
        'purchase_cost' => 180000,
        'imeis' => [$imei],
    ]);
}

/** @return array{device_id: string, selling_price: int, customer_id?: string} */
function retailSalePayload(Device $device, ?string $customerId = null): array
{
    $payload = ['device_id' => $device->public_id, 'selling_price' => 250000];
    if ($customerId !== null) {
        $payload['customer_id'] = $customerId;
    }

    return $payload;
}

test('a retail sale atomically marks the device sold and records sale and margin snapshots', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = retailOwnerContext();
    $device = addRetailDevice($user, $tenant, $shop, $variant);
    $customer = $tenant->customers()->create(['name' => 'Awa Ndiaye', 'type' => 'individual']);
    Sanctum::actingAs($user);

    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'retail-sale-key-0001')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/sales/retail', retailSalePayload($device, $customer->public_id));

    $response->assertCreated()
        ->assertJsonPath('data.type', 'retail_sale')
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.total_amount', 250000)
        ->assertJsonPath('data.payment_status', 'unpaid')
        ->assertJsonPath('data.customer.id', $customer->public_id)
        ->assertJsonPath('data.items.0.direction', 'out')
        ->assertJsonPath('data.items.0.unit_amount', 250000)
        ->assertJsonPath('data.items.0.cost_snapshot', 180000)
        ->assertJsonPath('data.items.0.gross_margin', 70000);

    $transactionId = Transaction::query()->value('id');
    expect($device->fresh()->status)->toBe('sold');
    $this->assertDatabaseHas('inventory_movements', [
        'transaction_id' => $transactionId,
        'movement_type' => 'retail_sale',
        'device_id' => $device->getKey(),
        'from_status' => 'in_stock',
        'to_status' => 'sold',
        'from_shop_id' => $shop->getKey(),
    ]);
});

test('retail sale idempotency returns the original sale and a second sale cannot sell the same device', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = retailOwnerContext();
    $device = addRetailDevice($user, $tenant, $shop, $variant);
    $payload = retailSalePayload($device);
    $url = '/api/v1/shops/'.$shop->public_id.'/sales/retail';
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'retail-sale-key-0002')
        ->postJson($url, $payload)
        ->assertCreated();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'retail-sale-key-0002')
        ->postJson($url, $payload)
        ->assertOk();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'retail-sale-key-0003')
        ->postJson($url, $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['device_id']);

    $this->assertDatabaseCount('transactions', 1);
    $this->assertDatabaseCount('transaction_items', 1);
    expect($device->fresh()->status)->toBe('sold');
});

test('a retail sale cannot use a customer or device from another tenant', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = retailOwnerContext();
    $device = addRetailDevice($user, $tenant, $shop, $variant);
    ['user' => $foreignUser, 'tenant' => $foreignTenant, 'shop' => $foreignShop, 'variant' => $foreignVariant] = retailOwnerContext();
    $foreignDevice = addRetailDevice($foreignUser, $foreignTenant, $foreignShop, $foreignVariant, '512345678901240');
    $foreignCustomer = $foreignTenant->customers()->create(['name' => 'Client étranger', 'type' => 'individual']);
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'retail-sale-key-0004')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/sales/retail', retailSalePayload($device, $foreignCustomer->public_id))
        ->assertNotFound();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'retail-sale-key-0005')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/sales/retail', retailSalePayload($foreignDevice))
        ->assertNotFound();

    $this->assertDatabaseCount('transactions', 0);
});

test('sellers can create and view retail sales but sales remain scoped to their shop', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = retailOwnerContext();
    $device = addRetailDevice($owner, $tenant, $shop, $variant);
    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    Sanctum::actingAs($seller);

    $created = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'retail-sale-key-0006')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/sales/retail', retailSalePayload($device))
        ->assertCreated();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/sales/retail')
        ->assertOk()
        ->assertJsonCount(1, 'data');
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/sales/retail/'.$created->json('data.id'))
        ->assertOk();
});
