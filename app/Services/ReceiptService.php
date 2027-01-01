<?php

namespace App\Services;

use App\Models\Receipt;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LogicException;

class ReceiptService
{
    public function issue(Transaction $transaction): Receipt
    {
        if ($transaction->status !== 'confirmed') {
            throw new LogicException('Un reçu ne peut être émis que pour une transaction confirmée.');
        }

        $existingReceipt = $transaction->receipt()->first();
        if ($existingReceipt instanceof Receipt) {
            return $existingReceipt;
        }

        $transaction->loadMissing([
            'shop',
            'customer',
            'supplier',
            'items.device.productVariant.productModel.brand',
            'items.device.identifiers',
        ]);
        $shop = $transaction->shop;
        if ($shop === null) {
            throw new LogicException('La boutique de la transaction est introuvable.');
        }

        $items = [];
        foreach ($transaction->items as $item) {
            $variant = $item->device?->productVariant;
            $productModel = $variant?->productModel;
            $brand = $productModel?->brand;
            $description = trim(implode(' ', array_filter([
                $brand?->name,
                $productModel?->name,
                $variant?->name,
            ])));
            $imeis = $item->device?->identifiers
                ->where('identifier_type', 'imei')
                ->whereNull('released_at')
                ->pluck('identifier_value')
                ->values()
                ->all() ?? [];
            $lineAmount = $item->unit_amount - $item->discount_amount;

            $items[] = [
                'direction' => $item->direction,
                'description' => $description !== '' ? $description : 'Appareil',
                'imeis' => $imeis,
                'unit_amount' => $item->unit_amount,
                'discount_amount' => $item->discount_amount,
                'line_amount' => $lineAmount,
            ];
        }

        $occurredAt = Carbon::parse($transaction->occurred_at);
        $counterpartyName = $transaction->counterparty_name;
        if ($transaction->customer_id !== null) {
            $counterpartyName = $transaction->customer->name;
        } elseif ($transaction->supplier_id !== null) {
            $counterpartyName = $transaction->supplier->name;
        }
        $receiptNumber = ($shop->invoice_prefix ?: 'SMP').'-'.$occurredAt->format('Ymd').'-'.Str::upper(Str::random(8));
        $issuedAt = now();
        $receipt = $transaction->receipt()->make([
            'receipt_number' => $receiptNumber,
            'snapshot' => [
                'receipt_number' => $receiptNumber,
                'issued_at' => $issuedAt->toIso8601String(),
                'shop' => [
                    'name' => $shop->name,
                    'address' => $shop->address,
                    'currency' => $shop->currency,
                    'timezone' => $shop->timezone,
                    'contact_phone' => $shop->contact_phone,
                    'whatsapp' => $shop->whatsapp,
                    'email' => $shop->email,
                    'ninea' => $shop->ninea,
                    'rccm' => $shop->rccm,
                    'logo_path' => $shop->logo_path,
                    'default_warranty_months' => $shop->default_warranty_months,
                    'payment_methods' => $shop->payment_methods ?? ['cash'],
                    'receipt_footer' => $shop->receipt_footer,
                    'receipt_show_contact' => $shop->receipt_show_contact,
                ],
                'counterparty' => [
                    'type' => $transaction->customer_id !== null ? 'client' : ($transaction->supplier_id !== null ? 'fournisseur' : 'tiers'),
                    'name' => $counterpartyName,
                ],
                'transaction' => [
                    'id' => $transaction->public_id,
                    'type' => $transaction->type,
                    'status' => $transaction->status,
                    'occurred_at' => $occurredAt->toIso8601String(),
                    'subtotal_amount' => $transaction->subtotal_amount,
                    'discount_amount' => $transaction->discount_amount,
                    'incoming_amount' => $transaction->incoming_amount,
                    'outgoing_amount' => $transaction->outgoing_amount,
                    'balance_direction' => $transaction->balance_direction,
                    'total_amount' => $transaction->total_amount,
                ],
                'items' => $items,
            ],
            'issued_at' => $issuedAt,
        ]);
        $receipt->tenant()->associate($transaction->tenant_id);
        $receipt->shop()->associate($shop);
        $receipt->save();

        return $receipt;
    }
}
