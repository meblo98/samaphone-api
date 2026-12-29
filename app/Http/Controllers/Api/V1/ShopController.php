<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateShop;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreShopRequest;
use App\Http\Resources\ShopResource;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShopController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $tenant = $request->attributes->get(Tenant::class);
        abort_unless($tenant instanceof Tenant, 404);
        $this->authorize('viewAny', [Shop::class, $tenant]);

        $pageSize = min(max($request->integer('per_page', 20), 1), 100);
        $shops = $tenant->shops()
            ->whereHas('users', function (Builder $query) use ($user): void {
                $query->where('users.id', $user->getKey())
                    ->where('shop_user.is_active', true);
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($pageSize);

        return ShopResource::collection($shops);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreShopRequest $request, CreateShop $createShop): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $tenant = $request->attributes->get(Tenant::class);
        abort_unless($tenant instanceof Tenant, 404);
        $shop = $createShop->handle($tenant, $user, $request->validated());

        return ShopResource::make($shop)->response()->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request): ShopResource
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);
        $this->authorize('view', $shop);

        return ShopResource::make($shop);
    }
}
