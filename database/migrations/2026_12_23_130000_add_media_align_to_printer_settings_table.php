<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('printer_settings', function (Blueprint $table) {
            // Dónde queda el rollo en la impresora: left (pegado al lado izquierdo) o center (con las guías al centro)
            $table->string('media_align', 6)->default('left');
            $table->unsignedSmallInteger('head_width')->default(104); // ancho que imprime el cabezal, en mm
        });
    }

    public function down(): void
    {
        Schema::table('printer_settings', function (Blueprint $table) {
            $table->dropColumn(['media_align', 'head_width']);
        });
    }
};
