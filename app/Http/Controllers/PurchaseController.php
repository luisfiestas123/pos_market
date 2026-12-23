<?php

namespace App\Http\Controllers;

use App\Http\Requests\PurchaseRequest;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Illuminate\Http\JsonResponse;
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
            ->when(trim($request->string('q')->toString()) !== '', function ($q) use ($request) {
                $like = '%'.addcslashes(trim($request->string('q')->toString()), '%_\\').'%';
                $q->where(fn ($w) => $w->where('document_number', 'like', $like)->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like)->orWhere('ruc', 'like', $like)));
            })
            ->when(in_array($request->query('status'), ['received', 'voided'], true), fn ($q) => $request->query('status') === 'voided' ? $q->where('status', 'voided') : $q->where('status', '!=', 'voided'))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('from')), fn ($q) => $q->whereDate('purchase_date', '>=', $request->query('from')))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('to')), fn ($q) => $q->whereDate('purchase_date', '<=', $request->query('to')))
            ->latest('purchase_date')->latest('id')
            ->paginate(20)->withQueryString();

        return view('purchases.index', compact('purchases'));
    }

    public function create(Request $request): View
    {
        // Si el formulario volvió con errores se conservan las líneas ya escritas
        $old = collect($request->old('items', []));
        $names = Product::whereIn('id', $old->pluck('product_id')->filter())->get(['id', 'code', 'name'])->keyBy('id');
        $rows = $old->map(fn ($row) => [
            'product_id' => $names->has($row['product_id'] ?? null) ? (int) $row['product_id'] : '',
            'label' => ($p = $names->get($row['product_id'] ?? null)) ? "{$p->code} · {$p->name}" : '',
            'quantity' => (float) ($row['quantity'] ?? 1),
            'unit_cost' => (float) ($row['unit_cost'] ?? 0),
        ])->values();

        return view('purchases.create', [
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(),
            'rows' => $rows,
        ]);
    }

    /** Buscador de productos de la compra: primero la coincidencia exacta (lector de códigos). */
    public function products(Request $request): JsonResponse
    {
        $term = trim($request->string('q')->toString());
        if ($term === '') {
            return response()->json([]);
        }

        return response()->json(Product::active()
            ->search($term)
            ->bestMatchFirst($term)
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'code', 'barcode', 'name', 'cost_price'])
            ->map(fn (Product $p) => [
                'id' => $p->id, 'code' => $p->code, 'barcode' => $p->barcode,
                'name' => $p->name, 'cost_price' => (float) $p->cost_price,
            ]));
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
