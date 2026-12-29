<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('subtotal_amount')->nullable()->after('reference');
            $table->unsignedBigInteger('discount_amount')->default(0)->after('subtotal_amount');
        });
        DB::table('transactions')->update(['subtotal_amount' => DB::raw('total_amount')]);
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('subtotal_amount')->nullable(false)->change();
        });

        Schema::table('transaction_items', function (Blueprint $table) {
            $table->unsignedBigInteger('discount_amount')->default(0)->after('unit_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['subtotal_amount', 'discount_amount']);
        });
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('discount_amount');
        });
    }
};
