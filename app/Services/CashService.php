<?php

namespace App\Services;

use App\Exceptions\SaleException;
use App\Models\CashSession;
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
        if ($this->currentFor($user)) {
            throw new SaleException('Ya tienes una caja abierta.');
        }

        return CashSession::create([
            'branch_id' => $user->branch_id,
            'user_id' => $user->id,
            'opening_amount' => $openingAmount,
            'opened_at' => now(),
        ]);
    }

    /** @return array{opening:float,cash_sales:float,other_sales:array<string,float>,income:float,expense:float,expected:float,sales_count:int} */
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

        $income = (float) $session->movements()->where('type', 'income')->sum('amount');
        $expense = (float) $session->movements()->where('type', 'expense')->sum('amount');

        return [
            'opening' => (float) $session->opening_amount,
            'cash_sales' => $cash,
            'other_sales' => $other,
            'income' => $income,
            'expense' => $expense,
            'expected' => round((float) $session->opening_amount + $cash + $income - $expense, 2),
            'sales_count' => $session->sales()->where('status', 'completed')->count(),
        ];
    }

    public function addMovement(CashSession $session, string $type, float $amount, string $concept): void
    {
        if (! $session->isOpen()) {
            throw new SaleException('La caja ya está cerrada.');
        }
        $session->movements()->create(compact('type', 'amount', 'concept'));
    }

    public function close(CashSession $session, float $counted, ?string $notes = null): CashSession
    {
        if (! $session->isOpen()) {
            throw new SaleException('La caja ya está cerrada.');
        }

        $expected = $this->summary($session)['expected'];
        $session->update([
            'expected_amount' => $expected,
            'closing_amount' => $counted,
            'difference' => round($counted - $expected, 2),
            'closed_at' => now(),
            'notes' => $notes,
        ]);

        return $session;
    }
}
