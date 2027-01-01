<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Payment;

class PaymentAuditObserver
{
    /**
     * Handle the Payment "created" event.
     */
    public function created(Payment $payment): void
    {
        $transactionType = $payment->transaction()->value('type');
        AuditLog::query()->create([
            'tenant_id' => $payment->tenant_id,
            'shop_id' => $payment->shop_id,
            'actor_user_id' => $payment->actor_user_id,
            'action' => $payment->kind === 'refund' || $transactionType === 'return' ? 'payment.refunded' : 'payment.recorded',
            'subject_type' => 'payment',
            'subject_public_id' => $payment->public_id,
            'summary' => [
                'transaction_id' => $payment->transaction()->value('public_id'),
                'direction' => $payment->direction,
                'kind' => $payment->kind,
                'method' => $payment->method,
                'amount' => $payment->amount,
            ],
            'occurred_at' => $payment->paid_at,
        ]);
    }
}
