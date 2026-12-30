<?php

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
function auditOwnerContext(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);
    $brand = $tenant->brands()->create(['name' => 'Xiaomi']);
    $product = $brand->productModels()->make(['name' => 'Redmi Note']);
    $product->tenant()->associate($tenant);
    $product->save();
    $variant = $product->variants()->make(['name' => '256 Go Gris', 'storage_gb' => 256, 'color' => 'Gris']);
    $variant->tenant()->associate($tenant);
    $variant->save();

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant];
}

function createAuditedRetailSale(User $user, Tenant $tenant, Shop $shop, ProductVariant $variant, string $imei, string $key): Transaction
{
    $device = app(RegisterDevice::class)->handle($tenant, $shop, $user, $variant, [
        'condition' => 'good',
        'purchase_cost' => 85000,
        'imeis' => [$imei],
    ]);
    $customer = $tenant->customers()->create(['name' => 'Client Journal', 'type' => 'individual']);

    return app(CreateRetailSale::class)->handle(
        $tenant,
        $shop,
        $user,
        $customer,
        $key,
        ['device_id' => $device->public_id, 'selling_price' => 120000],
        app(IdempotencyService::class),
    )['transaction'];
}

test('confirmed transactions and payments create safe audit entries', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = auditOwnerContext();
    $sale = createAuditedRetailSale($user, $tenant, $shop, $variant, '358234567890123', 'audit-sale-fixture-001');
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'audit-payment-key-0001')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->public_id.'/payments', [
            'amount' => 50000,
            'method' => 'wave',
            'external_reference' => 'PRIVATE-REFERENCE-123',
        ])
        ->assertCreated();

    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/audit-logs?subject_type=payment&date_to='.now()->toDateString())
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.action', 'payment.recorded')
        ->assertJsonPath('data.0.subject_type', 'payment')
        ->assertJsonPath('data.0.summary.amount', 50000)
        ->assertJsonPath('data.0.summary.direction', 'in')
        ->assertJsonPath('data.0.actor.id', $user->public_id);

    expect($response->getContent())->not->toContain('PRIVATE-REFERENCE-123');
    $this->assertDatabaseCount('audit_logs', 2);
    $this->assertDatabaseHas('audit_logs', [
        'tenant_id' => $tenant->getKey(),
        'shop_id' => $shop->getKey(),
        'actor_user_id' => $user->getKey(),
        'action' => 'transaction.retail_sale.confirmed',
        'subject_type' => 'transaction',
        'subject_public_id' => $sale->public_id,
    ]);
});

test('audit log query is isolated to the selected shop and tenant', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = auditOwnerContext();
    $otherShop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Médina']);
    createAuditedRetailSale($user, $tenant, $shop, $variant, '358234567890124', 'audit-sale-fixture-002');
    createAuditedRetailSale($user, $tenant, $otherShop, $variant, '358234567890125', 'audit-sale-fixture-003');
    ['tenant' => $foreignTenant, 'shop' => $foreignShop] = auditOwnerContext();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/audit-logs?subject_type=transaction')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->withHeader('X-Tenant-ID', $foreignTenant->public_id)
        ->getJson('/api/v1/shops/'.$foreignShop->public_id.'/audit-logs')
        ->assertNotFound();
});

test('audit log access requires the audit permission', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop] = auditOwnerContext();
    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    Sanctum::actingAs($seller);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/audit-logs')
        ->assertForbidden();
});
