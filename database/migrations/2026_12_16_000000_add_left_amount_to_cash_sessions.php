<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->decimal('left_amount', 12, 2)->nullable(); // efectivo que se deja en la caja para el día siguiente
        });
    }

    public function down(): void
    {
        Schema::table('cash_sessions', fn (Blueprint $table) => $table->dropColumn('left_amount'));
    }
};
