<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('color', 40)->nullable();
            $table->uuid('variant_group')->nullable()->index(); // une los colores de un mismo modelo
            $table->text('fitment_text')->nullable();           // motos compatibles en texto, para el buscador
        });

        // Motos en las que entra cada producto
        Schema::create('product_fitments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('brand', 60)->nullable();
            $table->string('model', 80);
            $table->unsignedSmallInteger('year_from')->nullable();
            $table->unsignedSmallInteger('year_to')->nullable(); // vacío = hasta hoy
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_fitments');
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['variant_group']);
            $table->dropColumn(['color', 'variant_group', 'fitment_text']);
        });
    }
};
