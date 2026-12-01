<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Configuración del asistente de IA (una sola fila). El token se guarda cifrado desde el modelo.
        Schema::create('ai_settings', function (Blueprint $t) {
            $t->id();
            $t->string('preset', 30)->default('custom');
            $t->enum('driver', ['anthropic', 'openai_compatible'])->default('openai_compatible');
            $t->string('base_url');
            $t->text('api_key')->nullable();
            $t->string('model');
            $t->unsignedInteger('max_tokens')->default(1024);
            $t->decimal('temperature', 3, 2)->nullable();
            $t->enum('max_tokens_param', ['max_tokens', 'max_completion_tokens', 'none'])->default('max_tokens');
            $t->json('extra_headers')->nullable();
            $t->boolean('share_customer_names')->default(true);
            $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('ai_settings'); }
};
