<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Services\CashService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PosController extends Controller
{
    public function __construct(private CashService $cash) {}

    public function index(Request $request): View|RedirectResponse
    {
        $session = $this->cash->currentOrOpen($request->user());

        if (! $session) {
            return redirect()->route('cash.index')->withErrors('Abre tu caja para empezar a vender.');
        }

        return view('pos.index', [
            'session' => $session,
            // Para los filtros rápidos por categoría de la pantalla de ventas
            'categories' => Category::active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $branchId = $request->user()->branch_id;

        $products = Product::active()->where('code', '!=', Product::SERVICE_CODE)
            ->with(['fitments', 'stocks' => fn ($q) => $q->where('branch_id', $branchId)])
            ->search($request->string('q')->toString())
            ->when($request->filled('category'), fn ($q) => $q->where('category_id', $request->integer('category')))
            ->bestMatchFirst($request->string('q')->toString())
            ->orderBy('name')
            ->limit(24)
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'category_id' => $p->category_id,
                'barcode' => $p->barcode,
                'name' => $p->name,
                'fits' => $p->fitmentLabel(), // motos compatibles
                'price' => (float) $p->sale_price,
                'wholesale' => $p->hasWholesalePrice() ? (float) $p->wholesale_price : null,
                'unit_code' => $p->unit_code,
                'by_weight' => $p->allowsDecimalQuantity(), // se vende por peso (KGM)
                'image' => $p->image_url,
                'track_stock' => $p->track_stock,
                'stock' => (float) ($p->stocks->first()->quantity ?? 0),
            ]);

        return response()->json($products);
    }

    public function customers(Request $request): JsonResponse
    {
        $term = $request->string('q')->toString();

        $customers = Customer::where('is_active', true)
            ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('doc_number', 'like', "{$term}%"))
            ->orderBy('name')->limit(8)
            ->get(['id', 'doc_type', 'doc_number', 'name', 'is_wholesale']);

        return response()->json($customers);
    }
}
