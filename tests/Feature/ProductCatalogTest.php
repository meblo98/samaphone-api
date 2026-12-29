<?php

use App\Actions\CreateShop;
use App\Models\Brand;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop} */
function catalogOwnerWithShop(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop];
}

test('owner creates brands, product models and variants used by every shop in the tenant', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = catalogOwnerWithShop();
    Sanctum::actingAs($user);

    $brandResponse = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/brands', ['name' => 'Apple']);

    $brandResponse->assertCreated()->assertJsonPath('data.name', 'Apple');
    $brandId = $brandResponse->json('data.id');

    $productResponse = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/products', [
            'brand_id' => $brandId,
            'name' => 'iPhone 16',
            'model_number' => 'A3287',
        ]);

    $productResponse->assertCreated()
        ->assertJsonPath('data.brand.name', 'Apple')
        ->assertJsonPath('data.name', 'iPhone 16');
    $productId = $productResponse->json('data.id');

    $variantResponse = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/products/'.$productId.'/variants', [
            'name' => '128 Go Noir',
            'storage_gb' => 128,
            'color' => 'Noir',
            'sku' => 'IPH16-128-BLK',
        ]);

    $variantResponse->assertCreated()
        ->assertJsonPath('data.storage_gb', 128)
        ->assertJsonPath('data.color', 'Noir');

    $secondShop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Médina']);
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$secondShop->public_id.'/products/'.$productId)
        ->assertOk()
        ->assertJsonPath('data.variants.0.name', '128 Go Noir');
});

test('catalog listing searches tenant brands and product models', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = catalogOwnerWithShop();
    $brand = $tenant->brands()->create(['name' => 'Samsung']);
    $product = $brand->productModels()->make(['name' => 'Galaxy A55']);
    $product->tenant()->associate($tenant);
    $product->save();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/products?q=Galaxy')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $product->public_id);
});

test('a product cannot be created with a brand from another tenant', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = catalogOwnerWithShop();
    $foreignBrand = Brand::factory()->create();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/products', [
            'brand_id' => $foreignBrand->public_id,
            'name' => 'Galaxy A55',
        ])
        ->assertNotFound();
});

test('sellers can view the catalog but cannot change it', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = catalogOwnerWithShop();
    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $user->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    Sanctum::actingAs($seller);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson('/api/v1/shops/'.$shop->public_id.'/brands')
        ->assertOk();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/brands', ['name' => 'Apple'])
        ->assertForbidden();
});

test('variant fields are validated before persistence', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = catalogOwnerWithShop();
    $brand = $tenant->brands()->create(['name' => 'Apple']);
    $product = $brand->productModels()->make(['name' => 'iPhone 16']);
    $product->tenant()->associate($tenant);
    $product->save();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/products/'.$product->public_id.'/variants', [
            'name' => 'Invalid capacity',
            'storage_gb' => -1,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['storage_gb']);

    $this->assertDatabaseCount('product_variants', 0);
});

test('duplicate brand and product names return validation errors', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = catalogOwnerWithShop();
    $brand = $tenant->brands()->create(['name' => 'Apple']);
    $product = $brand->productModels()->make(['name' => 'iPhone 16']);
    $product->tenant()->associate($tenant);
    $product->save();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/brands', ['name' => 'Apple'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/products', [
            'brand_id' => $brand->public_id,
            'name' => 'iPhone 16',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

test('a duplicate variant SKU is rejected before hitting the database constraint', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = catalogOwnerWithShop();
    $brand = $tenant->brands()->create(['name' => 'Apple']);
    $product = $brand->productModels()->make(['name' => 'iPhone 16']);
    $product->tenant()->associate($tenant);
    $product->save();
    $variant = $product->variants()->make(['name' => '128 Go Noir', 'sku' => 'IPH16-128-BLK']);
    $variant->tenant()->associate($tenant);
    $variant->save();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/products/'.$product->public_id.'/variants', [
            'name' => '256 Go Noir',
            'sku' => 'IPH16-128-BLK',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sku']);

    $this->assertDatabaseCount('product_variants', 1);
});
