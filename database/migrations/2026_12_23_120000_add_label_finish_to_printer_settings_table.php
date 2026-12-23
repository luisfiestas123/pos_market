<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('printer_settings', function (Blueprint $table) {
            // Qué hace la impresora de stickers al terminar: tear (dejar para arrancar), cut (cortar cada uno),
            // batch (cortar al final de cada producto), peel (despegar) o none
            $table->string('label_finish', 10)->default('tear');
        });
    }

    public function down(): void
    {
        Schema::table('printer_settings', function (Blueprint $table) {
            $table->dropColumn('label_finish');
        });
    }
};
