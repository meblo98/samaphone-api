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
function refundOwnerContext(): array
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

function makeRefundSale(
    User $user,
    Tenant $tenant,
    Shop $shop,
    ProductVariant $variant,
    string $imei,
    int $price = 200000,
): Transaction {
    $device = app(RegisterDevice::class)->handle($tenant, $shop, $user, $variant, [
        'condition' => 'good',
        'purchase_cost' => 150000,
        'imeis' => [$imei],
    ]);
    $customer = $tenant->customers()->create(['name' => 'Client Sama', 'type' => 'individual']);

    return app(CreateRetailSale::class)->handle(
        $tenant,
        $shop,
        $user,
        $customer,
        'refund-sale-fixture-'.$imei,
        ['device_id' => $device->public_id, 'selling_price' => $price],
        app(IdempotencyService::class),
    )['transaction'];
}

test('partial refunds are outgoing payments and reopen the sale receivable', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = refundOwnerContext();
    $sale = makeRefundSale($user, $tenant, $shop, $variant, '534567890123451');
    Sanctum::actingAs($user);
    $baseUrl = '/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->public_id;

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-collection-key-001')
        ->postJson($baseUrl.'/payments', ['amount' => 150000, 'method' => 'wave'])
        ->assertCreated();

    $refundResponse = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-operation-key-001')
        ->postJson($baseUrl.'/refunds', [
            'amount' => 100000,
            'method' => 'cash',
            'reason' => 'Retour commercial accepté',
        ])
        ->assertCreated()
        ->assertJsonPath('data.direction', 'out')
        ->assertJsonPath('data.kind', 'refund')
        ->assertJsonPath('data.amount', 100000)
        ->assertJsonPath('data.refund_reason', 'Retour commercial accepté');

    expect($sale->fresh()->payment_status)->toBe('partial');
    $this->assertDatabaseHas('receivables', [
        'transaction_id' => $sale->getKey(),
        'outstanding_amount' => 150000,
        'status' => 'open',
        'closed_at' => null,
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'payment.refunded',
        'subject_public_id' => $refundResponse->json('data.id'),
    ]);
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson($baseUrl.'/payments')
        ->assertOk()
        ->assertJsonCount(2, 'data');
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/dashboard')
        ->assertOk()
        ->assertJsonPath('data.today.refunds_xof', 100000);
});

test('refunds cannot exceed the net amount collected or create a payment on failure', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = refundOwnerContext();
    $sale = makeRefundSale($user, $tenant, $shop, $variant, '534567890123469');
    Sanctum::actingAs($user);
    $baseUrl = '/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->public_id;
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-collection-key-002')
        ->postJson($baseUrl.'/payments', ['amount' => 50000, 'method' => 'cash'])
        ->assertCreated();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-operation-key-002')
        ->postJson($baseUrl.'/refunds', [
            'amount' => 50001,
            'method' => 'orange_money',
            'reason' => 'Remboursement demandé',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount']);

    expect($sale->fresh()->payment_status)->toBe('partial');
    $this->assertDatabaseCount('payments', 1);
    $this->assertDatabaseHas('receivables', [
        'transaction_id' => $sale->getKey(),
        'outstanding_amount' => 150000,
        'status' => 'open',
    ]);
});

test('refund idempotency and cumulative limits allow partial then full refund only', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = refundOwnerContext();
    $sale = makeRefundSale($user, $tenant, $shop, $variant, '534567890123477', 100000);
    Sanctum::actingAs($user);
    $baseUrl = '/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->public_id;
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-collection-key-003')
        ->postJson($baseUrl.'/payments', ['amount' => 100000, 'method' => 'bank_transfer'])
        ->assertCreated();

    $payload = ['amount' => 40000, 'method' => 'wave', 'reason' => 'Accord commercial'];
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-operation-key-003')
        ->postJson($baseUrl.'/refunds', $payload)
        ->assertCreated();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-operation-key-003')
        ->postJson($baseUrl.'/refunds', $payload)
        ->assertOk();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-operation-key-003')
        ->postJson($baseUrl.'/refunds', [...$payload, 'amount' => 30000])
        ->assertStatus(409);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-operation-key-006')
        ->postJson($baseUrl.'/refunds', [
            'amount' => 60001,
            'method' => 'cash',
            'reason' => 'Complément demandé',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount']);
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-operation-key-007')
        ->postJson($baseUrl.'/refunds', [
            'amount' => 60000,
            'method' => 'orange_money',
            'reason' => 'Solde du remboursement',
        ])
        ->assertCreated();

    expect($sale->fresh()->payment_status)->toBe('unpaid');
    $this->assertDatabaseCount('payments', 3);
    $this->assertDatabaseHas('receivables', [
        'transaction_id' => $sale->getKey(),
        'outstanding_amount' => 100000,
        'status' => 'open',
    ]);
});

test('only an active shop member with refund permission can record a refund', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = refundOwnerContext();
    $sale = makeRefundSale($owner, $tenant, $shop, $variant, '534567890123485', 100000);
    Sanctum::actingAs($owner);
    $baseUrl = '/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->public_id;
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-collection-key-004')
        ->postJson($baseUrl.'/payments', ['amount' => 100000, 'method' => 'cash'])
        ->assertCreated();

    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    Sanctum::actingAs($seller);
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-operation-key-004')
        ->postJson($baseUrl.'/refunds', [
            'amount' => 10000,
            'method' => 'cash',
            'reason' => 'Erreur de prix',
        ])
        ->assertForbidden();

    $manager = User::factory()->create();
    $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
    $shop->users()->attach($manager->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $manager, 'manager');
    Sanctum::actingAs($manager);
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-operation-key-005')
        ->postJson($baseUrl.'/refunds', [
            'amount' => 10000,
            'method' => 'cash',
            'reason' => 'Erreur de prix',
        ])
        ->assertCreated();
});

test('purchases cannot be refunded through the customer refund endpoint', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = refundOwnerContext();
    $supplier = $tenant->suppliers()->create(['name' => 'Fournisseur Médina']);
    $purchase = app(CreatePurchase::class)->handle(
        $tenant,
        $shop,
        $user,
        $supplier,
        'refund-purchase-fixture-001',
        [
            'items' => [[
                'product_variant_id' => $variant->public_id,
                'condition' => 'new',
                'purchase_cost' => 180000,
                'imeis' => ['534567890123493'],
            ]],
        ],
        app(IdempotencyService::class),
    )['transaction'];
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'refund-purchase-operation-001')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/transactions/'.$purchase->public_id.'/refunds', [
            'amount' => 1,
            'method' => 'cash',
            'reason' => 'Demande non applicable',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['transaction_id']);

    $this->assertDatabaseCount('payments', 0);
});
