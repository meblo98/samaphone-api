<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\AdjustInventoryStatus;
use App\Actions\TransferInventory;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustInventoryRequest;
use App\Http\Requests\InventoryIndexRequest;
use App\Http\Requests\TransferInventoryRequest;
use App\Http\Resources\DeviceResource;
use App\Http\Resources\InventoryMovementResource;
use App\Models\Device;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function summary(InventoryIndexRequest $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $this->authorize('viewInventory', [Device::class, $shop]);

        $rows = DB::table('devices')
            ->select(['product_variant_id', 'status'])
            ->selectRaw('COUNT(*) as quantity')
            ->where('tenant_id', $tenant->getKey())
            ->where('shop_id', $shop->getKey())
            ->groupBy(['product_variant_id', 'status'])
            ->get();

        $variants = $tenant->productVariants()
            ->with(['productModel.brand'])
            ->whereIn('id', $rows->pluck('product_variant_id'))
            ->get()
            ->keyBy('id');

        $data = [];
        foreach ($rows->groupBy('product_variant_id') as $variantId => $variantRows) {
            $variant = $variants->get((int) $variantId);
            if (! $variant instanceof ProductVariant) {
                continue;
            }

            $byStatus = [];
            foreach ($variantRows as $row) {
                $byStatus[$row->status] = (int) $row->quantity;
            }

            $data[] = [
                'product_variant' => [
                    'id' => $variant->public_id,
                    'name' => $variant->name,
                    'product_model' => [
                        'id' => $variant->productModel->public_id,
                        'name' => $variant->productModel->name,
                        'brand' => [
                            'id' => $variant->productModel->brand->public_id,
                            'name' => $variant->productModel->brand->name,
                        ],
                    ],
                ],
                'total' => array_sum($byStatus),
                'by_status' => $byStatus,
            ];
        }

        return response()->json(['data' => $data]);
    }

    public function movements(InventoryIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $this->authorize('viewInventory', [Device::class, $shop]);
        $filters = $request->validated();

        $movements = $tenant->inventoryMovements()
            ->where(function (Builder $query) use ($shop): void {
                $query->where('shop_id', $shop->getKey())
                    ->orWhere('to_shop_id', $shop->getKey());
            })
            ->with(['device', 'shop', 'fromShop', 'toShop', 'actor'])
            ->when(isset($filters['movement_type']) && is_string($filters['movement_type']), fn (Builder $query) => $query->where('movement_type', $filters['movement_type']))
            ->when(isset($filters['device_id']) && is_string($filters['device_id']), fn (Builder $query) => $query->whereHas(
                'device',
                fn (Builder $deviceQuery) => $deviceQuery->where('public_id', $filters['device_id']),
            ))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return InventoryMovementResource::collection($movements);
    }

    public function transfer(TransferInventoryRequest $request, TransferInventory $transferInventory): JsonResponse
    {
        $tenant = $this->tenant($request);
        $source = $this->shop($request);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->authorize('transferInventory', [Device::class, $source]);

        /** @var array{destination_shop_id: string, device_ids: list<string>} $attributes */
        $attributes = $request->validated();
        $destination = $tenant->shops()
            ->where('public_id', $attributes['destination_shop_id'])
            ->where('shops.id', '!=', $source->getKey())
            ->where('shops.is_active', true)
            ->whereHas('users', function (Builder $query) use ($user): void {
                $query->where('users.id', $user->getKey())->where('shop_user.is_active', true);
            })
            ->firstOrFail();

        try {
            $devices = $transferInventory->handle($tenant, $source, $destination, $user, $attributes['device_ids']);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['device_ids' => 'Le transfert ne peut pas être enregistré. Réessayez.']);
        }

        return DeviceResource::collection($devices->load(['productVariant.productModel.brand', 'identifiers']))->response();
    }

    public function adjust(AdjustInventoryRequest $request, AdjustInventoryStatus $adjustInventoryStatus): JsonResponse
    {
        $tenant = $this->tenant($request);
        $shop = $this->shop($request);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        /** @var array{device_id: string, target_status: string, reason: string} $attributes */
        $attributes = $request->validated();
        $device = $tenant->devices()
            ->where('shop_id', $shop->getKey())
            ->where('public_id', $attributes['device_id'])
            ->firstOrFail();
        $this->authorize('adjustStatus', [$device, $shop]);

        $movement = $adjustInventoryStatus->handle(
            $device,
            $shop,
            $user,
            $attributes['target_status'],
            $attributes['reason'],
        );

        return InventoryMovementResource::make($movement)->response()->setStatusCode(201);
    }

    private function tenant(InventoryIndexRequest|TransferInventoryRequest|AdjustInventoryRequest $request): Tenant
    {
        $tenant = $request->attributes->get(Tenant::class);
        abort_unless($tenant instanceof Tenant, 404);

        return $tenant;
    }

    private function shop(InventoryIndexRequest|TransferInventoryRequest|AdjustInventoryRequest $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);

        return $shop;
    }
}
