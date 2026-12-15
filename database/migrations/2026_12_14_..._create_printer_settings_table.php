<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printer_settings', function (Blueprint $table) {
            $table->id();
            $table->string('connection', 12)->default('network');   // network | windows | serial
            $table->string('host', 100)->nullable();                // IP o nombre en la red
            $table->unsignedInteger('port')->default(9100);
            $table->string('share_name', 100)->nullable();          // nombre con el que Windows comparte la impresora
            $table->string('device', 100)->nullable();              // COM3, LPT1, /dev/usb/lp0...
            $table->unsignedInteger('baud')->default(9600);
            $table->string('paper', 10)->default('80');             // 58 | 80 | custom
            $table->unsignedSmallInteger('columns')->default(48);   // caracteres por línea (letra normal)
            $table->unsignedSmallInteger('dots')->default(576);     // puntos de ancho imprimible
            $table->string('codepage', 10)->default('cp858');       // cp858 | cp850 | cp437 | cp1252 | ascii
            $table->string('cut_mode', 10)->default('partial');     // partial | full | none
            $table->unsignedTinyInteger('feed_before_cut')->default(3);
            $table->unsignedTinyInteger('copies')->default(1);      // copias del comprobante de venta
            $table->boolean('auto_print_receipt')->default(false);  // imprimir solo al cobrar (se usa en la fase siguiente)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printer_settings');
    }
};