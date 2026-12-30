<?php

use App\Actions\CreateShop;
use App\Actions\RegisterDevice;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop, variant: ProductVariant} */
function receiptOwnerContext(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'SamaPhone Plateau', 'address' => 'Dakar']);
    $brand = $tenant->brands()->create(['name' => 'Apple']);
    $product = $brand->productModels()->make(['name' => 'iPhone 15']);
    $product->tenant()->associate($tenant);
    $product->save();
    $variant = $product->variants()->make(['name' => '128 Go Noir', 'storage_gb' => 128, 'color' => 'Noir']);
    $variant->tenant()->associate($tenant);
    $variant->save();

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant];
}

test('a confirmed sale issues one immutable receipt and returns a private PDF', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = receiptOwnerContext();
    $device = app(RegisterDevice::class)->handle($tenant, $shop, $user, $variant, [
        'condition' => 'excellent',
        'purchase_cost' => 300000,
        'imeis' => ['351234567890777'],
    ]);
    $customer = $tenant->customers()->create(['name' => 'Awa Ndiaye', 'type' => 'individual']);
    Sanctum::actingAs($user);

    $sale = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'receipt-retail-sale-key-001')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/sales/retail', [
            'device_id' => $device->public_id,
            'customer_id' => $customer->public_id,
            'selling_price' => 420000,
            'discount_amount' => 20000,
        ])
        ->assertCreated();

    $this->assertDatabaseCount('receipts', 1);
    $receipt = $tenant->receipts()->firstOrFail();
    expect($receipt->snapshot['shop']['name'])->toBe('SamaPhone Plateau')
        ->and($receipt->snapshot['counterparty']['name'])->toBe('Awa Ndiaye')
        ->and($receipt->snapshot['transaction']['total_amount'])->toBe(400000)
        ->and($receipt->snapshot['items'][0]['description'])->toBe('Apple iPhone 15 128 Go Noir')
        ->and($receipt->snapshot['items'][0]['imeis'])->toBe(['351234567890777']);

    $url = '/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->json('data.id').'/receipt';
    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)->get($url);
    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect(substr($response->getContent(), 0, 5))->toBe('%PDF-');

    $this->withHeader('X-Tenant-ID', $tenant->public_id)->get($url)->assertOk();
    $this->assertDatabaseCount('receipts', 1);
});

test('receipt access is scoped to the tenant, shop, and transaction viewing permission', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = receiptOwnerContext();
    $device = app(RegisterDevice::class)->handle($tenant, $shop, $owner, $variant, [
        'condition' => 'good',
        'purchase_cost' => 300000,
        'imeis' => ['351234567890778'],
    ]);
    Sanctum::actingAs($owner);
    $sale = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->withHeader('Idempotency-Key', 'receipt-retail-sale-key-002')
        ->postJson('/api/v1/shops/'.$shop->public_id.'/sales/retail', [
            'device_id' => $device->public_id,
            'selling_price' => 420000,
        ])
        ->assertCreated();
    $transactionId = $sale->json('data.id');
    $otherShop = app(CreateShop::class)->handle($tenant, $owner, ['name' => 'SamaPhone Médina']);
    $url = '/api/v1/shops/'.$shop->public_id.'/transactions/'.$transactionId.'/receipt';

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->get('/api/v1/shops/'.$otherShop->public_id.'/transactions/'.$transactionId.'/receipt')
        ->assertNotFound();

    $noPermissionUser = User::factory()->create();
    $tenant->users()->attach($noPermissionUser->getKey(), ['role' => 'member']);
    $shop->users()->attach($noPermissionUser->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $noPermissionUser, 'seller');
    $noPermissionUser->syncRoles([]);
    Sanctum::actingAs($noPermissionUser);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)->get($url)->assertForbidden();
});
