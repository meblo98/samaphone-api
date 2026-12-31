<?php

use App\Actions\CreateRetailSale;
use App\Actions\CreateShop;
use App\Actions\RegisterDevice;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\IdempotencyService;
use App\Services\ShopRoleProvisioner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop, variant: ProductVariant} */
function shopSettingsOwnerContext(): array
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

test('owners can update shop contact, business identifiers, invoice and receipt settings', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = shopSettingsOwnerContext();
    Sanctum::actingAs($user);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson('/api/v1/shops/'.$shop->public_id.'/settings', [
            'name' => 'SamaPhone Plateau',
            'address' => 'Avenue Blaise Diagne, Dakar',
            'contact_phone' => '+221 77 000 00 00',
            'whatsapp' => '+221770000000',
            'email' => 'plateau@example.sn',
            'ninea' => '123456789',
            'rccm' => 'SN-DKR-2026-B-1234',
            'invoice_prefix' => 'sama-plateau',
            'default_warranty_months' => 12,
            'payment_methods' => ['cash', 'wave', 'orange_money'],
            'receipt_footer' => 'Merci pour votre confiance.',
            'receipt_show_contact' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'SamaPhone Plateau')
        ->assertJsonPath('data.invoice_prefix', 'SAMA-PLATEAU')
        ->assertJsonPath('data.default_warranty_months', 12)
        ->assertJsonPath('data.payment_methods.2', 'orange_money');

    $this->assertDatabaseHas('shops', [
        'id' => $shop->getKey(),
        'ninea' => '123456789',
        'rccm' => 'SN-DKR-2026-B-1234',
        'email' => 'plateau@example.sn',
    ]);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'shop.settings_updated',
        'subject_public_id' => $shop->public_id,
    ]);
});

test('only owners and managers can update settings and payment choices are validated', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop] = shopSettingsOwnerContext();
    $manager = User::factory()->create();
    $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
    $shop->users()->attach($manager->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $manager, 'manager');
    Sanctum::actingAs($manager);
    $url = '/api/v1/shops/'.$shop->public_id.'/settings';

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson($url, ['receipt_footer' => 'Paiement confirmé.'])
        ->assertOk();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson($url, ['payment_methods' => ['cash', 'crypto']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['payment_methods.1']);

    $seller = User::factory()->create();
    $tenant->users()->attach($seller->getKey(), ['role' => 'member']);
    $shop->users()->attach($seller->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $seller, 'seller');
    Sanctum::actingAs($seller);
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->patchJson($url, ['name' => 'Modification interdite'])
        ->assertForbidden();
});

test('shop logos stay on private storage and the authorized route removes them safely', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop] = shopSettingsOwnerContext();
    Sanctum::actingAs($user);
    Storage::fake('local');
    $url = '/api/v1/shops/'.$shop->public_id.'/settings';
    $logoContent = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC');
    expect($logoContent)->toBeString();

    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->post($url.'/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.png', $logoContent)]);
    $response->assertOk()->assertJsonPath('data.logo_url', route('api.v1.shops.settings.logo', ['shop' => $shop->public_id]));
    $logoPath = $shop->fresh()->logo_path;
    expect($logoPath)->toStartWith('shop-logos/');
    Storage::disk('local')->assertExists($logoPath);
    Storage::disk('public')->assertMissing($logoPath);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->getJson($url.'/logo')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->deleteJson($url.'/logo')
        ->assertOk()
        ->assertJsonPath('data.logo_url', null);
    Storage::disk('local')->assertMissing($logoPath);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->post($url.'/logo', ['logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['logo']);
});

test('new receipt snapshots apply the shop invoice prefix and customization', function () {
    ['user' => $user, 'tenant' => $tenant, 'shop' => $shop, 'variant' => $variant] = shopSettingsOwnerContext();
    Sanctum::actingAs($user);
    Storage::fake('local');
    $shop->forceFill([
        'invoice_prefix' => 'SAMA',
        'default_warranty_months' => 6,
        'payment_methods' => ['cash', 'wave'],
        'receipt_footer' => 'Garantie selon conditions en boutique.',
    ])->save();
    $logoContent = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC');
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->post('/api/v1/shops/'.$shop->public_id.'/settings/logo', [
            'logo' => UploadedFile::fake()->createWithContent('logo.png', $logoContent),
        ])
        ->assertOk();
    $shop->refresh();
    $device = app(RegisterDevice::class)->handle($tenant, $shop, $user, $variant, [
        'condition' => 'good',
        'purchase_cost' => 150000,
        'imeis' => ['534567890123477'],
    ]);
    $customer = $tenant->customers()->create(['name' => 'Client Reçu', 'type' => 'individual']);
    $sale = app(CreateRetailSale::class)->handle(
        $tenant,
        $shop,
        $user,
        $customer,
        'shop-settings-receipt-fixture-001',
        ['device_id' => $device->public_id, 'selling_price' => 220000],
        app(IdempotencyService::class),
    )['transaction'];
    $receipt = $sale->receipt()->firstOrFail();

    expect($receipt->receipt_number)->toStartWith('SAMA-');
    expect($receipt->snapshot['shop']['default_warranty_months'])->toBe(6);
    expect($receipt->snapshot['shop']['payment_methods'])->toBe(['cash', 'wave']);
    expect($receipt->snapshot['shop']['receipt_footer'])->toBe('Garantie selon conditions en boutique.');
    expect($receipt->snapshot['shop']['logo_path'])->toBe($shop->logo_path);
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->get('/api/v1/shops/'.$shop->public_id.'/transactions/'.$sale->public_id.'/receipt')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});
