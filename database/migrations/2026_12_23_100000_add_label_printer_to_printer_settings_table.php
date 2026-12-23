<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('printer_settings', function (Blueprint $table) {
            $table->string('language', 8)->default('escpos');              // escpos: ticketera · tspl: impresora de stickers
            $table->unsignedSmallInteger('label_width')->default(76);      // mm
            $table->unsignedSmallInteger('label_height')->default(50);     // mm
            $table->unsignedTinyInteger('label_gap')->default(2);          // mm entre sticker y sticker
            $table->boolean('label_rotate')->default(false);               // girar 180° si sale de cabeza
        });
    }

    public function down(): void
    {
        Schema::table('printer_settings', function (Blueprint $table) {
            $table->dropColumn(['language', 'label_width', 'label_height', 'label_gap', 'label_rotate']);
        });
    }
};
