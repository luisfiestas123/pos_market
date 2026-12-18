<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Moto o piezas que deja un cliente en el taller
        Schema::create('workshop_intakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained();              // quién recibió
            $table->string('kind', 10);                               // bike | parts
            $table->string('bike', 100)->nullable();
            $table->string('plate', 15)->nullable();
            $table->text('notes')->nullable();
            $table->json('photos')->nullable();
            $table->string('status', 10)->default('inside');          // inside | out | voided
            $table->timestamp('out_at')->nullable();
            $table->foreignId('out_user_id')->nullable()->constrained('users'); // quién cerró la salida, o anuló
            $table->string('out_notes', 300)->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
        });

        // Cada accesorio: cómo entró y cómo salió
        Schema::create('workshop_intake_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workshop_intake_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();              // quién lo anotó
            $table->string('name', 80);
            $table->unsignedInteger('quantity');                      // 0 = no lo trajo
            $table->string('condition', 10)->nullable();              // ok | scratched | broken
            $table->string('notes', 150)->nullable();
            $table->unsignedInteger('out_quantity')->nullable();      // null = falta revisar
            $table->string('out_notes', 150)->nullable();
            $table->foreignId('out_user_id')->nullable()->constrained('users');
            $table->timestamp('out_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_intake_items');
        Schema::dropIfExists('workshop_intakes');
    }
};
