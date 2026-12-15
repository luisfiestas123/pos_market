<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TYPES = ['purchase', 'sale', 'adjustment_in', 'adjustment_out', 'sale_void', 'transfer_in', 'transfer_out'];

    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('wholesale_price', 12, 4)->nullable()->after('sale_price'); // incluye IGV; null = sin precio por mayor
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('is_wholesale')->default(false);
        });
        Schema::table('sale_items', function (Blueprint $table) {
            $table->string('price_type', 10)->default('normal');    // normal | wholesale | special
            $table->decimal('list_price', 12, 4)->nullable();       // precio que correspondía, si se cambió a mano
        });
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->enum('type', [...self::TYPES, 'production'])->change();
        });
    }

    public function down(): void
    {
        DB::table('inventory_movements')->where('type', 'production')->update(['type' => 'adjustment_in']);
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->enum('type', self::TYPES)->change();
        });
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn(['price_type', 'list_price']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('is_wholesale'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('wholesale_price'));
    }
};
