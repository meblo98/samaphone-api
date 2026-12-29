<?php

namespace App\Http\Resources;

use App\Models\Receivable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Receivable */
class ReceivableResource extends JsonResource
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
            'customer' => $this->whenLoaded('customer', fn () => $this->customer === null ? null : [
                'id' => $this->customer->public_id,
                'name' => $this->customer->name,
            ]),
            'transaction' => $this->whenLoaded('transaction', fn () => [
                'id' => $this->transaction->public_id,
                'type' => $this->transaction->type,
                'payment_status' => $this->transaction->payment_status,
            ]),
            'original_amount' => $this->original_amount,
            'outstanding_amount' => $this->outstanding_amount,
            'status' => $this->status,
            'due_at' => $this->due_at,
            'closed_at' => $this->closed_at,
        ];
    }
}
