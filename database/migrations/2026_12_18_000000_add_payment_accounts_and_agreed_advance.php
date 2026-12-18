<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Yape, Plin y cuentas de banco donde el negocio recibe dinero
        Schema::create('payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('method', 10);            // yape, plin o transfer
            $table->string('label', 60)->nullable(); // «Cuenta BCP Soles»
            $table->string('number', 40);
            $table->string('cci', 25)->nullable();
            $table->string('holder', 120);
            $table->string('use_for', 10)->default('both'); // advance, balance o both
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('companies', fn (Blueprint $table) => $table->json('order_messages')->nullable());
        Schema::table('order_payments', fn (Blueprint $table) => $table->foreignId('payment_account_id')->nullable()->constrained()->nullOnDelete());
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('advance_agreed', 12, 2)->nullable();  // lo que se acordó con el cliente, aunque todavía no lo pague
            $table->decimal('advance_percent', 5, 2)->nullable();
            $table->string('ship_code', 100)->nullable();          // guía o clave de recojo
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['advance_agreed', 'advance_percent', 'ship_code']));
        Schema::table('order_payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('payment_account_id'));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('order_messages'));
        Schema::dropIfExists('payment_accounts');
    }
};
