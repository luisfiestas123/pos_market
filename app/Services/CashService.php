<?php

namespace App\Services;

use App\Exceptions\SaleException;
use App\Models\CashSession;
use App\Models\OrderPayment;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CashService
{
    public function currentFor(User $user): ?CashSession
    {
        return CashSession::open()
            ->where('branch_id', $user->branch_id)
            ->where('user_id', $user->id)
            ->first();
    }

    public function open(User $user, float $openingAmount): CashSession
    {
        return DB::transaction(function () use ($user, $openingAmount) {
            // Bloquea al usuario: un doble clic (o dos pestañas) no puede abrir dos cajas
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($this->currentFor($user)) {
                throw new SaleException('Ya tienes una caja abierta.');
            }

            return CashSession::create([
                'branch_id' => $user->branch_id,
                'user_id' => $user->id,
                'opening_amount' => $openingAmount,
                'opened_at' => now(),
            ]);
        });
    }

    /** Caja abierta del usuario, bloqueada hasta terminar la transacción: no se puede cerrar a mitad de una venta. */
    public function lockCurrentFor(User $user): ?CashSession
    {
        $session = $this->currentFor($user);

        return $session ? $this->lockIfOpen($session->id) : null;
    }

    private function lockIfOpen(int $id): ?CashSession
    {
        $session = CashSession::whereKey($id)->lockForUpdate()->first();

        return $session?->isOpen() ? $session : null;
    }

    /**
     * Efectivo que sale de la caja al anular una venta. Debe llamarse dentro de una transacción.
     * Si la caja de la venta sigue abierta no hay nada que anotar: el resumen ya excluye las ventas anuladas.
     * Si ya se cerró, se anota un egreso en la caja abierta de quien anula, del cajero de la venta
     * o en la única caja abierta de la sucursal.
     *
     * @return bool false si había efectivo por devolver y no hay una caja abierta donde anotarlo
     */
    public function registerVoidRefund(Sale $sale, ?int $userId): bool
    {
        return $this->refundCash(
            (float) $sale->payments()->where('method', 'cash')->sum('amount'), $sale->cash_session_id, $sale->branch_id, $userId, $sale->user_id,
            "Devolución por anulación de {$sale->full_number} (venta de una caja ya cerrada)",
        );
    }

    /** Lo mismo para cualquier cobro en efectivo. $sessionId es la caja donde entró el dinero. */
    public function refundCash(float $amount, ?int $sessionId, int $branchId, ?int $userId, ?int $cashierId, string $concept): bool
    {
        $amount = round($amount, 2);
        if ($amount <= 0 || ! $sessionId || $this->lockIfOpen($sessionId)) {
            return true;
        }

        $open = CashSession::open()->where('branch_id', $branchId)->orderBy('id')->get(['id', 'user_id']);
        $candidate = $open->firstWhere('user_id', $userId)
            ?? $open->firstWhere('user_id', $cashierId)
            ?? ($open->count() === 1 ? $open->first() : null);

        $session = $candidate ? $this->lockIfOpen($candidate->id) : null;
        if (! $session) {
            return false;
        }

        $session->movements()->create([
            'type' => 'expense',
            'amount' => $amount,
            'concept' => $concept,
        ]);

        return true;
    }

    /** @return array{opening:float,cash_sales:float,other_sales:array<string,float>,order_cash:float,order_other:array<string,float>,income:float,expense:float,expected:float,sales_count:int} */
    public function summary(CashSession $session): array
    {
        $payments = SalePayment::query()
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sales.cash_session_id', $session->id)
            ->where('sales.status', 'completed')
            ->select('sale_payments.method', DB::raw('SUM(sale_payments.amount) as total'))
            ->groupBy('sale_payments.method')
            ->pluck('total', 'method');

        $cash = round((float) ($payments['cash'] ?? 0), 2);
        $other = $payments->except('cash')->map(fn ($v) => round((float) $v, 2))->all();

        // Adelantos y abonos de pedidos
        $orders = OrderPayment::valid()->where('cash_session_id', $session->id)
            ->select('method', DB::raw('SUM(amount) as total'))->groupBy('method')->toBase()->pluck('total', 'method');
        $orderCash = round((float) ($orders['cash'] ?? 0), 2);

        $income = (float) $session->movements()->where('type', 'income')->sum('amount');
        $expense = (float) $session->movements()->where('type', 'expense')->sum('amount');

        return [
            'opening' => (float) $session->opening_amount,
            'cash_sales' => $cash,
            'other_sales' => $other,
            'order_cash' => $orderCash,
            'order_other' => $orders->except('cash')->map(fn ($v) => round((float) $v, 2))->all(),
            'income' => $income,
            'expense' => $expense,
            'expected' => round((float) $session->opening_amount + $cash + $orderCash + $income - $expense, 2),
            'sales_count' => $session->sales()->where('status', 'completed')->count(),
        ];
    }

    public function addMovement(CashSession $session, string $type, float $amount, string $concept): void
    {
        DB::transaction(function () use ($session, $type, $amount, $concept) {
            $session = $this->lockIfOpen($session->id) ?? throw new SaleException('La caja ya está cerrada.');
            $session->movements()->create(compact('type', 'amount', 'concept'));
        });
    }

    public function close(CashSession $session, float $counted, ?string $notes = null): CashSession
    {
        return DB::transaction(function () use ($session, $counted, $notes) {
            // Se relee con bloqueo: un segundo cierre no puede cambiar el primero, ni quedar fuera una venta en curso
            $session = $this->lockIfOpen($session->id) ?? throw new SaleException('La caja ya está cerrada.');

            $expected = $this->summary($session)['expected'];
            $session->update([
                'expected_amount' => $expected,
                'closing_amount' => $counted,
                'difference' => round($counted - $expected, 2),
                'closed_at' => now(),
                'notes' => $notes,
            ]);

            return $session;
        });
    }
}
