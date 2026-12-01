<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Http\Requests\StockAdjustmentRequest;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function __construct(private InventoryService $inventory) {}

    /** Stock actual por producto (con filtro de stock bajo). */
    public function index(Request $request): View
    {
        $branchId = $request->user()->branch_id;

        $products = Product::query()
            ->where('track_stock', true)
            ->with(['stocks' => fn ($q) => $q->where('branch_id', $branchId)])
            ->search($request->string('q')->toString())
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) {
                $p->current_stock = (float) ($p->stocks->first()->quantity ?? 0);
                $p->is_low = $p->current_stock <= (float) $p->min_stock;

                return $p;
            })
            ->when($request->boolean('low'), fn ($c) => $c->where('is_low', true));

        return view('inventory.index', [
            'products' => $products,
            'valuation' => $products->sum(fn ($p) => $p->current_stock * (float) $p->cost_price),
        ]);
    }

    public function kardex(Request $request, Product $product): View
    {
        $movements = InventoryMovement::with('user')
            ->where('product_id', $product->id)
            ->where('branch_id', $request->user()->branch_id)
            ->latest()->paginate(30);

        return view('inventory.kardex', compact('product', 'movements'));
    }

    public function adjustForm(): View
    {
        return view('inventory.adjust', [
            'products' => Product::active()->where('track_stock', true)->orderBy('name')->get(['id', 'code', 'name']),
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
