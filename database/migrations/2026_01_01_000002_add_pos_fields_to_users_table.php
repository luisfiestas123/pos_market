<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('branch_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $t->enum('role', ['admin', 'manager', 'cashier'])->default('cashier')->after('email');
            $t->boolean('is_active')->default(true)->after('role');
        });
    }
    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('branch_id');
            $t->dropColumn(['role', 'is_active']);
        });
    }
};
