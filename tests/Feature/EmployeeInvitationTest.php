<?php

use App\Actions\CreateShop;
use App\Mail\EmployeeInvitationMail;
use App\Models\EmployeeInvitation;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

/** @return array{user: User, tenant: Tenant, shop: Shop} */
function employeeInvitationOwnerContext(): array
{
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $tenant->users()->attach($user->getKey(), ['role' => 'owner']);
    $shop = app(CreateShop::class)->handle($tenant, $user, ['name' => 'Boutique Plateau']);

    return ['user' => $user, 'tenant' => $tenant, 'shop' => $shop];
}

function employeeInvitationTokenFromMail(): string
{
    $mail = Mail::sent(EmployeeInvitationMail::class)->last();
    expect($mail)->toBeInstanceOf(EmployeeInvitationMail::class);
    $token = parse_url($mail->invitationUrl, PHP_URL_FRAGMENT);
    expect($token)->toBeString()->toHaveLength(64);

    return rawurldecode($token);
}

test('owners can invite an employee to active tenant shops and only a token hash is stored', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop] = employeeInvitationOwnerContext();
    $secondShop = app(CreateShop::class)->handle($tenant, $owner, ['name' => 'Boutique Médina']);
    Sanctum::actingAs($owner);
    Mail::fake();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/employee-invitations', [
            'email' => '  Employe@exemple.sn ',
            'role' => 'seller',
            'shop_ids' => [$shop->public_id, $secondShop->public_id],
        ])
        ->assertCreated()
        ->assertJsonPath('data.email', 'employe@exemple.sn')
        ->assertJsonPath('data.role', 'seller')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonCount(2, 'data.shops');

    $invitation = EmployeeInvitation::query()->where('email', 'employe@exemple.sn')->firstOrFail();
    $token = employeeInvitationTokenFromMail();
    expect($invitation->token_hash)->toBe(hash('sha256', $token));
    expect(Mail::sent(EmployeeInvitationMail::class))->toHaveCount(1);
    $this->assertDatabaseHas('audit_logs', [
        'action' => 'employee.invitation_created',
        'subject_public_id' => $invitation->public_id,
    ]);
});

test('a valid invitation activates an account with the assigned least privilege role and cannot be reused', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop] = employeeInvitationOwnerContext();
    Sanctum::actingAs($owner);
    Mail::fake();
    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/employee-invitations', [
            'email' => 'seller@example.sn',
            'role' => 'seller',
        ])
        ->assertCreated();
    $token = employeeInvitationTokenFromMail();

    $this->withHeader('Origin', 'http://localhost:5173')
        ->postJson('/api/v1/employee-invitations/accept', [
            'token' => $token,
            'name' => 'Awa Ndiaye',
            'password' => 'SamaPhone2026Secure',
            'password_confirmation' => 'SamaPhone2026Secure',
        ])
        ->assertCreated()
        ->assertJsonPath('data.email', 'seller@example.sn');

    $invitation = EmployeeInvitation::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    $seller = User::query()->where('email', 'seller@example.sn')->firstOrFail();
    expect($invitation->accepted_at)->not->toBeNull();
    expect($seller->email_verified_at)->not->toBeNull();
    expect($shop->users()->whereKey($seller->getKey())->wherePivot('is_active', true)->exists())->toBeTrue();
    setPermissionsTeamId($shop->getKey());
    expect($seller->hasRole('seller'))->toBeTrue();
    expect($seller->can('payments.refund'))->toBeFalse();
    expect($seller->can('team.manage'))->toBeFalse();
    Auth::forgetGuards();
    $this->withHeader('Origin', 'http://localhost:5173')
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'seller@example.sn');

    $this->postJson('/api/v1/employee-invitations/accept', [
        'token' => $token,
        'name' => 'Awa Ndiaye',
        'password' => 'SamaPhone2026Secure',
        'password_confirmation' => 'SamaPhone2026Secure',
    ])->assertUnprocessable()->assertJsonValidationErrors(['token']);
});

test('resending rotates the one-time token and extends its expiry', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop] = employeeInvitationOwnerContext();
    Sanctum::actingAs($owner);
    Mail::fake();
    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/employee-invitations', [
            'email' => 'renvoi@example.sn',
            'role' => 'cashier',
        ])
        ->assertCreated();
    $oldToken = employeeInvitationTokenFromMail();

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/employee-invitations/'.$response->json('data.id').'/resend')
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');
    $newToken = employeeInvitationTokenFromMail();
    expect($newToken)->not->toBe($oldToken);
    $invitation = EmployeeInvitation::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    expect($invitation->token_hash)->toBe(hash('sha256', $newToken));
    expect($invitation->expires_at->isAfter(now()->addDays(6)))->toBeTrue();

    $this->postJson('/api/v1/employee-invitations/accept', ['token' => $oldToken])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token']);
});

test('an existing tenant user can accept without changing account credentials', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop] = employeeInvitationOwnerContext();
    $existingUser = User::factory()->create(['email' => 'existing@example.sn']);
    $tenant->users()->attach($existingUser->getKey(), ['role' => 'member']);
    $originalPassword = $existingUser->password;
    Sanctum::actingAs($owner);
    Mail::fake();
    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson('/api/v1/shops/'.$shop->public_id.'/employee-invitations', [
            'email' => 'existing@example.sn',
            'role' => 'cashier',
        ])
        ->assertCreated();
    $token = employeeInvitationTokenFromMail();

    $this->withHeader('Origin', 'http://localhost:5173')
        ->postJson('/api/v1/employee-invitations/accept', ['token' => $token])
        ->assertOk()
        ->assertJsonPath('data.email', 'existing@example.sn');

    expect($existingUser->fresh()->password)->toBe($originalPassword);
    expect($existingUser->fresh()->email_verified_at)->not->toBeNull();
    expect($shop->users()->whereKey($existingUser->getKey())->wherePivot('is_active', true)->exists())->toBeTrue();
    setPermissionsTeamId($shop->getKey());
    expect($existingUser->fresh()->hasRole('cashier'))->toBeTrue();
    expect(EmployeeInvitation::query()->where('public_id', $response->json('data.id'))->value('accepted_at'))->not->toBeNull();
});

test('revoked, expired, elevated and unauthorized invitations are rejected', function () {
    ['user' => $owner, 'tenant' => $tenant, 'shop' => $shop] = employeeInvitationOwnerContext();
    Sanctum::actingAs($owner);
    Mail::fake();
    $baseUrl = '/api/v1/shops/'.$shop->public_id.'/employee-invitations';
    ['tenant' => $foreignTenant, 'shop' => $foreignShop] = employeeInvitationOwnerContext();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson($baseUrl, [
            'email' => 'foreign@example.sn',
            'role' => 'seller',
            'shop_ids' => [$foreignShop->public_id],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['shop_ids']);

    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson($baseUrl, ['email' => 'elevation@example.sn', 'role' => 'owner'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);

    $response = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson($baseUrl, ['email' => 'revoked@example.sn', 'role' => 'inventory-manager'])
        ->assertCreated();
    $token = employeeInvitationTokenFromMail();
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->deleteJson($baseUrl.'/'.$response->json('data.id'))
        ->assertNoContent();
    $this->postJson('/api/v1/employee-invitations/accept', ['token' => $token])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token']);

    $manager = User::factory()->create();
    $tenant->users()->attach($manager->getKey(), ['role' => 'member']);
    $shop->users()->attach($manager->getKey(), ['is_active' => true, 'invited_by' => $owner->getKey()]);
    app(ShopRoleProvisioner::class)->initializeShop($shop, $manager, 'manager');
    Sanctum::actingAs($manager);
    $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson($baseUrl, ['email' => 'blocked@example.sn', 'role' => 'seller'])
        ->assertForbidden();

    Sanctum::actingAs($owner);
    $expiredResponse = $this->withHeader('X-Tenant-ID', $tenant->public_id)
        ->postJson($baseUrl, ['email' => 'expired@example.sn', 'role' => 'seller'])
        ->assertCreated();
    $expiredToken = employeeInvitationTokenFromMail();
    EmployeeInvitation::query()->where('public_id', $expiredResponse->json('data.id'))
        ->update(['expires_at' => now()->subMinute()]);
    $this->postJson('/api/v1/employee-invitations/accept', ['token' => $expiredToken])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['token']);
});
