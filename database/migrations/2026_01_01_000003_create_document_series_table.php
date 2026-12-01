<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('document_series', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->enum('document_type', ['ticket', 'boleta', 'factura', 'nota_credito', 'nota_debito']);
            $t->string('series', 4);                 // B001, F001, T001
            $t->unsignedInteger('correlative')->default(0); // último emitido
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['branch_id', 'document_type', 'series']);
        });
    }
    public function down(): void { Schema::dropIfExists('document_series'); }
};
