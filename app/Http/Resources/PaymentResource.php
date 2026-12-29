<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Payment */
class PaymentResource extends JsonResource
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
            'transaction_id' => $this->whenLoaded('transaction', fn () => $this->transaction->public_id),
            'direction' => $this->direction,
            'method' => $this->method,
            'amount' => $this->amount,
            'external_reference' => $this->external_reference,
            'paid_at' => $this->paid_at,
        ];
    }
}
