<?php

namespace App\Http\Requests;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateShopSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $shop = $this->attributes->get(Shop::class);
        $user = $this->user();

        return $shop instanceof Shop && $user instanceof User && $user->can('update', $shop);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>|ValidationRule|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:160'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'whatsapp' => ['sometimes', 'nullable', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:254'],
            'ninea' => ['sometimes', 'nullable', 'string', 'max:40'],
            'rccm' => ['sometimes', 'nullable', 'string', 'max:40'],
            'invoice_prefix' => ['sometimes', 'required', 'string', 'min:1', 'max:16', 'regex:/^[A-Z0-9-]+$/'],
            'default_warranty_months' => ['sometimes', 'integer', 'min:0', 'max:36'],
            'payment_methods' => ['sometimes', 'array', 'min:1', 'max:5'],
            'payment_methods.*' => ['required', 'string', 'in:cash,wave,orange_money,bank_transfer,other', 'distinct'],
            'receipt_footer' => ['sometimes', 'nullable', 'string', 'max:500'],
            'receipt_show_contact' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('invoice_prefix'))) {
            $this->merge(['invoice_prefix' => strtoupper(trim($this->input('invoice_prefix')))]);
        }
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
