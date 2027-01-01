<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\EmployeeInvitation;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RevokeEmployeeInvitation
{
    public function handle(Tenant $tenant, User $actor, EmployeeInvitation $invitation): EmployeeInvitation
    {
        return DB::transaction(function () use ($tenant, $actor, $invitation): EmployeeInvitation {
            $lockedInvitation = $tenant->employeeInvitations()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            if ($lockedInvitation->accepted_at !== null) {
                throw new ConflictHttpException('Une invitation déjà acceptée ne peut pas être révoquée.');
            }

            if ($lockedInvitation->revoked_at === null) {
                $lockedInvitation->forceFill([
                    'token_hash' => hash('sha256', Str::random(64)),
                    'revoked_at' => now(),
                ])->save();
                $lockedInvitation->load('shops');

                foreach ($lockedInvitation->shops as $targetShop) {
                    AuditLog::query()->create([
                        'tenant_id' => $tenant->getKey(),
                        'shop_id' => $targetShop->getKey(),
                        'actor_user_id' => $actor->getKey(),
                        'action' => 'employee.invitation_revoked',
                        'subject_type' => 'employee_invitation',
                        'subject_public_id' => $lockedInvitation->public_id,
                        'summary' => ['role' => $lockedInvitation->role],
                        'occurred_at' => now(),
                    ]);
                }
            }

            return $lockedInvitation->load('shops');
        });
    }
}
