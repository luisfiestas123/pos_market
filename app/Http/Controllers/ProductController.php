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
    public function index(Request $request): View
    {
        $branchId = $request->user()->branch_id;

        $products = Product::query()
            ->with(['category', 'stocks' => fn ($q) => $q->where('branch_id', $branchId)])
            ->search($request->string('q')->toString())
            ->when($request->filled('category'), fn ($q) => $q->where('category_id', $request->category))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('products.index', [
            'products' => $products,
            'categories' => Category::orderBy('name')->get(),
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
        // 'image' y 'remove_image' no son columnas: no deben llegar al modelo
        $data = $request->safe()->except(['image', 'remove_image']);

        if ($request->hasFile('image')) {
            $data['image_path'] = $images->store($request->file('image'), $data['barcode'] ?: $data['code']);
        }

        Product::create($data);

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
        $data = $request->safe()->except(['image', 'remove_image']);

        if ($request->hasFile('image')) {
            $images->delete($product->image_path);
            $data['image_path'] = $images->store($request->file('image'), $data['barcode'] ?: $data['code']);
        } elseif ($request->boolean('remove_image')) {
            $images->delete($product->image_path);
            $data['image_path'] = null;
        }

        $product->update($data);

        return redirect()->route('products.index')->with('status', 'Producto actualizado.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete(); // soft delete: se conserva el historial de ventas (y la imagen, por si se restaura)

        return redirect()->route('products.index')->with('status', 'Producto eliminado.');
    }
}
