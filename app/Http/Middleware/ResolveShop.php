<?php

namespace App\Http\Middleware;

use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveShop
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $shopPublicId = $request->route('shop');
        if (! $user instanceof User || ! is_string($shopPublicId)) {
            return response()->json(['message' => 'Boutique introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $tenant = $request->attributes->get(Tenant::class);
        if (! $tenant instanceof Tenant) {
            return response()->json(['message' => 'Entreprise introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $shop = $tenant->shops()
            ->where('shops.public_id', $shopPublicId)
            ->whereHas('users', function (Builder $query) use ($user): void {
                $query->where('users.id', $user->getKey())
                    ->where('shop_user.is_active', true);
            })
            ->first();

        if (! $shop instanceof Shop) {
            return response()->json(['message' => 'Boutique introuvable.'], Response::HTTP_NOT_FOUND);
        }

        setPermissionsTeamId($shop->getKey());
        $user->unsetRelation('roles')->unsetRelation('permissions');
        $request->attributes->set(Shop::class, $shop);

        return $next($request);
    }
}
