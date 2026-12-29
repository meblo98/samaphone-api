<?php

use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

function spaHeaders(): array
{
    return [
        'Origin' => 'http://localhost:5173',
        'Referer' => 'http://localhost:5173/',
    ];
}

test('registration creates an owner, tenant, shop and shop permissions atomically', function () {
    $response = $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/register', [
        'name' => 'Awa Ndiaye',
        'email' => 'AWA@EXAMPLE.COM',
        'password' => 'CorrectHorse123',
        'password_confirmation' => 'CorrectHorse123',
        'tenant_name' => 'Sama Commerce',
        'shop_name' => 'Boutique Plateau',
        'shop_address' => 'Dakar',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'Awa Ndiaye')
        ->assertJsonPath('data.email', 'awa@example.com')
        ->assertJsonPath('data.tenants.0.name', 'Sama Commerce')
        ->assertJsonPath('data.tenants.0.role', 'owner')
        ->assertJsonMissingPath('data.password');

    $user = User::query()->where('email', 'awa@example.com')->firstOrFail();
    $tenant = Tenant::query()->where('name', 'Sama Commerce')->firstOrFail();
    $shop = Shop::query()->where('tenant_id', $tenant->getKey())->firstOrFail();

    expect($user->public_id)->not->toBeNull()
        ->and(Hash::check('CorrectHorse123', $user->password))->toBeTrue()
        ->and($shop->timezone)->toBe('Africa/Dakar')
        ->and($shop->currency)->toBe('XOF');

    $this->assertDatabaseHas('tenant_user', [
        'tenant_id' => $tenant->getKey(),
        'user_id' => $user->getKey(),
        'role' => 'owner',
    ]);
    $this->assertDatabaseHas('shop_user', [
        'shop_id' => $shop->getKey(),
        'user_id' => $user->getKey(),
        'is_active' => true,
    ]);

    setPermissionsTeamId($shop->getKey());
    expect($user->fresh()->hasRole('owner'))->toBeTrue()
        ->and($user->fresh()->can('team.manage'))->toBeTrue();
});

test('registration rejects weak or unconfirmed passwords without creating data', function () {
    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/register', [
        'name' => 'Awa Ndiaye',
        'email' => 'awa@example.com',
        'password' => 'weak',
        'password_confirmation' => 'different',
        'tenant_name' => 'Sama Commerce',
        'shop_name' => 'Boutique Plateau',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('tenants', 0);
});

test('login accepts normalized email and the session authenticates the me endpoint', function () {
    $user = User::factory()->create([
        'email' => 'awa@example.com',
        'password' => 'CorrectHorse123',
    ]);
    $tenant = Tenant::factory()->create(['name' => 'Sama Commerce']);
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);

    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'AWA@EXAMPLE.COM',
        'password' => 'CorrectHorse123',
    ])->assertOk()
        ->assertJsonPath('data.id', $user->public_id)
        ->assertJsonPath('data.tenants.0.id', $tenant->public_id);

    $this->withHeaders(spaHeaders())->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'awa@example.com');
});

test('invalid login responses do not distinguish unknown emails from wrong passwords', function () {
    User::factory()->create([
        'email' => 'awa@example.com',
        'password' => 'CorrectHorse123',
    ]);

    $wrongPassword = $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'awa@example.com',
        'password' => 'IncorrectPassword123',
    ]);

    $unknownEmail = $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/login', [
        'email' => 'unknown@example.com',
        'password' => 'IncorrectPassword123',
    ]);

    $wrongPassword->assertUnprocessable()
        ->assertExactJson(['message' => 'Les identifiants fournis sont incorrects.']);
    $unknownEmail->assertUnprocessable()
        ->assertExactJson(['message' => 'Les identifiants fournis sont incorrects.']);
});

test('logout invalidates the authenticated session and me requires authentication', function () {
    $user = User::factory()->create([
        'email' => 'awa@example.com',
        'password' => 'CorrectHorse123',
    ]);

    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'CorrectHorse123',
    ])->assertOk();

    $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/logout')->assertNoContent();
    $this->withHeaders(spaHeaders())->getJson('/api/v1/auth/me')->assertUnauthorized();
});

test('login is rate limited per normalized email and client address', function () {
    $responses = [];

    for ($attempt = 0; $attempt < 6; $attempt++) {
        $responses[] = $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/login', [
            'email' => 'awa@example.com',
            'password' => 'IncorrectPassword123',
        ]);
    }

    expect($responses[5]->getStatusCode())->toBe(429);
});
