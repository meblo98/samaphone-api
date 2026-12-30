<?php

namespace App\Services;

use App\Models\IdempotencyKey;
use App\Models\Shop;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class IdempotencyService
{
    public function __construct(private readonly ReceiptService $receiptService) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  Closure(): Transaction  $operation
     * @param  list<string>  $relations
     * @return array{transaction: Transaction, replayed: bool}
     */
    public function execute(
        Tenant $tenant,
        Shop $shop,
        User $actor,
        string $rawKey,
        array $payload,
        Closure $operation,
        array $relations,
    ): array {
        $keyHash = hash('sha256', $rawKey);
        $requestHash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $existing = $this->findExisting($tenant, $shop, $actor, $keyHash);
        if ($existing instanceof IdempotencyKey) {
            return $this->replay($existing, $requestHash, $relations);
        }

        try {
            return DB::transaction(function () use ($tenant, $shop, $actor, $keyHash, $requestHash, $operation, $relations): array {
                $transaction = $operation();
                $this->receiptService->issue($transaction);
                $idempotencyRecord = $tenant->idempotencyKeys()->make([
                    'key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                ]);
                $idempotencyRecord->shop()->associate($shop);
                $idempotencyRecord->user()->associate($actor);
                $idempotencyRecord->transaction()->associate($transaction);
                $idempotencyRecord->save();

                return ['transaction' => $transaction->load($relations), 'replayed' => false];
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = $this->findExisting($tenant, $shop, $actor, $keyHash);
            if (! $existing instanceof IdempotencyKey) {
                throw $exception;
            }

            return $this->replay($existing, $requestHash, $relations);
        }
    }

    private function findExisting(Tenant $tenant, Shop $shop, User $actor, string $keyHash): ?IdempotencyKey
    {
        return $tenant->idempotencyKeys()
            ->where('shop_id', $shop->getKey())
            ->where('user_id', $actor->getKey())
            ->where('key_hash', $keyHash)
            ->with('transaction')
            ->first();
    }

    /** @param list<string> $relations
     * @return array{transaction: Transaction, replayed: bool}
     */
    private function replay(IdempotencyKey $existing, string $requestHash, array $relations): array
    {
        if (! hash_equals($existing->request_hash, $requestHash)) {
            throw new ConflictHttpException('Cette clé d’idempotence a déjà été utilisée avec un autre contenu.');
        }

        return ['transaction' => $existing->transaction->load($relations), 'replayed' => true];
    }
}
