<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('doc_type', 1)->default('1');   // Catálogo 06: 1 DNI, 6 RUC, 0 sin doc, 4 CE, 7 Pasaporte
            $t->string('doc_number', 15)->nullable()->index();
            $t->string('name');
            $t->string('address')->nullable();
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['doc_type', 'doc_number']);
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('ruc', 11)->nullable()->unique();
            $t->string('name');
            $t->string('contact')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customers');
    }
};
