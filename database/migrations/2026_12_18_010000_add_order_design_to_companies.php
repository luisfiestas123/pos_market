<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Colores, logo e imágenes del PDF del pedido y de la etiqueta de envío
        Schema::table('companies', fn (Blueprint $table) => $table->json('order_design')->nullable());
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('order_design'));
    }
};
