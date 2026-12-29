<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerIndexRequest;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Models\Shop;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function index(CustomerIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $this->authorize('viewAny', [Customer::class, $shop]);

        $filters = $request->validated();
        $customers = $tenant->customers()
            ->when(isset($filters['q']), function (Builder $query) use ($filters): void {
                $search = '%'.trim($filters['q']).'%';
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery->where('name', 'like', $search)
                        ->orWhere('phone', 'like', $search)
                        ->orWhere('email', 'like', $search);
                });
            })
            ->when(isset($filters['type']), fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($request->has('is_active'), fn (Builder $query) => $query->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 20));

        return CustomerResource::collection($customers);
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $this->authorize('create', [Customer::class, $shop]);

        $customer = $tenant->customers()->create($request->validated());

        return CustomerResource::make($customer)->response()->setStatusCode(201);
    }

    public function show(Request $request): CustomerResource
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $customer = $this->customer($request, $tenant);
        $this->authorize('view', [$customer, $shop]);

        return CustomerResource::make($customer);
    }

    public function update(UpdateCustomerRequest $request): CustomerResource
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $customer = $this->customer($request, $tenant);
        $this->authorize('update', [$customer, $shop]);

        $customer->fill($request->validated());
        $customer->save();

        return CustomerResource::make($customer->refresh());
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

    private function customer(Request $request, Tenant $tenant): Customer
    {
        $publicId = $request->route('customer');
        abort_unless(is_string($publicId), 404);

        return $tenant->customers()->where('public_id', $publicId)->firstOrFail();
    }
}
