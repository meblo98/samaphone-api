<?php

use App\Actions\CreatePurchase;
use App\Actions\CreateRetailSale;
use App\Actions\CreateShop;
use App\Actions\RegisterDevice;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\IdempotencyService;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop, variant: ProductVariant} */
function paymentOwnerContext(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);
    $brand = $tenant->brands()->create(['name' => 'Apple']);
    $product = $brand->productModels()->make(['name' => 'iPhone 13']);
    $product->tenant()->associate($tenant);
    $product->save();
    $variant = $product->variants()->make(['name' => '128 Go Noir', 'storage_gb' => 128, 'color' => 'Noir']);
    $variant->tenant()->associate($tenant);
    $variant->save();

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant];
}

function makePaymentSale(
    User $user,
    Tenant $tenant,
    Shop $shop,
    ProductVariant $variant,
    string $imei,
    int $price = 250000,
    ?string $dueAt = null,
): Transaction {
    $device = app(RegisterDevice::class)->handle($tenant, $shop, $user, $variant, [
        'condition' => 'good',
        'purchase_cost' => 180000,
        'imeis' => [$imei],
    ]);
    $customer = $tenant->customers()->create(['name' => 'Client Sama', 'type' => 'individual']);
    $result = app(CreateRetailSale::class)->handle(
        $tenant,
        $shop,
        $user,
        $customer,
        'retail-payment-fixture-'.$imei,
        ['device_id' => $device->public_id, 'selling_price' => $price, 'due_at' => $dueAt],
        app(IdempotencyService::class),
    );

    return $result['transaction'];
}

test('partial payments update sale status and outstanding receivable until fully paid', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = paymentOwnerContext();
    $sale = makePaymentSale($user, $tenant, $shop, $variant, '353456789012345', 250000, '2030-01-15');
    Sanctum::actingAs($user);
    $url = '/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->public_id.'/payments';

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'payment-test-key-0001')
        ->postJson($url, ['amount' => 100000, 'method' => 'wave', 'external_reference' => 'WAVE-123'])
        ->assertCreated()
        ->assertJsonPath('data.direction', 'in')
        ->assertJsonPath('data.method', 'wave')
        ->assertJsonPath('data.amount', 100000);

    expect($sale->fresh()->payment_status)->toBe('partial');
    $this->assertDatabaseHas('receivables', [
        'transaction_id' => $sale->getKey(),
        'outstanding_amount' => 150000,
        'status' => 'open',
        'due_at' => '2030-01-15 00:00:00',
    ]);

    $openReceivables = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/receivables?status=open')
        ->assertOk()
        ->assertJsonPath('data.0.outstanding_amount', 150000);
    expect($openReceivables->json('data.0.due_at'))->toContain('2030-01-15');

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'payment-test-key-0002')
        ->postJson($url, ['amount' => 150000, 'method' => 'cash'])
        ->assertCreated();
    expect($sale->fresh()->payment_status)->toBe('paid');
    $this->assertDatabaseHas('receivables', [
        'transaction_id' => $sale->getKey(),
        'outstanding_amount' => 0,
        'status' => 'paid',
    ]);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson($url)
        ->assertOk()
        ->assertJsonCount(2, 'data');
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/receivables?status=open')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('payments cannot exceed a transaction balance', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = paymentOwnerContext();
    $sale = makePaymentSale($user, $tenant, $shop, $variant, '353456789012346', 120000);
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'payment-test-key-0003')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->public_id.'/payments', [
            'amount' => 120001,
            'method' => 'cash',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount']);

    expect($sale->fresh()->payment_status)->toBe('unpaid');
    $this->assertDatabaseCount('payments', 0);
});

test('payment idempotency prevents duplicate collection and rejects a changed retry', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = paymentOwnerContext();
    $sale = makePaymentSale($user, $tenant, $shop, $variant, '353456789012347', 200000);
    Sanctum::actingAs($user);
    $url = '/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->public_id.'/payments';

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'payment-test-key-0004')
        ->postJson($url, ['amount' => 50000, 'method' => 'orange_money'])
        ->assertCreated();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'payment-test-key-0004')
        ->postJson($url, ['amount' => 50000, 'method' => 'orange_money'])
        ->assertOk();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'payment-test-key-0004')
        ->postJson($url, ['amount' => 60000, 'method' => 'orange_money'])
        ->assertStatus(409);

    $this->assertDatabaseCount('payments', 1);
    expect($sale->fresh()->payment_status)->toBe('partial');
});

test('supplier payments are recorded as outgoing and do not create customer receivables', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = paymentOwnerContext();
    $supplier = $tenant->suppliers()->create(['name' => 'Fournisseur Médina']);
    $purchase = app(CreatePurchase::class)->handle(
        $tenant,
        $shop,
        $user,
        $supplier,
        'purchase-payment-fixture-001',
        [
            'items' => [[
                'product_variant_id' => $variant->public_id,
                'condition' => 'new',
                'purchase_cost' => 300000,
                'imeis' => ['353456789012348'],
            ]],
        ],
        app(IdempotencyService::class),
    )['transaction'];
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'payment-test-key-0005')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/transactions/'.$purchase->public_id.'/payments', [
            'amount' => 100000,
            'method' => 'bank_transfer',
        ])
        ->assertCreated()
        ->assertJsonPath('data.direction', 'out');

    expect($purchase->fresh()->payment_status)->toBe('partial');
    $this->assertDatabaseCount('receivables', 0);
});

test('cashiers can collect payments while sellers cannot', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = paymentOwnerContext();
    $sale = makePaymentSale($owner, $tenant, $shop, $variant, '353456789012349', 200000);
    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    Sanctum::actingAs($seller);
    $url = '/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->public_id.'/payments';

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'payment-test-key-0006')
        ->postJson($url, ['amount' => 100000, 'method' => 'cash'])
        ->assertForbidden();

    $cashier = User::factory()->create();
    $tenant->users()->attach($cashier->getKey(), ['role' => 'member']);
    $shop->users()->attach($cashier->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $cashier, 'cashier');
    Sanctum::actingAs($cashier);
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'payment-test-key-0007')
        ->postJson($url, ['amount' => 100000, 'method' => 'cash'])
        ->assertCreated();
});
