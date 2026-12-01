<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->decimal('opening_amount', 12, 2)->default(0);
            $t->decimal('expected_amount', 12, 2)->nullable();
            $t->decimal('closing_amount', 12, 2)->nullable();
            $t->decimal('difference', 12, 2)->nullable();
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['branch_id', 'closed_at']);
        });

        Schema::create('cash_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cash_session_id')->constrained()->cascadeOnDelete();
            $t->enum('type', ['income', 'expense']);
            $t->decimal('amount', 12, 2);
            $t->string('concept');
            $t->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_sessions');
    }
};
