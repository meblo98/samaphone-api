<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CatalogIndexRequest;
use App\Http\Requests\StoreBrandRequest;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\StoreVariantRequest;
use App\Http\Requests\UpdateBrandRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Requests\UpdateVariantRequest;
use App\Http\Resources\BrandResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\ProductVariantResource;
use App\Models\Brand;
use App\Models\ProductModel;
use App\Models\ProductVariant;
use App\Models\Shop;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CatalogController extends Controller
{
    public function brands(CatalogIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $this->authorize('viewCatalog', $this->shop($request));
        $filters = $request->validated();

        $brands = $tenant->brands()
            ->when(isset($filters['q']) && is_string($filters['q']), function (Builder $query) use ($filters): void {
                $query->where('name', 'like', '%'.trim($filters['q']).'%');
            })
            ->when($request->has('is_active'), fn (Builder $query) => $query->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 20));

        return BrandResource::collection($brands);
    }

    public function storeBrand(StoreBrandRequest $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->authorize('createCatalog', $this->shop($request));
        $brand = $tenant->brands()->create($request->validated());

        return BrandResource::make($brand)->response()->setStatusCode(201);
    }

    public function updateBrand(UpdateBrandRequest $request): BrandResource
    {
        $tenant = $this->tenant($request);
        $this->authorize('updateCatalog', $this->shop($request));
        $brand = $this->brand($request, $tenant);
        $brand->fill($request->validated());
        $brand->save();

        return BrandResource::make($brand->refresh());
    }

    public function products(CatalogIndexRequest $request): AnonymousResourceCollection
    {
        $tenant = $this->tenant($request);
        $this->authorize('viewCatalog', $this->shop($request));
        $filters = $request->validated();

        $products = $tenant->productModels()
            ->with('brand')
            ->when(isset($filters['q']) && is_string($filters['q']), function (Builder $query) use ($filters): void {
                $search = '%'.trim($filters['q']).'%';
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery->where('name', 'like', $search)
                        ->orWhere('model_number', 'like', $search)
                        ->orWhereHas('brand', fn (Builder $brandQuery) => $brandQuery->where('name', 'like', $search));
                });
            })
            ->when($request->has('is_active'), fn (Builder $query) => $query->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 20));

        return ProductResource::collection($products);
    }

    public function storeProduct(StoreProductRequest $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->authorize('createCatalog', $this->shop($request));
        $attributes = $request->validated();
        $brand = $tenant->brands()->where('public_id', $attributes['brand_id'])->firstOrFail();
        unset($attributes['brand_id']);

        $product = $brand->productModels()->make($attributes);
        $product->tenant()->associate($tenant);
        $product->save();
        $product->load('brand');

        return ProductResource::make($product)->response()->setStatusCode(201);
    }

    public function showProduct(Request $request): ProductResource
    {
        $this->authorize('viewCatalog', $this->shop($request));
        $product = $this->product($request, $this->tenant($request));

        return ProductResource::make($product->load(['brand', 'variants']));
    }

    public function updateProduct(UpdateProductRequest $request): ProductResource
    {
        $tenant = $this->tenant($request);
        $this->authorize('updateCatalog', $this->shop($request));
        $product = $this->product($request, $tenant);
        $attributes = $request->validated();

        if (isset($attributes['brand_id'])) {
            $brand = $tenant->brands()->where('public_id', $attributes['brand_id'])->firstOrFail();
            $product->brand()->associate($brand);
            unset($attributes['brand_id']);
        }

        $product->fill($attributes);
        $product->save();

        return ProductResource::make($product->refresh()->load(['brand', 'variants']));
    }

    public function variants(CatalogIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewCatalog', $this->shop($request));
        $product = $this->product($request, $this->tenant($request));
        $filters = $request->validated();

        $variants = $product->variants()
            ->when(isset($filters['q']) && is_string($filters['q']), function (Builder $query) use ($filters): void {
                $search = '%'.trim($filters['q']).'%';
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery->where('name', 'like', $search)
                        ->orWhere('color', 'like', $search)
                        ->orWhere('sku', 'like', $search);
                });
            })
            ->when($request->has('is_active'), fn (Builder $query) => $query->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->paginate($request->integer('per_page', 20));

        return ProductVariantResource::collection($variants);
    }

    public function storeVariant(StoreVariantRequest $request): JsonResponse
    {
        $tenant = $this->tenant($request);
        $this->authorize('createCatalog', $this->shop($request));
        $product = $this->product($request, $tenant);
        $variant = $product->variants()->make($request->validated());
        $variant->tenant()->associate($tenant);
        $variant->save();

        return ProductVariantResource::make($variant)->response()->setStatusCode(201);
    }

    public function showVariant(Request $request): ProductVariantResource
    {
        $this->authorize('viewCatalog', $this->shop($request));
        $product = $this->product($request, $this->tenant($request));

        return ProductVariantResource::make($this->variant($request, $product));
    }

    public function updateVariant(UpdateVariantRequest $request): ProductVariantResource
    {
        $this->authorize('updateCatalog', $this->shop($request));
        $product = $this->product($request, $this->tenant($request));
        $variant = $this->variant($request, $product);
        $variant->fill($request->validated());
        $variant->save();

        return ProductVariantResource::make($variant->refresh());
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

    private function brand(Request $request, Tenant $tenant): Brand
    {
        $publicId = $request->route('brand');
        abort_unless(is_string($publicId), 404);

        return $tenant->brands()->where('public_id', $publicId)->firstOrFail();
    }

    private function product(Request $request, Tenant $tenant): ProductModel
    {
        $publicId = $request->route('product');
        abort_unless(is_string($publicId), 404);

        return $tenant->productModels()->where('public_id', $publicId)->firstOrFail();
    }

    private function variant(Request $request, ProductModel $product): ProductVariant
    {
        $publicId = $request->route('variant');
        abort_unless(is_string($publicId), 404);

        return $product->variants()->where('public_id', $publicId)->firstOrFail();
    }
}
