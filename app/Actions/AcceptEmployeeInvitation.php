<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\EmployeeInvitation;
use App\Models\User;
use App\Services\ShopRoleProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AcceptEmployeeInvitation
{
    public function handle(string $rawToken, ?string $name, ?string $password): User
    {
        return DB::transaction(function () use ($rawToken, $name, $password): User {
            $invitation = EmployeeInvitation::query()
                ->where('token_hash', hash('sha256', $rawToken))
                ->lockForUpdate()
                ->first();
            if (! $invitation instanceof EmployeeInvitation) {
                throw ValidationException::withMessages(['token' => 'Ce lien d’invitation est invalide.']);
            }
            if ($invitation->accepted_at !== null || $invitation->revoked_at !== null || $invitation->expires_at->isPast()) {
                throw ValidationException::withMessages(['token' => 'Ce lien d’invitation est expiré ou a déjà été utilisé.']);
            }

            $user = User::query()->where('email', $invitation->email)->first();
            if (! $user instanceof User) {
                if (! is_string($name) || trim($name) === '' || ! is_string($password) || $password === '') {
                    throw ValidationException::withMessages([
                        'password' => 'Un nom et un mot de passe sont nécessaires pour créer le compte invité.',
                    ]);
                }

                $user = User::query()->create([
                    'name' => trim($name),
                    'email' => $invitation->email,
                    'password' => $password,
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();
            } elseif ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $tenant = $invitation->tenant;
            if (! $tenant->users()->whereKey($user->getKey())->exists()) {
                $tenant->users()->attach($user->getKey(), ['role' => 'member', 'joined_at' => now()]);
            }

            $shops = $invitation->shops()->orderBy('shops.id')->lockForUpdate()->get();
            foreach ($shops as $shop) {
                $membershipQuery = $shop->users()->whereKey($user->getKey());
                if ((clone $membershipQuery)->wherePivot('is_active', true)->exists()) {
                    throw new ConflictHttpException('Ce compte est déjà actif dans une boutique ciblée.');
                }

                $membership = [
                    'invited_by' => $invitation->invited_by_user_id,
                    'is_active' => true,
                    'joined_at' => now(),
                ];
                if ($membershipQuery->exists()) {
                    $shop->users()->updateExistingPivot($user->getKey(), $membership);
                } else {
                    $shop->users()->attach($user->getKey(), $membership);
                }

                app(ShopRoleProvisioner::class)->initializeShop($shop, $user, $invitation->role);
                setPermissionsTeamId($shop->getKey());
                $user->syncRoles([$invitation->role]);

                AuditLog::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'shop_id' => $shop->getKey(),
                    'actor_user_id' => $user->getKey(),
                    'action' => 'employee.invitation_accepted',
                    'subject_type' => 'employee_invitation',
                    'subject_public_id' => $invitation->public_id,
                    'summary' => ['role' => $invitation->role],
                    'occurred_at' => now(),
                ]);
            }

            $invitation->forceFill([
                'accepted_at' => now(),
                'token_hash' => hash('sha256', Str::random(64)),
            ])->save();

            return $user->load('tenants');
        });
    }
}
