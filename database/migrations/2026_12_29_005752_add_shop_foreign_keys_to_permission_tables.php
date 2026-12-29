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
        Schema::table('roles', function (Blueprint $table): void {
            $table->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
        });

        Schema::table('model_has_roles', function (Blueprint $table): void {
            $table->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
        });

        Schema::table('model_has_permissions', function (Blueprint $table): void {
            $table->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('model_has_permissions', function (Blueprint $table): void {
            $table->dropForeign(['shop_id']);
        });

        Schema::table('model_has_roles', function (Blueprint $table): void {
            $table->dropForeign(['shop_id']);
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropForeign(['shop_id']);
        });
    }
};
