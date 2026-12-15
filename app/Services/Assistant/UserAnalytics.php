<?php

namespace App\Services\Assistant;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas de solo lectura sobre los usuarios del sistema (administradores, encargados y cajeros).
 * Nunca devuelve correos, contraseñas ni otros datos personales.
 */
class UserAnalytics
{
    private const ROLE_LABELS = ['admin' => 'Administrador', 'manager' => 'Encargado', 'cashier' => 'Cajero'];

    public function __construct(
        private int $branchId,
        private bool $shareNames = true,
    ) {}

    /** @return array<int,array<string,mixed>> */
    public function list(?string $role = null, bool $activeOnly = false): array
    {
        return $this->users($role, $activeOnly, null)
            ->map(fn (User $u) => $this->describe($u))
            ->values()
            ->all();
    }

    /**
     * Ventas completadas de cada usuario en el periodo. Incluye a los usuarios sin ventas (con ceros),
     * para poder responder "Jorge no vendió nada ayer" con datos y no por falta de información.
     *
     * @return array{users:array<int,array<string,mixed>>,note?:string}
     */
    public function salesByUser(string $from, string $to, ?string $name = null, ?string $role = null): array
    {
        $users = $this->users($role, false, $name);

        $totals = DB::table('sales')
            ->selectRaw('user_id, COUNT(*) as sales_count, COALESCE(SUM(total), 0) as total, SUM(CASE WHEN discount_amount > 0 THEN 1 ELSE 0 END) as discount_count, COALESCE(SUM(discount_amount), 0) as discount_total')
            ->where('branch_id', $this->branchId)
            ->where('status', 'completed')
            ->whereBetween('issue_date', [$from, $to])
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $rows = $users->map(function (User $u) use ($totals) {
            $t = $totals->get($u->id);
            $count = (int) ($t->sales_count ?? 0);
            $total = round((float) ($t->total ?? 0), 2);

            return $this->describe($u) + [
                'sales_count' => $count,
                'total_sales_pen' => $total,
                'average_ticket_pen' => $count > 0 ? round($total / $count, 2) : 0.0,
                'sales_with_discount_count' => (int) ($t->discount_count ?? 0),
                'discounts_total_pen' => round((float) ($t->discount_total ?? 0), 2),
            ];
        })->sortByDesc('total_sales_pen')->values()->all();

        $result = ['users' => $rows];
        if ($rows === []) {
            $result['note'] = 'No hay usuarios con ese nombre o rol en esta sucursal.';
        }

        return $result;
    }

    /** @return Collection<int,User> */
    private function users(?string $role, bool $activeOnly, ?string $name): Collection
    {
        return User::query()
            ->where('branch_id', $this->branchId)
            ->when($role && isset(self::ROLE_LABELS[$role]), fn ($q) => $q->where('role', $role))
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->when($name !== null && trim($name) !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(trim($name), '%_\\').'%'))
            ->orderBy('name')
            ->limit(50)
            ->get();
    }

    /** @return array<string,mixed> */
    private function describe(User $u): array
    {
        $label = self::ROLE_LABELS[$u->role->value] ?? $u->role->value;

        return [
            'name' => $this->shareNames ? $u->name : "{$label} #{$u->id}",
            'role' => $label,
            'active' => (bool) $u->is_active,
        ];
    }
}