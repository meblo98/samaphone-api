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

class RecordPayment
{
    /**
     * @param  array{amount: int, method: string, external_reference?: string|null}  $attributes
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
            [...$attributes, 'transaction_id' => $transaction->public_id],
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
                if ($lockedTransaction->status !== 'confirmed') {
                    throw ValidationException::withMessages([
                        'transaction_id' => 'Seule une transaction confirmée peut recevoir un paiement.',
                    ]);
                }

                $direction = match (true) {
                    $lockedTransaction->type === 'purchase' => 'out',
                    $lockedTransaction->type === 'exchange' && $lockedTransaction->balance_direction === 'shop_owes' => 'out',
                    default => 'in',
                };
                $paidAmount = (int) $tenant->payments()
                    ->where('transaction_id', $lockedTransaction->getKey())
                    ->where('direction', $direction)
                    ->sum('amount');
                $remainingAmount = max(0, $lockedTransaction->total_amount - $paidAmount);
                if ($attributes['amount'] > $remainingAmount) {
                    throw ValidationException::withMessages([
                        'amount' => 'Le paiement dépasse le solde restant de '.number_format($remainingAmount, 0, ',', ' ').' XOF.',
                    ]);
                }

                $payment = $tenant->payments()->make([
                    'direction' => $direction,
                    'kind' => 'settlement',
                    'method' => $attributes['method'],
                    'amount' => $attributes['amount'],
                    'external_reference' => $attributes['external_reference'] ?? null,
                    'idempotency_key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                    'paid_at' => now(),
                ]);
                $payment->shop()->associate($shop);
                $payment->transaction()->associate($lockedTransaction);
                $payment->actor()->associate($actor);
                $payment->save();

                $newPaidAmount = $paidAmount + $attributes['amount'];
                $paymentStatus = $newPaidAmount === $lockedTransaction->total_amount ? 'paid' : 'partial';
                $lockedTransaction->forceFill(['payment_status' => $paymentStatus])->save();

                if ($direction === 'in') {
                    $receivable = $lockedTransaction->receivable()->lockForUpdate()->firstOrFail();
                    $outstandingAmount = $lockedTransaction->total_amount - $newPaidAmount;
                    $receivable->forceFill([
                        'outstanding_amount' => $outstandingAmount,
                        'status' => $outstandingAmount === 0 ? 'paid' : 'open',
                        'closed_at' => $outstandingAmount === 0 ? now() : null,
                    ])->save();
                }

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
