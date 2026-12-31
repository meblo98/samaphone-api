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
        Schema::table('shops', function (Blueprint $table): void {
            $table->string('contact_phone', 32)->nullable();
            $table->string('whatsapp', 32)->nullable();
            $table->string('email', 254)->nullable();
            $table->string('ninea', 40)->nullable();
            $table->string('rccm', 40)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('invoice_prefix', 16)->default('SMP');
            $table->unsignedTinyInteger('default_warranty_months')->default(0);
            $table->json('payment_methods')->nullable();
            $table->string('receipt_footer', 500)->nullable();
            $table->boolean('receipt_show_contact')->default(true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table): void {
            $table->dropColumn([
                'contact_phone', 'whatsapp', 'email', 'ninea', 'rccm', 'logo_path', 'invoice_prefix',
                'default_warranty_months', 'payment_methods', 'receipt_footer', 'receipt_show_contact',
            ]);
        });
    }
};
