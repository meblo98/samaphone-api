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
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('incoming_amount')->default(0)->after('discount_amount');
            $table->unsignedBigInteger('outgoing_amount')->default(0)->after('incoming_amount');
            $table->string('balance_direction', 20)->default('none')->after('outgoing_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['incoming_amount', 'outgoing_amount', 'balance_direction']);
        });
    }
};
