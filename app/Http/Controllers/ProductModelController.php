<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductModelRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\InternalBarcode;
use App\Services\ProductModelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductModelController extends Controller
{
    public function create(Request $request): View
    {
        abort_unless(config('casamarket.parts_catalog'), 404);

        return view('products.model', [
            'categories' => Category::active()->orderBy('name')->get(),
            'colors' => array_values(array_filter((array) $request->old('colors'), 'is_array')),
        ]);
    }

    /** Pone un código de barras interno a los productos que todavía no tienen. */
    public function missingBarcodes(): RedirectResponse
    {
        abort_unless(config('casamarket.parts_catalog'), 404);

        $count = DB::transaction(function () {
            $products = Product::where(fn ($q) => $q->whereNull('barcode')->orWhere('barcode', ''))->orderBy('id')->lockForUpdate()->limit(500)->get();
            $products->each(fn (Product $p) => $p->update(['barcode' => InternalBarcode::next()]));

            return $products->count();
        });

        return back()->with('status', "Códigos de barras generados: {$count}. Ya puedes imprimir sus etiquetas.");
    }

    public function store(ProductModelRequest $request, ProductModelService $models): RedirectResponse
    {
        abort_unless(config('casamarket.parts_catalog'), 404);

        $products = $models->create($request->validated(), $request->user());

        return redirect()->route('products.index', ['q' => trim($request->validated('name'))])
            ->with('label_items', $products->map(fn ($p) => $p->id.':'.max(1, (int) $p->stockIn($request->user()->branch_id)))->implode(','))
            ->with('status', "Se crearon {$products->count()} productos. Para ponerles foto, toca «Editar» en cada color.");
    }
}
