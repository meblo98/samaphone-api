<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\EmployeeInvitation;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CreateEmployeeInvitation
{
    public function __construct(private SendEmployeeInvitation $sendInvitation) {}

    /**
     * @param  array{email: string, role: string, shop_ids?: list<string>}  $attributes
     */
    public function handle(Tenant $tenant, Shop $shop, User $actor, array $attributes): EmployeeInvitation
    {
        $requestedShopIds = $attributes['shop_ids'] ?? [$shop->public_id];
        $shops = $tenant->shops()->whereIn('public_id', $requestedShopIds)->orderBy('id')->get();
        if ($shops->count() !== count(array_unique($requestedShopIds))) {
            throw ValidationException::withMessages(['shop_ids' => 'Toutes les boutiques doivent appartenir à votre entreprise.']);
        }

        $accessibleShopIds = $actor->shops()
            ->where('shops.tenant_id', $tenant->getKey())
            ->wherePivot('is_active', true)
            ->pluck('shops.id')
            ->all();
        if ($shops->contains(fn (Shop $targetShop): bool => ! in_array($targetShop->getKey(), $accessibleShopIds, true))) {
            throw ValidationException::withMessages(['shop_ids' => 'Vous devez être membre actif de chaque boutique sélectionnée.']);
        }

        $email = mb_strtolower(trim($attributes['email']));
        $duplicateExists = $tenant->employeeInvitations()
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->exists();
        if ($duplicateExists) {
            throw new ConflictHttpException('Une invitation active existe déjà pour cette adresse.');
        }

        $rawToken = Str::random(64);
        $invitation = DB::transaction(function () use ($tenant, $actor, $shops, $email, $attributes, $rawToken): EmployeeInvitation {
            $invitation = new EmployeeInvitation([
                'email' => $email,
                'role' => $attributes['role'],
                'token_hash' => hash('sha256', $rawToken),
                'expires_at' => now()->addDays(7),
            ]);
            $invitation->tenant()->associate($tenant);
            $invitation->invitedBy()->associate($actor);
            $invitation->save();
            $invitation->shops()->sync($shops->modelKeys());

            foreach ($shops as $targetShop) {
                AuditLog::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'shop_id' => $targetShop->getKey(),
                    'actor_user_id' => $actor->getKey(),
                    'action' => 'employee.invitation_created',
                    'subject_type' => 'employee_invitation',
                    'subject_public_id' => $invitation->public_id,
                    'summary' => ['role' => $invitation->role, 'shop_count' => $shops->count()],
                    'occurred_at' => now(),
                ]);
            }

            return $invitation->load('shops');
        });

        $this->sendInvitation->handle($invitation, $rawToken);

        return $invitation->fresh()->load('shops');
    }
}
