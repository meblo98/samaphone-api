<?php

namespace App\Actions;

use App\Mail\EmployeeInvitationMail;
use App\Models\EmployeeInvitation;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SendEmployeeInvitation
{
    public function handle(EmployeeInvitation $invitation, string $rawToken): void
    {
        $invitation->loadMissing('shops');
        $frontendUrl = (string) config('services.samaphone.frontend_url', config('app.url'));
        $roleLabel = match ($invitation->role) {
            'manager' => 'gestionnaire',
            'seller' => 'vendeur',
            'cashier' => 'caissier',
            'inventory-manager' => 'responsable du stock',
            default => 'collaborateur',
        };
        $invitationUrl = rtrim($frontendUrl, '/').'/invite/accept#'.rawurlencode($rawToken);

        Mail::to($invitation->email)->send(new EmployeeInvitationMail(
            invitationUrl: $invitationUrl,
            recipientName: Str::before($invitation->email, '@'),
            shopNames: $invitation->shops->pluck('name')->join(', '),
            roleLabel: $roleLabel,
            expiresAt: $invitation->expires_at->timezone('Africa/Dakar')->format('d/m/Y à H:i'),
        ));

        $invitation->forceFill(['sent_at' => now()])->save();
    }
}
