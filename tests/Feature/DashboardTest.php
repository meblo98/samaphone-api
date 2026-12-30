<?php

use App\Actions\CreateExchange;
use App\Actions\CreateRetailSale;
use App\Actions\CreateShop;
use App\Actions\RegisterDevice;
use App\Models\Device;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\IdempotencyService;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop, variant: ProductVariant} */
function dashboardOwnerContext(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);
    $brand = $tenant->brands()->create(['name' => 'Samsung']);
    $product = $brand->productModels()->make(['name' => 'Galaxy S24']);
    $product->tenant()->associate($tenant);
    $product->save();
    $variant = $product->variants()->make(['name' => '256 Go Noir', 'storage_gb' => 256, 'color' => 'Noir']);
    $variant->tenant()->associate($tenant);
    $variant->save();

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant];
}

function addDashboardDevice(User $user, Tenant $tenant, Shop $shop, ProductVariant $variant, string $imei, int $cost = 140000): Device
{
    return app(RegisterDevice::class)->handle($tenant, $shop, $user, $variant, [
        'condition' => 'good',
        'purchase_cost' => $cost,
        'imeis' => [$imei],
    ]);
}

function makeDashboardRetailSale(
    User $user,
    Tenant $tenant,
    Shop $shop,
    ProductVariant $variant,
    string $imei,
    int $price,
    string $key,
): void {
    $device = addDashboardDevice($user, $tenant, $shop, $variant, $imei);
    $customer = $tenant->customers()->create(['name' => 'Client Dashboard', 'type' => 'individual']);
    app(CreateRetailSale::class)->handle(
        $tenant,
        $shop,
        $user,
        $customer,
        $key,
        ['device_id' => $device->public_id, 'selling_price' => $price, 'due_at' => now()->toDateString()],
        app(IdempotencyService::class),
    );
}

test('dashboard separates exchange turnover from its cash balance and sums open receivables', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = dashboardOwnerContext();
    makeDashboardRetailSale($user, $tenant, $shop, $variant, '357123456789012', 100000, 'dashboard-sale-fixture-001');
    $outgoing = addDashboardDevice($user, $tenant, $shop, $variant, '357123456789013');
    $customer = $tenant->customers()->create(['name' => 'Client Échange', 'type' => 'individual']);
    app(CreateExchange::class)->handle(
        $tenant,
        $shop,
        $user,
        $customer,
        'dashboard-exchange-fixture-001',
        [
            'incoming_items' => [[
                'product_variant_id' => $variant->public_id,
                'condition' => 'good',
                'acquisition_value' => 80000,
                'imeis' => ['357123456789014'],
            ]],
            'outgoing_items' => [['device_id' => $outgoing->public_id, 'selling_price' => 120000]],
        ],
        app(IdempotencyService::class),
    );
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/dashboard')
        ->assertOk()
        ->assertJsonPath('data.today.sales_xof', 220000)
        ->assertJsonPath('data.today.sales_count', 2)
        ->assertJsonPath('data.today.devices_in_stock', 1)
        ->assertJsonPath('data.today.receivables_xof', 140000)
        ->assertJsonPath('data.recent_transactions.0.type', 'exchange')
        ->assertJsonPath('data.recent_transactions.0.total_amount', 40000)
        ->assertJsonPath('data.recent_transactions.0.outgoing_amount', 120000);
});

test('dashboard only aggregates the selected shop and hides other tenants', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = dashboardOwnerContext();
    $otherShop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Médina']);
    makeDashboardRetailSale($user, $tenant, $otherShop, $variant, '357123456789015', 190000, 'dashboard-sale-fixture-002');
    ['tenant' => $foreignTenant, 'shop' => $foreignShop] = dashboardOwnerContext();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/dashboard')
        ->assertOk()
        ->assertJsonPath('data.today.sales_xof', 0)
        ->assertJsonPath('data.today.sales_count', 0)
        ->assertJsonCount(0, 'data.recent_transactions');

    $this->withHeader('X-Tenant-ID', $foreignTenant->public_id)
        ->getJson('/api/v1/shops/'.$foreignShop->public_id.'/dashboard')
        ->assertNotFound();
});

test('an exchange with only a phone received does not count as sales turnover', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = dashboardOwnerContext();
    $customer = $tenant->customers()->create(['name' => 'Client reprise seule', 'type' => 'individual']);
    app(CreateExchange::class)->handle(
        $tenant,
        $shop,
        $user,
        $customer,
        'dashboard-exchange-fixture-002',
        [
            'incoming_items' => [[
                'product_variant_id' => $variant->public_id,
                'condition' => 'fair',
                'acquisition_value' => 90000,
                'imeis' => ['357123456789016'],
            ]],
            'outgoing_items' => [],
        ],
        app(IdempotencyService::class),
    );
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/dashboard')
        ->assertOk()
        ->assertJsonPath('data.today.sales_xof', 0)
        ->assertJsonPath('data.today.sales_count', 0)
        ->assertJsonPath('data.today.devices_in_stock', 0)
        ->assertJsonPath('data.today.receivables_xof', 0);
});

test('cashiers cannot read dashboard financial summaries', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop] = dashboardOwnerContext();
    $cashier = User::factory()->create();
    $tenant->users()->attach($cashier->getKey(), ['role' => 'member']);
    $shop->users()->attach($cashier->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $cashier, 'cashier');
    Sanctum::actingAs($cashier);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/dashboard')
        ->assertForbidden();
});
