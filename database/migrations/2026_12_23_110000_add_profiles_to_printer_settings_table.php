<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Dos impresoras: una para los tickets y otra para los stickers, cada una con su conexión, lenguaje y rollo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('printer_settings', function (Blueprint $table) {
            $table->string('purpose', 10)->default('receipt');             // receipt: tickets · label: stickers
            $table->string('roll', 12)->nullable();                        // rollo elegido de la lista (referencia)
            $table->unsignedTinyInteger('label_cols')->default(1);         // stickers por fila
            $table->decimal('label_col_gap', 4, 1)->default(0);            // mm entre columnas
            $table->string('media_type', 10)->default('gap');              // gap | mark | continuous
            $table->unsignedSmallInteger('dpi')->default(203);
            $table->unsignedTinyInteger('density')->default(8);            // oscuridad 0-15
            $table->unsignedTinyInteger('speed')->default(4);              // pulgadas por segundo
            $table->decimal('offset_x', 4, 1)->default(0);                 // mm, para corregir un sticker corrido
            $table->decimal('offset_y', 4, 1)->default(0);
        });

        // Medidas con medio milímetro (por ejemplo 2.5 mm entre stickers)
        Schema::table('printer_settings', function (Blueprint $table) {
            $table->decimal('label_width', 5, 1)->default(50)->change();
            $table->decimal('label_height', 5, 1)->default(30)->change();
            $table->decimal('label_gap', 4, 1)->default(2)->change();
        });

        // Lo que ya estaba configurado es la impresora de tickets, salvo que se hubiera marcado como de stickers
        DB::table('printer_settings')->update(['purpose' => 'receipt']);
        DB::table('printer_settings')->where('language', 'tspl')->update(['purpose' => 'label']);

        Schema::table('printer_settings', function (Blueprint $table) {
            $table->unique('purpose');
        });
    }

    public function down(): void
    {
        Schema::table('printer_settings', function (Blueprint $table) {
            $table->dropUnique(['purpose']);
            $table->dropColumn(['purpose', 'roll', 'label_cols', 'label_col_gap', 'media_type', 'dpi', 'density', 'speed', 'offset_x', 'offset_y']);
        });
    }
};
