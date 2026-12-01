<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Lo que el cliente entregó y el vuelto devuelto (sale_payments guarda solo lo efectivamente cobrado)
        Schema::table('sales', function (Blueprint $t) {
            $t->decimal('received_amount', 12, 2)->default(0)->after('paid_amount');
            $t->decimal('change_amount', 12, 2)->default(0)->after('received_amount');
        });

        DB::table('sales')->update(['received_amount' => DB::raw('total')]); // ventas anteriores: sin vuelto registrado
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $t) {
            $t->dropColumn(['received_amount', 'change_amount']);
        });
    }
};
