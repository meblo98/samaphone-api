<?php

namespace App\Actions;

use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class UpdateShopSettings
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Shop $shop, User $actor, array $attributes, ?UploadedFile $logo, bool $removeLogo): Shop
    {
        $newLogoPath = null;
        if ($logo instanceof UploadedFile) {
            $extension = $logo->extension() ?? 'png';
            $storedPath = $logo->storeAs('shop-logos', Str::uuid().'.'.$extension, 'local');
            if (! is_string($storedPath)) {
                throw new RuntimeException('Le logo de la boutique n’a pas pu être enregistré.');
            }
            $newLogoPath = $storedPath;
        }

        $oldLogoPath = null;
        try {
            $updatedShop = DB::transaction(function () use ($shop, $actor, $attributes, $newLogoPath, $removeLogo, &$oldLogoPath): Shop {
                $lockedShop = Shop::query()->whereKey($shop->getKey())->lockForUpdate()->firstOrFail();
                $oldLogoPath = $lockedShop->logo_path;
                $lockedShop->fill($attributes);
                if ($newLogoPath !== null) {
                    $lockedShop->logo_path = $newLogoPath;
                } elseif ($removeLogo) {
                    $lockedShop->logo_path = null;
                }
                $lockedShop->save();

                $changedFields = array_keys($attributes);
                if ($newLogoPath !== null || $removeLogo) {
                    $changedFields[] = 'logo';
                }
                AuditLog::query()->create([
                    'tenant_id' => $lockedShop->tenant_id,
                    'shop_id' => $lockedShop->getKey(),
                    'actor_user_id' => $actor->getKey(),
                    'action' => 'shop.settings_updated',
                    'subject_type' => 'shop',
                    'subject_public_id' => $lockedShop->public_id,
                    'summary' => ['changed_fields' => array_values(array_unique($changedFields))],
                    'occurred_at' => now(),
                ]);

                return $lockedShop;
            });
        } catch (Throwable $exception) {
            if ($newLogoPath !== null) {
                Storage::disk('local')->delete($newLogoPath);
            }

            throw $exception;
        }

        if ($oldLogoPath !== null && $oldLogoPath !== $updatedShop->logo_path) {
            Storage::disk('local')->delete($oldLogoPath);
        }

        $updatedShop->refresh();

        return $updatedShop;
    }
}
