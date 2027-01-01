<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\EmployeeInvitation;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ResendEmployeeInvitation
{
    public function __construct(private SendEmployeeInvitation $sendInvitation) {}

    public function handle(Tenant $tenant, User $actor, EmployeeInvitation $invitation): EmployeeInvitation
    {
        $rawToken = Str::random(64);
        $updatedInvitation = DB::transaction(function () use ($tenant, $actor, $invitation, $rawToken): EmployeeInvitation {
            $lockedInvitation = $tenant->employeeInvitations()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            if ($lockedInvitation->accepted_at !== null || $lockedInvitation->revoked_at !== null) {
                throw new ConflictHttpException('Cette invitation ne peut plus être renvoyée.');
            }

            $lockedInvitation->forceFill([
                'token_hash' => hash('sha256', $rawToken),
                'expires_at' => now()->addDays(7),
                'sent_at' => null,
            ])->save();
            $lockedInvitation->load('shops');

            foreach ($lockedInvitation->shops as $targetShop) {
                AuditLog::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'shop_id' => $targetShop->getKey(),
                    'actor_user_id' => $actor->getKey(),
                    'action' => 'employee.invitation_resent',
                    'subject_type' => 'employee_invitation',
                    'subject_public_id' => $lockedInvitation->public_id,
                    'summary' => ['role' => $lockedInvitation->role],
                    'occurred_at' => now(),
                ]);
            }

            return $lockedInvitation;
        });

        $this->sendInvitation->handle($updatedInvitation, $rawToken);

        return $updatedInvitation->fresh()->load('shops');
    }
}
