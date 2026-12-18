<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\PaymentAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Deja el sistema en blanco conservando el administrador que lo ejecuta.
 * Siempre se conservan: empresa, sucursales, series (hacen falta para operar), el usuario administrador
 * y las tablas técnicas de Laravel. Opcionalmente: categorías y proveedor de IA.
 * Todo lo demás (ventas, caja, compras, clientes, proveedores, kardex, productos, colas...) se vacía.
 */
class DatabaseReset
{
    /** Tablas técnicas que nunca se tocan. */
    private const TECHNICAL = ['migrations', 'sessions', 'cache', 'cache_locks', 'password_reset_tokens', 'personal_access_tokens'];

    /**
     * Solo si está habilitado en .env y ninguna empresa ha pasado nunca a SUNAT producción:
     * desde ese momento puede haber comprobantes reales, aunque luego se regrese a beta.
     */
    public static function allowed(): bool
    {
        return (bool) config('casamarket.allow_reset')
            && ! Company::where('sunat_env', 'production')->orWhereNotNull('production_since')->exists();
    }

    /** @return array{keep: string[], clear: string[]} */
    public function plan(bool $keepCategories, bool $keepAi): array
    {
        $keep = array_merge(self::TECHNICAL, [
            (new User)->getTable(), (new Company)->getTable(), (new Branch)->getTable(), (new DocumentSeries)->getTable(),
            (new PaymentAccount)->getTable(), // las cuentas de cobro son configuración de la empresa
        ]);
        if ($keepCategories) {
            $keep[] = (new Category)->getTable();
        }
        if ($keepAi) {
            $keep[] = (new AiSetting)->getTable();
        }

        $all = collect(Schema::getTables())->pluck('name')
            ->filter(fn ($t) => Schema::hasTable($t))->values()->all();
        $keep = array_values(array_intersect($keep, $all));

        return ['keep' => $keep, 'clear' => array_values(array_diff($all, $keep))];
    }

    /** Cantidad de filas por tabla que se borrarían (para mostrarlo antes de confirmar). */
    public function preview(bool $keepCategories, bool $keepAi): array
    {
        $rows = [];
        foreach ($this->plan($keepCategories, $keepAi)['clear'] as $table) {
            $rows[$table] = DB::table($table)->count();
        }

        return array_filter($rows);
    }

    public function run(User $admin, bool $keepCategories, bool $keepAi): array
    {
        $plan = $this->plan($keepCategories, $keepAi);

        Schema::disableForeignKeyConstraints();
        try {
            foreach ($plan['clear'] as $table) {
                DB::table($table)->truncate();
            }
            DB::table((new User)->getTable())->where('id', '!=', $admin->id)->delete();
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        // Imágenes de productos
        Storage::disk('public')->deleteDirectory('products');

        return $plan['clear'];
    }
}