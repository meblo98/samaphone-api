<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreateWholesaleSale;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreWholesaleSaleRequest;
use App\Http\Requests\WholesaleSaleIndexRequest;
use App\Http\Resources\TransactionResource;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\IdempotencyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WholesaleSaleController extends Controller
{
    public function index(WholesaleSaleIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $this->authorize('viewAny', [Transaction::class, $shop]);
        $filters = $request->validated();

        $sales = $tenant->transactions()
            ->where('shop_id', $shop->getKey())
            ->where('type', 'wholesale_sale')
            ->with(['customer', 'items.device.productVariant.productModel.brand', 'items.device.identifiers'])
            ->when(isset($filters['customer_id']) && is_string($filters['customer_id']), fn (Builder $query) => $query->whereHas(
                'customer',
                fn (Builder $customerQuery) => $customerQuery->where('public_id', $filters['customer_id']),
            ))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return TransactionResource::collection($sales);
    }

    public function store(
        StoreWholesaleSaleRequest $request,
        CreateWholesaleSale $createWholesaleSale,
        IdempotencyService $idempotencyService,
    ): JsonResponse {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorize('createWholesaleSale', [Transaction::class, $shop]);

        $attributes = $request->validated();
        $hasDiscount = collect($attributes['items'])->contains(fn (array $item): bool => ($item['discount_amount'] ?? 0) > 0);
        if ($hasDiscount) {
            abort_unless($user->can('sales.discount'), 403);
        }
        $idempotencyKey = $attributes['idempotency_key'];
        $customer = $tenant->customers()
            ->where('public_id', $attributes['customer_id'])
            ->where('type', 'reseller')
            ->where('is_active', true)
            ->firstOrFail();
        unset($attributes['idempotency_key'], $attributes['customer_id']);

        $result = $createWholesaleSale->handle($tenant, $shop, $user, $customer, $idempotencyKey, $attributes, $idempotencyService);

        return TransactionResource::make($result['transaction'])
            ->response()
            ->setStatusCode($result['replayed'] ? 200 : 201);
    }

    public function show(Request $request): TransactionResource
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $publicId = $request->route('sale');
        abort_unless(is_string($publicId), 404);
        $sale = $tenant->transactions()
            ->where('shop_id', $shop->getKey())
            ->where('type', 'wholesale_sale')
            ->where('public_id', $publicId)
            ->with(['customer', 'items.device.productVariant.productModel.brand', 'items.device.identifiers'])
            ->firstOrFail();
        $this->authorize('view', [$sale, $shop]);

        return TransactionResource::make($sale);
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get(Tenant::class);
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }

    private function shop(Request $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);

        return $shop;
    }
}
