<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('receivables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->foreignId('transaction_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('public_id')->unique();
            $table->unsignedBigInteger('original_amount');
            $table->unsignedBigInteger('outstanding_amount');
            $table->string('status', 16);
            $table->date('due_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'shop_id', 'status']);
            $table->index(['tenant_id', 'customer_id', 'status']);
        });

        DB::table('transactions')
            ->whereIn('type', ['retail_sale', 'wholesale_sale'])
            ->orderBy('id')
            ->eachById(function (object $transaction): void {
                DB::table('receivables')->insert([
                    'tenant_id' => $transaction->tenant_id,
                    'shop_id' => $transaction->shop_id,
                    'transaction_id' => $transaction->id,
                    'customer_id' => $transaction->customer_id,
                    'public_id' => (string) Str::uuid(),
                    'original_amount' => $transaction->total_amount,
                    'outstanding_amount' => $transaction->total_amount,
                    'status' => (int) $transaction->total_amount === 0 ? 'paid' : 'open',
                    'closed_at' => (int) $transaction->total_amount === 0 ? $transaction->confirmed_at : null,
                    'created_at' => $transaction->created_at,
                    'updated_at' => $transaction->updated_at,
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receivables');
    }
};
