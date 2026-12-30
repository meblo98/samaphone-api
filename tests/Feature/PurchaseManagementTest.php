<?php

use App\Actions\CreateShop;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop, variant: ProductVariant, supplier: Supplier} */
function purchaseOwnerContext(): array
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
    $supplier = $tenant->suppliers()->create(['name' => 'Fournisseur Plateau']);

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant, 'supplier' => $supplier];
}

/** @return array<string, mixed> */
function purchasePayload(ProductVariant $variant, string $supplierId, string $firstImei = '567890123456781'): array
{
    return [
        'supplier_id' => $supplierId,
        'notes' => 'Livraison du matin',
        'items' => [
            [
                'product_variant_id' => $variant->public_id,
                'condition' => 'new',
                'purchase_cost' => 200000,
                'imeis' => [$firstImei, '567890123456799'],
            ],
            [
                'product_variant_id' => $variant->public_id,
                'condition' => 'excellent',
                'purchase_cost' => 180000,
                'imeis' => ['567890123456807'],
            ],
        ],
    ];
}

test('a purchase atomically creates a confirmed transaction, devices and linked stock movements', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant, 'supplier' => $supplier] = purchaseOwnerContext();
    Sanctum::actingAs($user);

    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'purchase-test-key-0001')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/purchases', purchasePayload($variant, $supplier->public_id));

    $response->assertCreated()
        ->assertJsonPath('data.type', 'purchase')
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.payment_status', 'unpaid')
        ->assertJsonPath('data.total_amount', 380000)
        ->assertJsonPath('data.supplier.id', $supplier->public_id)
        ->assertJsonCount(2, 'data.items')
        ->assertJsonCount(2, 'data.items.0.device.imeis');

    $transaction = Transaction::query()->firstOrFail();
    $this->assertDatabaseCount('devices', 2);
    $this->assertDatabaseCount('transaction_items', 2);
    $this->assertDatabaseCount('inventory_movements', 2);
    $this->assertDatabaseHas('inventory_movements', [
        'transaction_id' => $transaction->getKey(),
        'movement_type' => 'purchase',
        'to_shop_id' => $shop->getKey(),
        'to_status' => 'in_stock',
    ]);
    $this->assertDatabaseHas('idempotency_keys', [
        'transaction_id' => $transaction->getKey(),
        'user_id' => $user->getKey(),
    ]);
});

test('purchase idempotency returns the original result and rejects a changed payload', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant, 'supplier' => $supplier] = purchaseOwnerContext();
    Sanctum::actingAs($user);
    $payload = purchasePayload($variant, $supplier->public_id);
    $url = '/api/v1/shops/'.$shop->public_id.'/purchases';

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'purchase-test-key-0002')
        ->postJson($url, $payload)
        ->assertCreated();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'purchase-test-key-0002')
        ->postJson($url, $payload)
        ->assertOk();

    $payload['items'][0]['purchase_cost'] = 210000;
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'purchase-test-key-0002')
        ->postJson($url, $payload)
        ->assertStatus(409);

    $this->assertDatabaseCount('transactions', 1);
    $this->assertDatabaseCount('devices', 2);
});

test('foreign tenant suppliers and variants cannot be used in a purchase', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = purchaseOwnerContext();
    ['supplier' => $foreignSupplier] = purchaseOwnerContext();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'purchase-test-key-0003')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/purchases', purchasePayload($variant, $foreignSupplier->public_id))
        ->assertNotFound();

    ['variant' => $foreignVariant] = purchaseOwnerContext();
    $payload = purchasePayload($variant, $foreignSupplier->public_id);
    $payload['supplier_id'] = null;
    $payload['counterparty_name'] = 'Vendeur particulier';
    $payload['items'][0]['product_variant_id'] = $foreignVariant->public_id;

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'purchase-test-key-0004')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/purchases', $payload)
        ->assertNotFound();

    $this->assertDatabaseCount('transactions', 0);
});

test('duplicate IMEIs roll back every purchase record', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant, 'supplier' => $supplier] = purchaseOwnerContext();
    Sanctum::actingAs($user);
    $payload = purchasePayload($variant, $supplier->public_id);
    $payload['items'][1]['imeis'] = ['567890123456781'];

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'purchase-test-key-0005')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/purchases', $payload)
        ->assertUnprocessable();

    $this->assertDatabaseCount('transactions', 0);
    $this->assertDatabaseCount('devices', 0);
    $this->assertDatabaseCount('inventory_movements', 0);
});

test('a purchase rejects an IMEI with an invalid checksum', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant, 'supplier' => $supplier] = purchaseOwnerContext();
    Sanctum::actingAs($user);
    $payload = purchasePayload($variant, $supplier->public_id);
    $payload['items'][0]['imeis'][0] = '490154203237517';

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'purchase-invalid-imei-0001')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/purchases', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.imeis.0']);

    $this->assertDatabaseCount('transactions', 0);
    $this->assertDatabaseCount('devices', 0);
});

test('purchase history is readable by transaction viewers and creation requires purchase permission', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant, 'supplier' => $supplier] = purchaseOwnerContext();
    Sanctum::actingAs($owner);
    $created = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'purchase-test-key-0006')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/purchases', purchasePayload($variant, $supplier->public_id))
        ->assertCreated();

    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    Sanctum::actingAs($seller);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/purchases')
        ->assertOk()
        ->assertJsonCount(1, 'data');
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/purchases/'.$created->json('data.id'))
        ->assertOk();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/purchases', purchasePayload($variant, $supplier->public_id, '567890123456815'))
        ->assertForbidden();
});
