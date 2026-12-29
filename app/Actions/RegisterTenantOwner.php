<?php

namespace App\Actions;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RegisterTenantOwner
{
    public function __construct(private CreateShop $createShop) {}

    /**
     * @param  array{name: string, email: string, password: string, tenant_name: string, shop_name: string, shop_address?: ?string, timezone?: string}  $attributes
     */
    public function handle(array $attributes): User
    {
        return DB::transaction(function () use ($attributes): User {
            $user = User::query()->create([
                'name' => $attributes['name'],
                'email' => $attributes['email'],
                'password' => $attributes['password'],
            ]);

            $tenant = Tenant::query()->create(['name' => $attributes['tenant_name']]);
            $tenant->users()->attach($user->getKey(), ['role' => 'owner']);

            $this->createShop->handle($tenant, $user, [
                'name' => $attributes['shop_name'],
                'address' => $attributes['shop_address'] ?? null,
                'timezone' => $attributes['timezone'] ?? 'Africa/Dakar',
            ]);

            return $user->load('tenants');
        });
    }
}
