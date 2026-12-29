<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CreatePurchase;
use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseIndexRequest;
use App\Http\Requests\StorePurchaseRequest;
use App\Http\Resources\TransactionResource;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use App\Services\IdempotencyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    public function index(PurchaseIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $this->authorize('viewAny', [Transaction::class, $shop]);
        $filters = $request->validated();

        $purchases = $tenant->transactions()
            ->where('shop_id', $shop->getKey())
            ->where('type', 'purchase')
            ->with(['supplier', 'items.device.productVariant.productModel.brand', 'items.device.identifiers'])
            ->when(isset($filters['supplier_id']) && is_string($filters['supplier_id']), fn (Builder $query) => $query->whereHas(
                'supplier',
                fn (Builder $supplierQuery) => $supplierQuery->where('public_id', $filters['supplier_id']),
            ))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return TransactionResource::collection($purchases);
    }

    public function store(
        StorePurchaseRequest $request,
        CreatePurchase $createPurchase,
        IdempotencyService $idempotencyService,
    ): JsonResponse {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorize('createPurchase', [Transaction::class, $shop]);

        $attributes = $request->validated();
        $idempotencyKey = $attributes['idempotency_key'];
        $supplier = null;
        if (isset($attributes['supplier_id']) && is_string($attributes['supplier_id'])) {
            $supplier = $tenant->suppliers()
                ->where('public_id', $attributes['supplier_id'])
                ->where('is_active', true)
                ->firstOrFail();
        }
        unset($attributes['idempotency_key'], $attributes['supplier_id']);

        try {
            $result = $createPurchase->handle($tenant, $shop, $user, $supplier, $idempotencyKey, $attributes, $idempotencyService);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'items' => 'Un IMEI fourni est déjà enregistré dans cette entreprise.',
            ]);
        }

        return TransactionResource::make($result['transaction'])
            ->response()
            ->setStatusCode($result['replayed'] ? 200 : 201);
    }

    public function show(Request $request): TransactionResource
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $publicId = $request->route('purchase');
        abort_unless(is_string($publicId), 404);
        $purchase = $tenant->transactions()
            ->where('shop_id', $shop->getKey())
            ->where('type', 'purchase')
            ->where('public_id', $publicId)
            ->with(['supplier', 'items.device.productVariant.productModel.brand', 'items.device.identifiers'])
            ->firstOrFail();
        $this->authorize('view', [$purchase, $shop]);

        return TransactionResource::make($purchase);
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
