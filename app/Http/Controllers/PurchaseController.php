<?php

namespace App\Http\Controllers;

use App\Http\Requests\PurchaseRequest;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class PurchaseController extends Controller
{
    public function __construct(private PurchaseService $purchases) {}

    public function index(Request $request): View
    {
        $purchases = Purchase::with('supplier', 'user')
            ->where('branch_id', $request->user()->branch_id)
            ->latest('purchase_date')->latest('id')
            ->paginate(20);

        return view('purchases.index', compact('purchases'));
    }

    public function create(): View
    {
        return view('purchases.create', [
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(),
            'products' => Product::active()->orderBy('name')->get(['id', 'code', 'name', 'cost_price']),
        ]);
    }

    public function store(PurchaseRequest $request): RedirectResponse
    {
        $purchase = $this->purchases->register($request->validated(), $request->user());

        return redirect()->route('purchases.show', $purchase)->with('status', 'Compra registrada y stock actualizado.');
    }

    public function show(Request $request, Purchase $purchase): View
    {
        $this->authorizeBranch($request, $purchase);

        return view('purchases.show', ['purchase' => $purchase->load('items.product', 'supplier', 'user')]);
    }

    public function void(Request $request, Purchase $purchase): RedirectResponse
    {
        $this->authorizeBranch($request, $purchase);

        try {
            $this->purchases->void($purchase, $request->user());
        } catch (RuntimeException|InsufficientStockException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'Compra anulada y stock revertido.');
    }

    /** Solo se ven y anulan compras de la propia sucursal. */
    private function authorizeBranch(Request $request, Purchase $purchase): void
    {
        abort_unless($purchase->branch_id === $request->user()->branch_id, 404);
    }
}
