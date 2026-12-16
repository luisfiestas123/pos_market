<?php

namespace App\Http\Controllers;

use App\Exceptions\SaleException;
use App\Http\Requests\CashMovementRequest;
use App\Http\Requests\CloseCashRequest;
use App\Http\Requests\OpenCashRequest;
use App\Models\CashSession;
use App\Services\CashService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CashSessionController extends Controller
{
    public function __construct(private CashService $cash) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $current = $this->cash->currentFor($user);

        $history = CashSession::with('user')
            ->where('branch_id', $user->branch_id)
            ->whereNotNull('closed_at')
            ->when($user->role->value === 'cashier', fn ($q) => $q->where('user_id', $user->id))
            ->latest('closed_at')->limit(15)->get();

        return view('cash.index', [
            'current' => $current,
            'summary' => $current ? $this->cash->summary($current->load('movements')) : null,
            'history' => $history,
            'carryOver' => $current ? 0 : $this->cash->carryOver($user),
        ]);
    }

    public function open(OpenCashRequest $request): RedirectResponse
    {
        try {
            $this->cash->open($request->user(), (float) $request->validated('opening_amount'));
        } catch (SaleException $e) {
            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('pos.index')->with('status', 'Caja abierta.');
    }

    public function movement(CashMovementRequest $request): RedirectResponse
    {
        $d = $request->validated();

        try {
            $session = $this->cash->currentFor($request->user()) ?? throw new SaleException('No tienes una caja abierta.');
            $this->cash->addMovement($session, $d['type'], (float) $d['amount'], $d['concept']);
        } catch (SaleException $e) {
            return redirect()->route('cash.index')->withErrors($e->getMessage());
        }

        return back()->with('status', 'Movimiento registrado.');
    }

    public function close(CloseCashRequest $request): RedirectResponse
    {
        try {
            $session = $this->cash->currentFor($request->user()) ?? throw new SaleException('La caja ya está cerrada.');
            $left = $request->validated('left_amount');
            $closed = $this->cash->close($session, (float) $request->validated('closing_amount'), $request->validated('notes'), $left === null ? null : (float) $left);
        } catch (SaleException $e) {
            return redirect()->route('cash.index')->withErrors($e->getMessage());
        }

        $diff = (float) $closed->difference;
        $msg = $diff == 0.0 ? 'Caja cerrada sin diferencias.' : sprintf('Caja cerrada con %s de S/ %.2f.', $diff > 0 ? 'sobrante' : 'faltante', abs($diff));

        if ($closed->left_amount !== null) {
            $msg .= sprintf(' Retira S/ %.2f y deja S/ %.2f para mañana.', $closed->closing_amount - $closed->left_amount, $closed->left_amount);
        }

        return redirect()->route('cash.index')->with('status', $msg);
    }
}
