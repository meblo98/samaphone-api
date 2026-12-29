<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->foreignId('transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('public_id')->unique();
            $table->string('direction', 8);
            $table->string('method', 24);
            $table->unsignedBigInteger('amount');
            $table->string('external_reference', 160)->nullable();
            $table->char('idempotency_key_hash', 64);
            $table->char('request_hash', 64);
            $table->timestamp('paid_at')->useCurrent();
            $table->timestamps();

            $table->unique(['tenant_id', 'shop_id', 'actor_user_id', 'idempotency_key_hash']);
            $table->index(['tenant_id', 'shop_id', 'transaction_id', 'paid_at']);
            $table->index(['transaction_id', 'direction']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
