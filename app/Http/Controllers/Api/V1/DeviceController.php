<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\RegisterDevice;
use App\Actions\ReplaceDeviceIdentifiers;
use App\Http\Controllers\Controller;
use App\Http\Requests\DeviceIndexRequest;
use App\Http\Requests\ReplaceDeviceIdentifiersRequest;
use App\Http\Requests\StoreDeviceRequest;
use App\Http\Requests\UpdateDeviceRequest;
use App\Http\Resources\DeviceIdentifierResource;
use App\Http\Resources\DeviceResource;
use App\Models\Device;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class DeviceController extends Controller
{
    public function index(DeviceIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $this->authorize('viewAny', [Device::class, $shop]);
        $filters = $request->validated();

        $devices = $tenant->devices()
            ->where('shop_id', $shop->getKey())
            ->with(['productVariant.productModel.brand', 'identifiers'])
            ->when(isset($filters['q']) && is_string($filters['q']), function (Builder $query) use ($filters): void {
                $search = '%'.trim($filters['q']).'%';
                $query->whereHas('productVariant', function (Builder $variantQuery) use ($search): void {
                    $variantQuery->where('name', 'like', $search)
                        ->orWhereHas('productModel', function (Builder $modelQuery) use ($search): void {
                            $modelQuery->where('name', 'like', $search)
                                ->orWhereHas('brand', fn (Builder $brandQuery) => $brandQuery->where('name', 'like', $search));
                        });
                });
            })
            ->when(isset($filters['imei']) && is_string($filters['imei']), fn (Builder $query) => $query->whereHas(
                'identifiers',
                fn (Builder $identifierQuery) => $identifierQuery
                    ->where('identifier_type', 'imei')
                    ->whereNull('released_at')
                    ->where('identifier_value', $filters['imei']),
            ))
            ->when(isset($filters['status']) && is_string($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return DeviceResource::collection($devices);
    }

    public function store(StoreDeviceRequest $request, RegisterDevice $registerDevice): JsonResponse
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorize('create', [Device::class, $shop]);

        /** @var array{product_variant_id: string, condition: string, purchase_cost: int, imeis: list<string>} $attributes */
        $attributes = $request->validated();
        $variant = $tenant->productVariants()
            ->where('public_id', $attributes['product_variant_id'])
            ->where('is_active', true)
            ->firstOrFail();

        try {
            $device = $registerDevice->handle($tenant, $shop, $user, $variant, [
                'condition' => $attributes['condition'],
                'purchase_cost' => $attributes['purchase_cost'],
                'imeis' => $attributes['imeis'],
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'imeis' => 'Un IMEI fourni est déjà enregistré dans cette entreprise.',
            ]);
        }

        return DeviceResource::make($device)->response()->setStatusCode(201);
    }

    public function show(Request $request): DeviceResource
    {
        $shop = $this->shop($request);
        $device = $this->device($request, $this->tenant($request), $shop);
        $this->authorize('view', [$device, $shop]);

        return DeviceResource::make($device->load(['productVariant.productModel.brand', 'identifiers']));
    }

    public function update(UpdateDeviceRequest $request): DeviceResource
    {
        $shop = $this->shop($request);
        $device = $this->device($request, $this->tenant($request), $shop);
        $this->authorize('update', [$device, $shop]);

        $device->fill($request->validated());
        $device->save();

        return DeviceResource::make($device->refresh()->load(['productVariant.productModel.brand', 'identifiers']));
    }

    public function replaceIdentifiers(
        ReplaceDeviceIdentifiersRequest $request,
        ReplaceDeviceIdentifiers $replaceDeviceIdentifiers,
    ): DeviceResource {
        $shop = $this->shop($request);
        $device = $this->device($request, $this->tenant($request), $shop);
        $this->authorize('update', [$device, $shop]);

        /** @var list<string> $imeis */
        $imeis = $request->validated('imeis');

        try {
            return DeviceResource::make($replaceDeviceIdentifiers->handle($device, $imeis));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'imeis' => 'Un IMEI fourni est déjà enregistré dans cette entreprise.',
            ]);
        }
    }

    public function history(Request $request): AnonymousResourceCollection
    {
        $shop = $this->shop($request);
        $device = $this->device($request, $this->tenant($request), $shop);
        $this->authorize('view', [$device, $shop]);

        return DeviceIdentifierResource::collection($device->identifiers()->orderBy('recorded_at')->orderBy('id')->get());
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

    private function device(Request $request, Tenant $tenant, Shop $shop): Device
    {
        $publicId = $request->route('device');
        abort_unless(is_string($publicId), 404);

        return $tenant->devices()
            ->where('shop_id', $shop->getKey())
            ->where('public_id', $publicId)
            ->firstOrFail();
    }
}
