<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Anulaciones de comprobantes ya aceptados por SUNAT:
        //  - factura -> Comunicación de baja (RA)
        //  - boleta  -> Resumen diario con estado 3 (RC)
        Schema::create('sunat_void_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->enum('kind', ['voided', 'summary']);
            $t->string('identifier', 30);              // RA-20261127-1 / RC-20261127-1
            $t->date('send_date');
            $t->unsignedInteger('correlative');
            $t->string('reason');
            $t->enum('status', ['pending', 'sent', 'accepted', 'rejected', 'error'])->default('pending');
            $t->string('ticket')->nullable();
            $t->string('code', 10)->nullable();
            $t->text('message')->nullable();
            $t->string('xml_path')->nullable();
            $t->string('cdr_path')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamps();
            $t->unique(['kind', 'send_date', 'correlative']);
            $t->index(['sale_id', 'status']);
        });
    }
    public function down(): void { Schema::dropIfExists('sunat_void_requests'); }
};
