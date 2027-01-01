<?php

namespace App\Actions;

use App\Models\Payment;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class RecordRefund
{
    /**
     * @param  array{amount: int, method: string, reason: string, external_reference?: string|null}  $attributes
     * @return array{payment: Payment, replayed: bool}
     */
    public function handle(
        Tenant $tenant,
        Shop $shop,
        User $actor,
        Transaction $transaction,
        string $rawIdempotencyKey,
        array $attributes,
    ): array {
        $keyHash = hash('sha256', $rawIdempotencyKey);
        $requestHash = hash('sha256', json_encode(
            [...$attributes, 'kind' => 'refund', 'transaction_id' => $transaction->public_id],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));
        $existing = $this->findExisting($tenant, $shop, $actor, $keyHash);
        if ($existing instanceof Payment) {
            return $this->replay($existing, $requestHash);
        }

        try {
            return DB::transaction(function () use ($tenant, $shop, $actor, $transaction, $attributes, $keyHash, $requestHash): array {
                $lockedTransaction = $tenant->transactions()
                    ->where('shop_id', $shop->getKey())
                    ->whereKey($transaction->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedTransaction->status !== 'confirmed' || ! in_array($lockedTransaction->type, ['retail_sale', 'wholesale_sale'], true)) {
                    throw ValidationException::withMessages([
                        'transaction_id' => 'Un remboursement ne peut être enregistré que sur une vente confirmée.',
                    ]);
                }

                $receivable = $lockedTransaction->receivable()->lockForUpdate()->first();
                $collectedAmount = (int) $tenant->payments()
                    ->where('transaction_id', $lockedTransaction->getKey())
                    ->where('direction', 'in')
                    ->sum('amount');
                $refundedAmount = (int) $tenant->payments()
                    ->where('transaction_id', $lockedTransaction->getKey())
                    ->where('kind', 'refund')
                    ->sum('amount');
                $refundableAmount = max(0, $collectedAmount - $refundedAmount);

                if ($attributes['amount'] > $refundableAmount) {
                    throw ValidationException::withMessages([
                        'amount' => 'Le remboursement dépasse le montant net déjà encaissé ('.number_format($refundableAmount, 0, ',', ' ').' XOF).',
                    ]);
                }

                $payment = $tenant->payments()->make([
                    'direction' => 'out',
                    'kind' => 'refund',
                    'method' => $attributes['method'],
                    'amount' => $attributes['amount'],
                    'refund_reason' => $attributes['reason'],
                    'external_reference' => $attributes['external_reference'] ?? null,
                    'idempotency_key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                    'paid_at' => now(),
                ]);
                $payment->shop()->associate($shop);
                $payment->transaction()->associate($lockedTransaction);
                $payment->actor()->associate($actor);
                $payment->save();

                $netCollectedAmount = max(0, $collectedAmount - $refundedAmount - $attributes['amount']);
                if ($receivable !== null) {
                    $outstandingAmount = min(
                        $receivable->original_amount,
                        $receivable->outstanding_amount + $attributes['amount'],
                    );
                    $receivable->forceFill([
                        'outstanding_amount' => $outstandingAmount,
                        'status' => $outstandingAmount === 0 ? 'paid' : 'open',
                        'closed_at' => $outstandingAmount === 0 ? $receivable->closed_at : null,
                    ])->save();
                    $netCollectedAmount = max(0, $receivable->original_amount - $outstandingAmount);
                }

                $lockedTransaction->forceFill([
                    'payment_status' => $netCollectedAmount === 0
                        ? 'unpaid'
                        : ($netCollectedAmount >= $lockedTransaction->total_amount ? 'paid' : 'partial'),
                ])->save();

                return ['payment' => $payment->load('transaction'), 'replayed' => false];
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->findExisting($tenant, $shop, $actor, $keyHash);
            if (! $existing instanceof Payment) {
                throw $exception;
            }

            return $this->replay($existing, $requestHash);
        }
    }

    private function findExisting(Tenant $tenant, Shop $shop, User $actor, string $keyHash): ?Payment
    {
        return $tenant->payments()
            ->where('shop_id', $shop->getKey())
            ->where('actor_user_id', $actor->getKey())
            ->where('idempotency_key_hash', $keyHash)
            ->with('transaction')
            ->first();
    }

    /** @return array{payment: Payment, replayed: bool} */
    private function replay(Payment $existing, string $requestHash): array
    {
        if (! hash_equals($existing->request_hash, $requestHash)) {
            throw new ConflictHttpException('Cette clé d’idempotence a déjà été utilisée avec un autre paiement.');
        }

        return ['payment' => $existing, 'replayed' => true];
    }
}
