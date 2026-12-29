<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReceivableIndexRequest;
use App\Http\Resources\ReceivableResource;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReceivableController extends Controller
{
    public function index(ReceivableIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $request->attributes->get(Tenant::class);
        $shop = $request->attributes->get(Shop::class);
        abort_unless($tenant instanceof Tenant && $shop instanceof Shop, 404);
        $this->authorize('viewReceivables', [Transaction::class, $shop]);
        $filters = $request->validated();

        $receivables = $tenant->receivables()
            ->where('shop_id', $shop->getKey())
            ->with(['customer', 'transaction'])
            ->when(isset($filters['customer_id']) && is_string($filters['customer_id']), fn (Builder $query) => $query->whereHas(
                'customer',
                fn (Builder $customerQuery) => $customerQuery->where('public_id', $filters['customer_id']),
            ))
            ->when(isset($filters['status']) && is_string($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ReceivableResource::collection($receivables);
    }
}
