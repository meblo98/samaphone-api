<?php

namespace App\Http\Resources;

use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Shop */
class ShopSettingsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'logo_url' => $this->logo_path === null
                ? null
                : route('api.v1.shops.settings.logo', ['shop' => $this->public_id]),
            'address' => $this->address,
            'contact_phone' => $this->contact_phone,
            'whatsapp' => $this->whatsapp,
            'email' => $this->email,
            'ninea' => $this->ninea,
            'rccm' => $this->rccm,
            'invoice_prefix' => $this->invoice_prefix,
            'default_warranty_months' => $this->default_warranty_months,
            'payment_methods' => $this->payment_methods ?? ['cash'],
            'receipt_footer' => $this->receipt_footer,
            'receipt_show_contact' => $this->receipt_show_contact,
            'updated_at' => $this->updated_at,
        ];
    }
}
