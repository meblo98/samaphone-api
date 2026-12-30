<?php

namespace App\Http\Resources;

use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Transaction */
class TransactionResource extends JsonResource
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
            'type' => $this->type,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier === null ? null : [
                'id' => $this->supplier->public_id,
                'name' => $this->supplier->name,
            ]),
            'customer' => $this->whenLoaded('customer', fn () => $this->customer === null ? null : [
                'id' => $this->customer->public_id,
                'name' => $this->customer->name,
            ]),
            'counterparty_name' => $this->counterparty_name,
            'subtotal_amount' => $this->subtotal_amount,
            'discount_amount' => $this->discount_amount,
            'incoming_amount' => $this->incoming_amount,
            'outgoing_amount' => $this->outgoing_amount,
            'balance_direction' => $this->balance_direction,
            'total_amount' => $this->total_amount,
            'notes' => $this->notes,
            'occurred_at' => $this->occurred_at,
            'confirmed_at' => $this->confirmed_at,
            'items' => TransactionItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
