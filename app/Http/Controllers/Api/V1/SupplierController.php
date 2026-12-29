<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSupplierRequest;
use App\Http\Requests\SupplierIndexRequest;
use App\Http\Requests\UpdateSupplierRequest;
use App\Http\Resources\SupplierResource;
use App\Models\Shop;
use App\Models\Supplier;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SupplierController extends Controller
{
    public function index(SupplierIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $this->authorize('viewAny', [Supplier::class, $shop]);

        $filters = $request->validated();
        $suppliers = $tenant->suppliers()
            ->when(isset($filters['q']) && is_string($filters['q']), function (Builder $query) use ($filters): void {
                $search = '%'.trim($filters['q']).'%';
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery->where('name', 'like', $search)
                        ->orWhere('contact_name', 'like', $search)
                        ->orWhere('phone', 'like', $search)
                        ->orWhere('email', 'like', $search);
                });
            })
            ->when($request->has('is_active'), fn (Builder $query) => $query->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 20));

        return SupplierResource::collection($suppliers);
    }

    public function store(StoreSupplierRequest $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $this->authorize('create', [Supplier::class, $shop]);

        $supplier = $tenant->suppliers()->create($request->validated());

        return SupplierResource::make($supplier)->response()->setStatusCode(201);
    }

    public function show(Request $request): SupplierResource
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $supplier = $this->supplier($request, $tenant);
        $this->authorize('view', [$supplier, $shop]);

        return SupplierResource::make($supplier);
    }

    public function update(UpdateSupplierRequest $request): SupplierResource
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $supplier = $this->supplier($request, $tenant);
        $this->authorize('update', [$supplier, $shop]);

        $supplier->fill($request->validated());
        $supplier->save();

        return SupplierResource::make($supplier->refresh());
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

    private function supplier(Request $request, Tenant $tenant): Supplier
    {
        $publicId = $request->route('supplier');
        abort_unless(is_string($publicId), 404);

        return $tenant->suppliers()->where('public_id', $publicId)->firstOrFail();
    }
}
