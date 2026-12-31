<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\UpdateShopSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateShopSettingsRequest;
use App\Http\Requests\UploadShopLogoRequest;
use App\Http\Resources\ShopSettingsResource;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ShopSettingsController extends Controller
{
    public function show(Request $request): ShopSettingsResource
    {
        $shop = $this->shop($request);
        $this->authorize('update', $shop);

        return ShopSettingsResource::make($shop);
    }

    public function update(UpdateShopSettingsRequest $request, UpdateShopSettings $updateSettings): ShopSettingsResource
    {
        $shop = $this->shop($request);
        $this->authorize('update', $shop);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $attributes = $request->validated();

        return ShopSettingsResource::make($updateSettings->handle($shop, $user, $attributes, null, false));
    }

    public function uploadLogo(UploadShopLogoRequest $request, UpdateShopSettings $updateSettings): ShopSettingsResource
    {
        $shop = $this->shop($request);
        $this->authorize('update', $shop);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return ShopSettingsResource::make($updateSettings->handle($shop, $user, [], $request->validated('logo'), false));
    }

    public function removeLogo(Request $request, UpdateShopSettings $updateSettings): ShopSettingsResource
    {
        $shop = $this->shop($request);
        $this->authorize('update', $shop);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return ShopSettingsResource::make($updateSettings->handle($shop, $user, [], null, true));
    }

    public function logo(Request $request): BinaryFileResponse
    {
        $shop = $this->shop($request);
        $this->authorize('view', $shop);
        abort_unless(is_string($shop->logo_path) && Storage::disk('local')->exists($shop->logo_path), 404);

        $path = Storage::disk('local')->path($shop->logo_path);
        $mimeType = Storage::disk('local')->mimeType($shop->logo_path);
        abort_unless(in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return response()->file($path, [
            'Content-Type' => $mimeType,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function shop(Request $request): Shop
    {
        $shop = $request->attributes->get(Shop::class);
        abort_unless($shop instanceof Shop, 404);

        return $shop;
    }
}
