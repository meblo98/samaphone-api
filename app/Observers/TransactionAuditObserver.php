<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Transaction;

class TransactionAuditObserver
{
    /**
     * Handle the Transaction "created" event.
     */
    public function created(Transaction $transaction): void
    {
        if ($transaction->status !== 'confirmed') {
            return;
        }

        AuditLog::query()->create([
            'tenant_id' => $transaction->tenant_id,
            'shop_id' => $transaction->shop_id,
            'actor_user_id' => $transaction->actor_user_id,
            'action' => 'transaction.'.$transaction->type.'.confirmed',
            'subject_type' => 'transaction',
            'subject_public_id' => $transaction->public_id,
            'summary' => [
                'status' => $transaction->status,
                'payment_status' => $transaction->payment_status,
                'total_amount' => $transaction->total_amount,
                'incoming_amount' => $transaction->incoming_amount,
                'outgoing_amount' => $transaction->outgoing_amount,
                'balance_direction' => $transaction->balance_direction,
            ],
            'occurred_at' => $transaction->occurred_at,
        ]);
    }
}
