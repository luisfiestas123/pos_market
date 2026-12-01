<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 50)->unique();
            $t->string('barcode', 50)->nullable()->index();
            $t->string('name')->index();
            $t->string('unit_code', 4)->default('NIU');       // Catálogo 03 SUNAT
            $t->string('igv_affectation', 2)->default('10');  // Catálogo 07: 10 gravado, 20 exonerado, 30 inafecto
            $t->decimal('cost_price', 12, 4)->default(0);
            $t->decimal('sale_price', 12, 4);                 // incluye IGV
            $t->decimal('min_stock', 12, 3)->default(0);
            $t->boolean('track_stock')->default(true);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('product_stocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->decimal('quantity', 12, 3)->default(0);
            $t->timestamps();
            $t->unique(['product_id', 'branch_id']);
        });

        // Kardex
        Schema::create('inventory_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->enum('type', ['purchase', 'sale', 'adjustment_in', 'adjustment_out', 'sale_void', 'transfer_in', 'transfer_out']);
            $t->decimal('quantity', 12, 3);                   // siempre positivo; el tipo define el signo
            $t->decimal('stock_after', 12, 3);
            $t->decimal('unit_cost', 12, 4)->nullable();
            $t->nullableMorphs('reference');                  // Sale, Purchase, etc.
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->index(['product_id', 'branch_id', 'created_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('product_stocks');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
