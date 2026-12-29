<?php

namespace App\Models;

use Database\Factories\ReceivableFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['original_amount', 'outstanding_amount', 'status', 'due_at', 'closed_at'])]
class Receivable extends Model
{
    /** @use HasFactory<ReceivableFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $receivable): void {
            $receivable->public_id ??= (string) Str::uuid();
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<Shop, $this> */
    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'original_amount' => 'integer',
            'outstanding_amount' => 'integer',
            'due_at' => 'date',
            'closed_at' => 'datetime',
        ];
    }
}
