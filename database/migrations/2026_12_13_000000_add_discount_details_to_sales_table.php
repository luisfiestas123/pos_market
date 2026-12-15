<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // sales.discount_amount y sale_items.discount ya existen; aquí solo se registra cómo se aplicó el descuento.
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('discount_type', 10)->nullable(); // amount | percent
            $table->decimal('discount_value', 10, 2)->nullable();
            $table->string('discount_reason', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_value', 'discount_reason']);
        });
    }
};