<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\RecordPayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentIndexRequest;
use App\Http\Requests\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentController extends Controller
{
    public function index(PaymentIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $transaction = $this->transaction($request, $tenant, $shop);
        $this->authorize('viewPayments', [Transaction::class, $shop]);
        $filters = $request->validated();

        $payments = $transaction->payments()
            ->with('transaction')
            ->when(isset($filters['direction']) && is_string($filters['direction']), fn ($query) => $query->where('direction', $filters['direction']))
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return PaymentResource::collection($payments);
    }

    public function store(StorePaymentRequest $request, RecordPayment $recordPayment): JsonResponse
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $transaction = $this->transaction($request, $tenant, $shop);
        $this->authorize('createPayment', [$transaction, $shop]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $attributes = $request->validated();
        $idempotencyKey = $attributes['idempotency_key'];
        unset($attributes['idempotency_key']);
        $result = $recordPayment->handle($tenant, $shop, $user, $transaction, $idempotencyKey, $attributes);

        return PaymentResource::make($result['payment'])
            ->response()
            ->setStatusCode($result['replayed'] ? 200 : 201);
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

    private function transaction(Request $request, Tenant $tenant, Shop $shop): Transaction
    {
        $publicId = $request->route('transaction');
        abort_unless(is_string($publicId), 404);

        return $tenant->transactions()
            ->where('shop_id', $shop->getKey())
            ->where('public_id', $publicId)
            ->firstOrFail();
    }
}
