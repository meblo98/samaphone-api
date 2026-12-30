<?php

use App\Actions\AdjustInventoryStatus;
use App\Actions\CreateRetailSale;
use App\Actions\CreateShop;
use App\Actions\RegisterDevice;
use App\Models\Device;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\IdempotencyService;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop, variant: ProductVariant} */
function exchangeOwnerContext(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);
    $brand = $tenant->brands()->create(['name' => 'Apple']);
    $product = $brand->productModels()->make(['name' => 'iPhone 15']);
    $product->tenant()->associate($tenant);
    $product->save();
    $variant = $product->variants()->make([
        'name' => '128 Go Noir',
        'storage_gb' => 128,
        'color' => 'Noir',
        'wholesale_price' => 180000,
    ]);
    $variant->tenant()->associate($tenant);
    $variant->save();

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant];
}

function addExchangeDevice(User $user, Tenant $tenant, Shop $shop, ProductVariant $variant, string $imei, int $cost = 160000): Device
{
    return app(RegisterDevice::class)->handle($tenant, $shop, $user, $variant, [
        'condition' => 'good',
        'purchase_cost' => $cost,
        'imeis' => [$imei],
    ]);
}

/** @param list<array{product_variant_id: string, condition: string, acquisition_value: int, imeis: list<string>}> $incoming
 * @param  list<array{device_id: string, selling_price: int}>  $outgoing
 * @return array<string, mixed>
 */
function exchangePayload(string $customerId, array $incoming, array $outgoing): array
{
    return [
        'customer_id' => $customerId,
        'incoming_items' => $incoming,
        'outgoing_items' => $outgoing,
    ];
}

test('exchange collects the customer balance and receives phones into stock or inspection', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = exchangeOwnerContext();
    $outgoing = addExchangeDevice($user, $tenant, $shop, $variant, '545678901234505', 180000);
    $customer = $tenant->customers()->create(['name' => 'Client Sama', 'type' => 'individual']);
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-test-key-0001')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/exchanges', exchangePayload($customer->public_id, [[
            'product_variant_id' => $variant->public_id,
            'condition' => 'fair',
            'acquisition_value' => 150000,
            'imeis' => ['545678901234513', '545678901234521'],
        ]], [[
            'device_id' => $outgoing->public_id,
            'selling_price' => 250000,
        ]]))
        ->assertCreated()
        ->assertJsonPath('data.type', 'exchange')
        ->assertJsonPath('data.incoming_amount', 150000)
        ->assertJsonPath('data.outgoing_amount', 250000)
        ->assertJsonPath('data.balance_direction', 'customer_owes')
        ->assertJsonPath('data.total_amount', 100000)
        ->assertJsonCount(2, 'data.items');

    $transaction = Transaction::query()->firstOrFail();
    $receivedDevice = $tenant->devices()->whereHas('identifiers', fn ($query) => $query->where('identifier_value', '545678901234513'))->firstOrFail();
    expect($outgoing->fresh()->status)->toBe('sold')
        ->and($receivedDevice->status)->toBe('inspection')
        ->and($receivedDevice->purchase_cost)->toBe(150000);
    $this->assertDatabaseHas('receivables', [
        'transaction_id' => $transaction->getKey(),
        'original_amount' => 100000,
        'outstanding_amount' => 100000,
        'status' => 'open',
    ]);
    $this->assertDatabaseHas('inventory_movements', ['transaction_id' => $transaction->getKey(), 'movement_type' => 'exchange_in']);
    $this->assertDatabaseHas('inventory_movements', ['transaction_id' => $transaction->getKey(), 'movement_type' => 'exchange_out']);
});

test('an exchange rejects an incoming IMEI with an invalid checksum', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = exchangeOwnerContext();
    $customer = $tenant->customers()->create(['name' => 'Client Sama', 'type' => 'individual']);
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-invalid-imei-0001')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/exchanges', exchangePayload($customer->public_id, [[
            'product_variant_id' => $variant->public_id,
            'condition' => 'fair',
            'acquisition_value' => 150000,
            'imeis' => ['490154203237517'],
        ]], []))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['incoming_items.0.imeis.0']);

    $this->assertDatabaseCount('transactions', 0);
    $this->assertDatabaseCount('devices', 0);
});

test('exchange pays the customer when the phones received are worth more', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = exchangeOwnerContext();
    $outgoing = addExchangeDevice($user, $tenant, $shop, $variant, '545678901234539');
    $customer = $tenant->customers()->create(['name' => 'Client Médina', 'type' => 'individual']);
    Sanctum::actingAs($user);
    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-test-key-0002')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/exchanges', exchangePayload($customer->public_id, [[
            'product_variant_id' => $variant->public_id,
            'condition' => 'good',
            'acquisition_value' => 220000,
            'imeis' => ['545678901234547'],
        ]], [['device_id' => $outgoing->public_id, 'selling_price' => 150000]]))
        ->assertCreated()
        ->assertJsonPath('data.balance_direction', 'shop_owes')
        ->assertJsonPath('data.total_amount', 70000);
    $transactionId = $response->json('data.id');
    $transaction = Transaction::query()->where('public_id', $transactionId)->firstOrFail();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-test-key-0003')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/transactions/'.$transaction->public_id.'/payments', [
            'amount' => 70000,
            'method' => 'wave',
        ])
        ->assertCreated()
        ->assertJsonPath('data.direction', 'out');

    expect($transaction->fresh()->payment_status)->toBe('paid');
    $this->assertDatabaseCount('receivables', 0);
});

test('an even exchange has no balance or receivable', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = exchangeOwnerContext();
    $outgoing = addExchangeDevice($user, $tenant, $shop, $variant, '545678901234554');
    $customer = $tenant->customers()->create(['name' => 'Client Liberté', 'type' => 'individual']);
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-test-key-0004')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/exchanges', exchangePayload($customer->public_id, [[
            'product_variant_id' => $variant->public_id,
            'condition' => 'excellent',
            'acquisition_value' => 200000,
            'imeis' => ['545678901234562'],
        ]], [['device_id' => $outgoing->public_id, 'selling_price' => 200000]]))
        ->assertCreated()
        ->assertJsonPath('data.balance_direction', 'even')
        ->assertJsonPath('data.total_amount', 0)
        ->assertJsonPath('data.payment_status', 'paid');

    $this->assertDatabaseCount('receivables', 0);
});

test('exchange is atomic when any outgoing phone is unavailable', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = exchangeOwnerContext();
    $available = addExchangeDevice($user, $tenant, $shop, $variant, '545678901234570');
    $inspection = addExchangeDevice($user, $tenant, $shop, $variant, '545678901234588');
    app(AdjustInventoryStatus::class)->handle($inspection, $shop, $user, 'inspection', 'Contrôle demandé');
    $customer = $tenant->customers()->create(['name' => 'Client Parcelles', 'type' => 'individual']);
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-test-key-0005')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/exchanges', exchangePayload($customer->public_id, [[
            'product_variant_id' => $variant->public_id,
            'condition' => 'good',
            'acquisition_value' => 100000,
            'imeis' => ['545678901234596'],
        ]], [
            ['device_id' => $available->public_id, 'selling_price' => 100000],
            ['device_id' => $inspection->public_id, 'selling_price' => 100000],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['outgoing_items']);

    expect($available->fresh()->status)->toBe('in_stock')
        ->and($inspection->fresh()->status)->toBe('inspection');
    $this->assertDatabaseCount('transactions', 0);
    $this->assertDatabaseCount('devices', 2);
    $this->assertDatabaseCount('inventory_movements', 3);
});

test('exchange retries are idempotent and foreign customers are hidden', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = exchangeOwnerContext();
    ['tenant' => $foreignTenant] = exchangeOwnerContext();
    $foreignCustomer = $foreignTenant->customers()->create(['name' => 'Client étranger', 'type' => 'individual']);
    $customer = $tenant->customers()->create(['name' => 'Client Fann', 'type' => 'individual']);
    Sanctum::actingAs($user);
    $url = '/api/v1/shops/'.$shop->public_id.'/exchanges';
    $payload = exchangePayload($customer->public_id, [[
        'product_variant_id' => $tenant->productVariants()->firstOrFail()->public_id,
        'condition' => 'good',
        'acquisition_value' => 80000,
        'imeis' => ['545678901234604'],
    ]], []);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-test-key-0006')
        ->postJson($url, exchangePayload($foreignCustomer->public_id, $payload['incoming_items'], []))
        ->assertNotFound();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-test-key-0006')
        ->postJson($url, $payload)
        ->assertCreated();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-test-key-0006')
        ->postJson($url, $payload)
        ->assertOk();

    $this->assertDatabaseCount('transactions', 1);
    $this->assertDatabaseCount('devices', 1);
});

test('an already sold phone is received on its existing device record', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = exchangeOwnerContext();
    $device = addExchangeDevice($user, $tenant, $shop, $variant, '545678901234620');
    $customer = $tenant->customers()->create(['name' => 'Client Ouakam', 'type' => 'individual']);
    app(CreateRetailSale::class)->handle(
        $tenant,
        $shop,
        $user,
        $customer,
        'exchange-history-sale-001',
        ['device_id' => $device->public_id, 'selling_price' => 200000],
        app(IdempotencyService::class),
    );
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-test-key-0008')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/exchanges', exchangePayload($customer->public_id, [[
            'product_variant_id' => $variant->public_id,
            'condition' => 'good',
            'acquisition_value' => 120000,
            'imeis' => ['545678901234620'],
        ]], []))
        ->assertCreated()
        ->assertJsonPath('data.items.0.device.id', $device->public_id);

    expect($device->fresh()->status)->toBe('in_stock')
        ->and($device->fresh()->purchase_cost)->toBe(120000);
    $this->assertDatabaseCount('devices', 1);
    $this->assertDatabaseCount('device_identifiers', 1);
    $this->assertDatabaseHas('inventory_movements', [
        'device_id' => $device->getKey(),
        'movement_type' => 'exchange_in',
        'from_status' => 'sold',
        'to_status' => 'in_stock',
    ]);
});

test('only exchange creation permission can confirm an exchange', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = exchangeOwnerContext();
    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    $customer = $tenant->customers()->create(['name' => 'Client Sandaga', 'type' => 'individual']);
    Sanctum::actingAs($seller);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'exchange-test-key-0007')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/exchanges', exchangePayload($customer->public_id, [[
            'product_variant_id' => $variant->public_id,
            'condition' => 'new',
            'acquisition_value' => 0,
            'imeis' => ['545678901234612'],
        ]], []))
        ->assertCreated();
});
