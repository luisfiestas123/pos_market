<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Http\Requests\StockAdjustmentRequest;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function __construct(private InventoryService $inventory) {}

    /** Stock actual por producto (con filtro de stock bajo). */
    public function index(Request $request): View
    {
        $branchId = $request->user()->branch_id;

        // La base de datos filtra, suma y pagina: así responde igual con miles de productos
        $query = Product::query()
            ->where('products.track_stock', true)
            ->leftJoin('product_stocks as ps', fn ($j) => $j->on('ps.product_id', '=', 'products.id')->where('ps.branch_id', $branchId))
            ->search($request->string('q')->toString())
            ->when($request->boolean('low'), fn ($q) => $q->whereRaw('COALESCE(ps.quantity, 0) <= products.min_stock'));

        $valuation = (float) (clone $query)->sum(DB::raw('COALESCE(ps.quantity, 0) * products.cost_price'));

        $products = $query
            ->select('products.*')
            ->selectRaw('COALESCE(ps.quantity, 0) as current_stock')
            ->orderBy('products.name')->orderBy('products.id')
            ->paginate(50)
            ->withQueryString()
            ->through(function (Product $p) {
                $p->current_stock = (float) $p->current_stock;
                $p->is_low = $p->current_stock <= (float) $p->min_stock;

                return $p;
            });

        return view('inventory.index', compact('products', 'valuation'));
    }

    /** Fecha del filtro, solo si es válida (AAAA-MM-DD). */
    private function date(Request $request, string $key): ?string
    {
        $value = $request->string($key)->toString();

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : null;
    }

    public function kardex(Request $request, Product $product): View
    {
        $movements = InventoryMovement::with('user')
            ->where('product_id', $product->id)
            ->where('branch_id', $request->user()->branch_id)
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->toString()))
            ->when($this->date($request, 'from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($this->date($request, 'to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest()->latest('id')->paginate(30)->withQueryString();

        return view('inventory.kardex', compact('product', 'movements'));
    }

    public function adjustForm(Request $request): View
    {
        return view('inventory.adjust', [
            // El buscador consulta al servidor: aquí solo hace falta el producto elegido si el formulario volvió con errores
            'products' => Product::whereKey($request->old('product_id'))->get(['id', 'code', 'name']),
        ]);
    }

    public function adjust(StockAdjustmentRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $product = Product::findOrFail($data['product_id']);
        $user = $request->user();

        try {
            $method = $data['type'] === 'adjustment_in' ? 'increase' : 'decrease';
            $this->inventory->{$method}(
                $product, $user->branch_id, (float) $data['quantity'],
                $data['type'], $user->id, null, null, $data['notes'],
            );
        } catch (InsufficientStockException $e) {
            return back()->withInput()->withErrors($e->getMessage());
        }

        return redirect()->route('inventory.index')->with('status', 'Ajuste registrado.');
    }
}
