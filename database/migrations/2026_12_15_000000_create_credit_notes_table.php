<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Notas de crédito por el total de la venta. Van aparte de «sales» para no sumarse como ventas en los reportes.
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('series', 4);                      // FC01 (facturas) / BC01 (boletas)
            $table->unsignedInteger('number');
            $table->date('issue_date');
            $table->time('issue_time');
            $table->string('reason_code', 2);                 // Catálogo 09 SUNAT: 01, 02, 06
            $table->string('reason', 200);
            $table->string('status', 10)->default('pending'); // pending | accepted | rejected | error
            $table->boolean('uncertain')->default(false);     // un envío pudo llegar a SUNAT sin que tengamos la respuesta
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('code', 10)->nullable();
            $table->text('message')->nullable();
            $table->string('hash')->nullable();
            $table->string('xml_path')->nullable();
            $table->string('cdr_path')->nullable();
            $table->timestamps();
            $table->unique(['series', 'number']);
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');
    }
};
