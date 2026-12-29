<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

class AuthUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        if (! $user instanceof User) {
            throw new LogicException('AuthUserResource requires a user model.');
        }

        $tenants = [];
        if ($user->relationLoaded('tenants')) {
            foreach ($user->tenants as $tenant) {
                $pivot = $tenant->getRelation('pivot');
                $role = $pivot instanceof Pivot ? $pivot->getAttribute('role') : null;

                $tenants[] = [
                    'id' => $tenant->public_id,
                    'name' => $tenant->name,
                    'role' => $role,
                ];
            }
        }

        return [
            'id' => $user->public_id,
            'name' => $user->name,
            'email' => $user->email,
            'tenants' => $tenants,
        ];
    }
}
