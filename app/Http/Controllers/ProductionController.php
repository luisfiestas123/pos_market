<?php

namespace App\Http\Controllers;

use App\Exceptions\SaleException;
use App\Http\Requests\ProductionRequest;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Services\ProductionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductionController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(config('casamarket.production_enabled'), 404);

        // Si el formulario volvió con errores, se conservan los productos ya elegidos
        $old = collect((array) $request->old('items'))->filter(fn ($i) => is_array($i) && ! empty($i['product_id']));
        $products = Product::whereIn('id', $old->pluck('product_id'))->get(['id', 'code', 'name'])->keyBy('id');
        $rows = $old->filter(fn ($i) => isset($products[$i['product_id']]))->map(fn ($i) => [
            'id' => (int) $i['product_id'],
            'name' => $products[$i['product_id']]->name,
            'code' => $products[$i['product_id']]->code,
            'qty' => $i['quantity'] ?? 1,
            'cost' => $i['unit_cost'] ?? '',
        ])->values();

        return view('production.index', [
            'token' => (string) Str::uuid(),
            'rows' => $rows,
            'recent' => InventoryMovement::with(['product' => fn ($q) => $q->withTrashed(), 'user'])
                ->where('branch_id', $request->user()->branch_id)
                // Las compras con factura se ven en Compras; aquí solo las entradas rápidas
                ->where(fn ($q) => $q->where('type', 'production')->orWhere(fn ($b) => $b->where('type', 'purchase')->whereNull('reference_id')))
                ->latest('id')->limit(20)->get(),
        ]);
    }

    /** «id:cantidad,…» para abrir Etiquetas con lo que se acaba de registrar. */
    private function labelItems(array $items): string
    {
        return collect($items)->groupBy('product_id')
            ->map(fn ($rows, $id) => $id.':'.max(1, (int) $rows->sum('quantity')))->implode(',');
    }

    public function store(ProductionRequest $request, ProductionService $production): RedirectResponse
    {
        abort_unless(config('casamarket.production_enabled'), 404);
        $data = $request->validated();

        // Doble toque o reenvío del formulario: la misma entrada no se suma dos veces
        $key = "production:{$request->user()->id}:{$data['token']}";
        if (! Cache::add($key, true, now()->addHours(12))) {
            return redirect()->route('production.index')->with('status', 'Esa entrada ya estaba registrada.');
        }

        try {
            $units = $production->register($data['items'], $request->user(), $data['notes'] ?? null, ($data['origin'] ?? 'made') === 'bought');
        } catch (\Throwable $e) {
            Cache::forget($key);
            if ($e instanceof SaleException) {
                return back()->withInput()->withErrors($e->getMessage());
            }
            throw $e;
        }

        $status = 'Entrada registrada: '.($units + 0).' en total. El stock ya está actualizado.';

        return $request->boolean('print')
            ? redirect()->route('labels.index', ['items' => $this->labelItems($data['items'])])->with('status', $status)
            : redirect()->route('production.index')->with('label_items', $this->labelItems($data['items']))->with('status', $status);
    }
}
