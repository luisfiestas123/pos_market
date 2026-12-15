<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->string('status', 20);                        // quote | confirmed | in_progress | ready | delivered | cancelled
            $table->decimal('total', 12, 2);
            $table->decimal('owed_total', 12, 2)->default(0);    // lo que el cliente debe pagar en total (0 en cotización)
            $table->decimal('paid_amount', 12, 2)->default(0);   // suma de los pagos no anulados
            $table->date('promised_date')->nullable();           // entrega prometida
            $table->date('payment_due_date')->nullable();        // fecha límite del saldo
            $table->text('notes')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->decimal('delivered_quantity', 12, 3)->default(0);
            $table->decimal('unit_price', 12, 2);                // con IGV; no cambia si luego se edita el producto
            $table->string('price_type', 10)->default('normal');
            $table->decimal('list_price', 12, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('method', 10);
            $table->decimal('amount', 12, 2);
            $table->string('reference', 100)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason')->nullable();
            $table->timestamps();
        });

        // Cada entrega es una venta: descuenta stock y aparece en los reportes
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('sale_items', function (Blueprint $table) {
            $table->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('order_item_id'));
        Schema::table('sales', fn (Blueprint $table) => $table->dropConstrainedForeignId('order_id'));
        Schema::dropIfExists('order_payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
