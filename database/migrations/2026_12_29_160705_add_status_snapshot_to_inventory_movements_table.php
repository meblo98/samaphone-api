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
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable()->unique()->after('id');
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24)->nullable();
            $table->string('reason', 255)->nullable();
        });

        DB::table('inventory_movements')->whereNull('public_id')->orderBy('id')->eachById(function (object $movement): void {
            DB::table('inventory_movements')->where('id', $movement->id)->update(['public_id' => (string) Str::uuid()]);
        });

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->uuid('public_id')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropUnique('inventory_movements_public_id_unique');
            $table->dropColumn(['public_id', 'from_status', 'to_status', 'reason']);
        });
    }
};
