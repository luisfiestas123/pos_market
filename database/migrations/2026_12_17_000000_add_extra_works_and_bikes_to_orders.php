<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Trabajos de cada pieza: [{name, detail, price}]. El unit_price del pedido ya los incluye
        Schema::table('order_items', fn (Blueprint $table) => $table->json('extras')->nullable());
        Schema::table('sale_items', fn (Blueprint $table) => $table->json('extras')->nullable());

        Schema::table('orders', function (Blueprint $table) {
            $table->string('bike', 120)->nullable();       // moto que el cliente deja en el taller
            $table->string('bike_plate', 20)->nullable();
            $table->string('bike_notes', 500)->nullable(); // cómo llegó: rayones, piezas faltantes
            $table->date('bike_arrived_on')->nullable();
            $table->string('ship_to', 200)->nullable();    // ciudad y agencia
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['bike', 'bike_plate', 'bike_notes', 'bike_arrived_on', 'ship_to']));
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn('extras'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('extras'));
    }
};
