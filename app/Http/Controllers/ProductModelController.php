<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductModelRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductFitment;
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

        $text = fn (string $key, $default = '') => is_scalar($v = $request->old($key, $default)) ? (string) $v : '';

        return view('products.model', [
            'types' => $this->types(),
            'motos' => $this->motorcycles(),
            'years' => $this->years(),
            'colorNames' => $this->colors(),
            'initial' => [
                'origin' => $text('origin', $request->query('origin') === 'bought' ? 'bought' : 'made'),
                'type' => $text('type_name'), 'name' => $text('origin') === 'bought' ? $text('name') : '', 'detail' => $text('detail'),
                'barcode' => $text('barcode', mb_substr((string) $request->string('barcode'), 0, 50)),
                'price' => $text('sale_price'), 'wholesale' => $text('wholesale_price'), 'cost' => $text('cost_price'), 'min' => $text('min_stock'), 'stock' => $text('stock'),
                'motos' => array_values(array_filter((array) $request->old('fitments'), 'is_array')),
                'colors' => array_values(array_filter((array) $request->old('colors'), fn ($c) => is_array($c) && filled($c['color'] ?? null))),
            ],
        ]);
    }

    /** Primero lo que ya usa el negocio (lo más usado adelante) y después las sugerencias que falten. */
    private function types(): array
    {
        $used = Category::active()->has('products')->withCount('products')->orderByDesc('products_count')->limit(30)->pluck('name')->reject(fn ($n) => $n === 'General');
        $hidden = Category::where('is_active', false)->pluck('name');

        return $this->withSuggestions($used, collect(config('casamarket.part_types'))->diff($hidden));
    }

    private function colors(): array
    {
        $used = Product::whereNotNull('color')->where('color', '!=', '')->selectRaw('color, COUNT(*) as n')->groupBy('color')->orderByDesc('n')->limit(20)->pluck('color');

        return $this->withSuggestions($used, collect(['Negro', 'Rojo', 'Azul', 'Blanco', 'Amarillo', 'Verde', 'Naranja', 'Sin pintar']));
    }

    /** @return array<int,array{brand:string,model:string}> */
    private function motorcycles(): array
    {
        $used = ProductFitment::selectRaw('brand, model, COUNT(*) as n')->groupBy('brand', 'model')->orderByDesc('n')->limit(60)->get()
            ->map(fn ($f) => $f->brand.'|'.$f->model);

        return array_map(function ($m) {
            [$brand, $model] = str_contains($m, '|') ? explode('|', $m, 2) : ['', $m];

            return ['brand' => trim($brand), 'model' => trim($model)];
        }, $this->withSuggestions($used, collect(config('casamarket.moto_models'))));
    }

    /** Años ya usados por cada moto, para elegirlos con un toque. @return array<string,array<int,array{from:?int,to:?int}>> */
    private function years(): array
    {
        return ProductFitment::select('brand', 'model', 'year_from', 'year_to')->distinct()
            ->where(fn ($q) => $q->whereNotNull('year_from')->orWhereNotNull('year_to'))
            ->orderByDesc('year_from')->orderByDesc('year_to')->limit(500)->get()
            ->groupBy(fn ($f) => mb_strtolower(trim((string) $f->brand).'|'.trim($f->model)))
            ->map(fn ($rows) => $rows->take(8)->map(fn ($f) => ['from' => $f->year_from, 'to' => $f->year_to])->values()->all())
            ->all();
    }

    private function withSuggestions($used, $suggested): array
    {
        return $used->concat($suggested)->unique(fn ($v) => mb_strtolower((string) $v))->values()->all();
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

        // Un sticker por pieza que hay hoy; si todavía no hay ninguna, uno de cada producto
        $stocks = $products->mapWithKeys(fn ($p) => [$p->id => (int) $p->stockIn($request->user()->branch_id)]);
        $labels = ($stocks->filter()->isNotEmpty() ? $stocks->filter() : $stocks->map(fn () => 1))->map(fn ($n, $id) => "{$id}:{$n}")->implode(',');
        $status = $products->count() === 1 ? "Guardado: {$products->first()->name}." : "Se guardaron {$products->count()} productos, uno por color.";

        return $request->boolean('print')
            ? redirect()->route('labels.index', ['items' => $labels])->with('status', $status)
            : redirect()->route('products.index', ['q' => trim($request->validated('name'))])->with('label_items', $labels)->with('status', $status);
    }
}
