<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Datos del emisor (tu negocio) para SUNAT
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('ruc', 11)->unique();
            $t->string('legal_name');
            $t->string('trade_name')->nullable();
            $t->string('address');
            $t->string('ubigeo', 6);
            $t->string('department')->nullable();
            $t->string('province')->nullable();
            $t->string('district')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('logo_path')->nullable();
            // Credenciales SUNAT (cifradas desde el modelo)
            $t->string('sol_user')->nullable();
            $t->text('sol_password')->nullable();
            $t->string('certificate_path')->nullable();
            $t->text('certificate_password')->nullable();
            $t->enum('sunat_env', ['beta', 'production'])->default('beta');
            $t->decimal('igv_rate', 5, 2)->default(18.00);
            $t->timestamps();
        });

        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 4)->default('0000'); // codLocal SUNAT
            $t->string('name');
            $t->string('address')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('branches');
        Schema::dropIfExists('companies');
    }
};
