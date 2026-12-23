<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\ProductImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    /** Datos del formulario que no son columnas: no deben llegar al modelo. */
    private const NOT_COLUMNS = ['image', 'remove_image', 'fitments', 'apply_to_colors'];

    public function index(Request $request): View
    {
        $branchId = $request->user()->branch_id;

        $products = Product::query()
            ->with(['category', 'fitments', 'stocks' => fn ($q) => $q->where('branch_id', $branchId)])
            ->search($request->string('q')->toString())
            ->when($request->filled('category'), fn ($q) => $q->where('category_id', $request->category))
            ->when($request->query('state') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->query('state') === 'low', fn ($q) => $q->where('track_stock', true)
                ->whereRaw('COALESCE((SELECT quantity FROM product_stocks WHERE product_stocks.product_id = products.id AND product_stocks.branch_id = ?), 0) <= products.min_stock', [$branchId]))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('products.index', [
            'products' => $products,
            'categories' => Category::orderBy('name')->get(),
            'withoutBarcode' => config('casamarket.parts_catalog')
                ? Product::where(fn ($q) => $q->whereNull('barcode')->orWhere('barcode', ''))->count() : 0,
        ]);
    }

    public function create(): View
    {
        return view('products.form', [
            'product' => new Product(['unit_code' => 'NIU', 'igv_affectation' => '10', 'track_stock' => true, 'is_active' => true]),
            'categories' => Category::active()->orderBy('name')->get(),
        ]);
    }

    public function store(ProductRequest $request, ProductImageService $images): RedirectResponse
    {
        $data = $request->safe()->except(self::NOT_COLUMNS);

        if ($request->hasFile('image')) {
            $data['image_path'] = $images->store($request->file('image'), $data['barcode'] ?: $data['code']);
        }

        $product = Product::create($data);
        $this->saveFitments($request, $product);

        return redirect()->route('products.index')->with('status', 'Producto creado.');
    }

    public function edit(Product $product): View
    {
        return view('products.form', [
            'product' => $product,
            'categories' => Category::orderBy('name')->get(),
        ]);
    }

    public function update(ProductRequest $request, Product $product, ProductImageService $images): RedirectResponse
    {
        $data = $request->safe()->except(self::NOT_COLUMNS);

        if ($request->hasFile('image')) {
            $images->delete($product->image_path);
            $data['image_path'] = $images->store($request->file('image'), $data['barcode'] ?: $data['code']);
        } elseif ($request->boolean('remove_image')) {
            $images->delete($product->image_path);
            $data['image_path'] = null;
        }

        $product->update($data);
        $this->saveFitments($request, $product);

        $changed = 0;
        if ($request->boolean('apply_to_colors') && $product->variant_group) {
            foreach ($product->siblings()->get() as $sibling) {
                $sibling->update($product->only(['cost_price', 'sale_price', 'wholesale_price']));
                $this->saveFitments($request, $sibling);
                $changed++;
            }
        }

        return redirect()->route('products.index')
            ->with('status', 'Producto actualizado.'.($changed ? " También se actualizaron {$changed} colores más." : ''));
    }

    /** Solo si el formulario trae esa sección: otras pantallas no deben borrar las motos compatibles. */
    private function saveFitments(ProductRequest $request, Product $product): void
    {
        if ($request->has('fitments_present')) {
            $product->replaceFitments($request->validated('fitments') ?? []);
        }
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete(); // soft delete: se conserva el historial de ventas (y la imagen, por si se restaura)

        return redirect()->route('products.index')->with('status', 'Producto eliminado.');
    }
}
