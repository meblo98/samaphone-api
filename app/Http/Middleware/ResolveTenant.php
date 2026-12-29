<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return response()->json(['message' => 'Unauthenticated.'], Response::HTTP_UNAUTHORIZED);
        }

        $tenantPublicId = $request->header('X-Tenant-ID');
        if (! is_string($tenantPublicId) || ! Str::isUuid($tenantPublicId)) {
            return response()->json(['message' => 'Sélectionnez une entreprise valide.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        setPermissionsTeamId(null);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        $tenant = $user->tenants()
            ->where('tenants.public_id', $tenantPublicId)
            ->where('tenants.status', 'active')
            ->first();

        if (! $tenant instanceof Tenant) {
            return response()->json(['message' => 'Entreprise introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $request->attributes->set(Tenant::class, $tenant);

        return $next($request);
    }
}
