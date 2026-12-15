<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PosProductController extends Controller
{
    /** Busca un producto por código de barras (o código interno) para el escáner del POS. */
    public function lookup(Request $request): JsonResponse
    {
        $barcode = preg_replace('/\D/', '', (string) $request->query('barcode', ''));

        if ($barcode === '') {
            return response()->json(['status' => 'invalid'], 422);
        }

        $product = Product::withTrashed()
            ->where(fn ($q) => $q->where('barcode', $barcode)->orWhere('code', $barcode))
            ->first();

        if (! $product) {
            return response()->json(['status' => 'not_found', 'barcode' => $barcode]);
        }

        // Importado sin precio, desactivado o eliminado: hay que completarlo antes de venderlo
        $needsSetup = $product->trashed() || ! $product->is_active || (float) $product->sale_price <= 0;

        return response()->json([
            'status' => $needsSetup ? 'inactive' : 'found',
            'barcode' => $barcode,
            'product' => $this->payload($product, $request),
        ]);
    }

    /**
     * Crea un producto nuevo o completa uno importado (precio, unidad, IGV) y lo deja activo.
     * Solo admin y encargado (lo controla el middleware de la ruta).
     * Los productos nuevos se guardan SIN control de stock: se pueden vender de inmediato y el encargado carga el
     * inventario después. Un producto que ya tiene movimientos conserva su control de stock.
     */
    public function quickSave(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer', 'exists:products,id'],
            'barcode' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'unit_code' => ['required', Rule::in(['NIU', 'KGM'])],
            'igv_affectation' => ['required', Rule::in(['10', '20', '30'])],
            'sale_price' => ['required', 'numeric', 'min:0.01'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $attributes = [
            'name' => $data['name'],
            'unit_code' => $data['unit_code'],
            'igv_affectation' => $data['igv_affectation'],
            'sale_price' => $data['sale_price'],
            'track_stock' => false,
            'is_active' => true,
        ];

        if (! empty($data['id'])) {
            $product = Product::withTrashed()->findOrFail($data['id']);
            if ($product->trashed()) {
                $product->restore();
            }
            // Si no se indicó costo, se conserva el que ya tenía
            $attributes['cost_price'] = $data['cost_price'] ?? $product->cost_price ?? 0;
            if ($product->movements()->exists()) {
                unset($attributes['track_stock']);
            }
            $product->update($attributes);
        } else {
            $exists = Product::withTrashed()
                ->where(fn ($q) => $q->where('barcode', $data['barcode'])->orWhere('code', $data['barcode']))
                ->exists();

            if ($exists) {
                return response()->json(['message' => 'Ese código ya está registrado. Vuelve a escanearlo.'], 422);
            }

            $product = Product::create($attributes + [
                'code' => $data['barcode'], // código interno = código de barras
                'barcode' => $data['barcode'],
                'cost_price' => $data['cost_price'] ?? 0,
            ]);
        }

        return response()->json(['status' => 'saved', 'product' => $this->payload($product->fresh(), $request)]);
    }

    /** Misma forma que PosController@products, para que el carrito lo acepte tal cual. No incluye el costo. */
    private function payload(Product $p, Request $request): array
    {
        $p->load(['stocks' => fn ($q) => $q->where('branch_id', $request->user()->branch_id)]);

        return [
            'id' => $p->id,
            'code' => $p->code,
            'barcode' => $p->barcode,
            'name' => $p->name,
            'price' => (float) $p->sale_price,
            'wholesale' => $p->hasWholesalePrice() ? (float) $p->wholesale_price : null,
            'unit_code' => $p->unit_code,
            'igv_affectation' => $p->igv_affectation,
            'by_weight' => $p->allowsDecimalQuantity(),
            'image' => $p->image_url,
            'track_stock' => (bool) $p->track_stock,
            'stock' => (float) ($p->stocks->first()->quantity ?? 0),
        ];
    }
}
