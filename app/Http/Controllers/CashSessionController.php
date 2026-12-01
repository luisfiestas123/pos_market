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
        $session = $this->cash->currentFor($request->user());
        abort_unless($session, 404);

        $d = $request->validated();
        $this->cash->addMovement($session, $d['type'], (float) $d['amount'], $d['concept']);

        return back()->with('status', 'Movimiento registrado.');
    }

    public function close(CloseCashRequest $request): RedirectResponse
    {
        $session = $this->cash->currentFor($request->user());
        abort_unless($session, 404);

        $closed = $this->cash->close($session, (float) $request->validated('closing_amount'), $request->validated('notes'));

        $diff = (float) $closed->difference;
        $msg = $diff == 0.0 ? 'Caja cerrada sin diferencias.' : sprintf('Caja cerrada con %s de S/ %.2f.', $diff > 0 ? 'sobrante' : 'faltante', abs($diff));

        return redirect()->route('cash.index')->with('status', $msg);
    }
}
