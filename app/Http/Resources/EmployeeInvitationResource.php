<?php

namespace App\Http\Resources;

use App\Models\EmployeeInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin EmployeeInvitation */
class EmployeeInvitationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };

        return [
            'id' => $this->public_id,
            'email' => $this->email,
            'role' => $this->role,
            'status' => $status,
            'shops' => $this->whenLoaded('shops', fn () => $this->shops->map(fn ($shop): array => [
                'id' => $shop->public_id,
                'name' => $shop->name,
            ])->all()),
            'expires_at' => $this->expires_at,
            'sent_at' => $this->sent_at,
            'accepted_at' => $this->accepted_at,
            'revoked_at' => $this->revoked_at,
        ];
    }
}
