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
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('kind', 24)->default('settlement')->after('direction');
            $table->string('refund_reason', 500)->nullable()->after('external_reference');
            $table->index(['transaction_id', 'kind', 'direction'], 'payments_transaction_kind_direction_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_transaction_kind_direction_index');
            $table->dropColumn(['kind', 'refund_reason']);
        });
    }
};
