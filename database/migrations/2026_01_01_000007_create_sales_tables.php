<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('cash_session_id')->nullable()->constrained()->nullOnDelete();

            // Comprobante
            $t->enum('document_type', ['ticket', 'boleta', 'factura', 'nota_credito', 'nota_debito']);
            $t->string('series', 4);
            $t->unsignedInteger('number');
            $t->date('issue_date');
            $t->time('issue_time');
            $t->string('currency', 3)->default('PEN');

            // Totales
            $t->decimal('taxable_amount', 12, 2)->default(0);   // op. gravadas
            $t->decimal('exonerated_amount', 12, 2)->default(0);
            $t->decimal('unaffected_amount', 12, 2)->default(0);
            $t->decimal('discount_amount', 12, 2)->default(0);
            $t->decimal('igv_amount', 12, 2)->default(0);
            $t->decimal('total', 12, 2);

            $t->enum('status', ['completed', 'voided'])->default('completed');
            $t->enum('payment_condition', ['cash', 'credit'])->default('cash');
            $t->decimal('paid_amount', 12, 2)->default(0);
            $t->text('notes')->nullable();

            // SUNAT
            $t->enum('sunat_status', ['not_applicable', 'pending', 'accepted', 'rejected', 'error'])->default('not_applicable');
            $t->string('sunat_code', 10)->nullable();
            $t->text('sunat_message')->nullable();
            $t->string('hash')->nullable();
            $t->string('xml_path')->nullable();
            $t->string('cdr_path')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->unsignedTinyInteger('send_attempts')->default(0);

            $t->timestamp('voided_at')->nullable();
            $t->string('void_reason')->nullable();
            $t->timestamps();

            $t->unique(['document_type', 'series', 'number']);
            $t->index(['issue_date', 'branch_id']);
            $t->index('sunat_status');
        });

        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            // Snapshot: el comprobante no cambia si luego editas el producto
            $t->string('description');
            $t->string('unit_code', 4)->default('NIU');
            $t->string('igv_affectation', 2)->default('10');
            $t->decimal('quantity', 12, 3);
            $t->decimal('unit_price', 12, 4);   // con IGV
            $t->decimal('unit_value', 12, 4);   // sin IGV
            $t->decimal('unit_cost', 12, 4)->default(0);
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('taxable_base', 12, 2);
            $t->decimal('igv', 12, 2);
            $t->decimal('total', 12, 2);
            $t->timestamps();
        });

        Schema::create('sale_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->enum('method', ['cash', 'card', 'yape', 'plin', 'transfer', 'other']);
            $t->decimal('amount', 12, 2);
            $t->string('reference')->nullable();
            $t->timestamps();
        });

        // Bitácora de comunicación con SUNAT
        Schema::create('sunat_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->string('action', 30);            // send, status, void
            $t->string('code', 10)->nullable();
            $t->text('message')->nullable();
            $t->boolean('success')->default(false);
            $t->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('sunat_logs');
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
