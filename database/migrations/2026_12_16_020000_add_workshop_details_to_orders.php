<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->boolean('is_urgent')->default(false));
        Schema::table('order_items', fn (Blueprint $table) => $table->string('notes', 300)->nullable()); // cómo lo quiere el cliente
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('notes'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('is_urgent'));
    }
};
