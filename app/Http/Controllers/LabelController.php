<?php

namespace App\Http\Controllers;

use App\Models\PrinterSetting;
use App\Models\Product;
use App\Services\LabelPdf;
use App\Services\Printing\PrinterException;
use App\Services\Printing\ThermalPrinter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LabelController extends Controller
{
    public function index(Request $request): View
    {
        // ?items=12:5,13:2 → abre la pantalla con esos productos y cantidades ya elegidos
        $wanted = collect(explode(',', $request->string('items')->limit(2000, '')->toString()))
            ->map(fn ($pair) => array_pad(explode(':', $pair), 2, 1))
            ->filter(fn ($pair) => ctype_digit((string) $pair[0]))
            ->take(50)
            ->mapWithKeys(fn ($pair) => [(int) $pair[0] => min(500, max(1, (int) $pair[1]))]);

        $branchId = $request->user()->branch_id;
        $items = $wanted->isEmpty() ? [] : Product::query()
            ->with(['stocks' => fn ($q) => $q->where('branch_id', $branchId)])
            ->whereIn('id', $wanted->keys())->orderBy('name')->get()
            ->map(fn (Product $p) => $this->labelData($p) + ['qty' => $wanted[$p->id]])->values();

        return view('labels.index', ['items' => $items, 'paper' => $this->paper()]);
    }

    /**
     * El papel sale de Ajustes → Impresoras (impresora de stickers): aquí no se vuelve a pedir.
     * Devuelve las medidas para el PDF y un resumen para mostrar.
     *
     * @return array<string,mixed>
     */
    private function paper(): array
    {
        $profile = PrinterSetting::labelProfile();
        $s = PrinterSetting::forLabels();
        $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 1, '.', ''), '0'), '.');
        $where = $profile->getAttribute('connection') === PrinterSetting::SAME_AS_RECEIPT
            ? 'la misma ticketera de los tickets'
            : (PrinterSetting::CONNECTIONS[$s->getAttribute('connection')] ?? '');

        if ($s->isLabelPrinter()) {
            $cols = max(1, (int) $s->label_cols);

            return [
                'media' => 'roll', 'w' => (float) $s->label_width, 'h' => (float) $s->label_height,
                'cols' => $cols, 'gap_x' => (float) $s->label_col_gap, 'paper_width' => null,
                'summary' => sprintf('Impresora de stickers %s · rollo de %s × %s mm%s', strtoupper((string) $s->language),
                    $num($s->label_width), $num($s->label_height), $cols > 1 ? " · {$cols} por fila" : ''),
                'where' => $where,
                'direct' => $s->isConfigured(),
            ];
        }

        $paper = in_array((string) $s->paper, ['58', '80'], true) ? (int) $s->paper : null;

        return [
            'media' => 'thermal', 'w' => $s->printableWidthMm(), 'h' => 50, 'cols' => 1, 'gap_x' => 0, 'paper_width' => $paper,
            'summary' => 'Ticketera de '.($paper ? "{$paper} mm" : $num($s->printableWidthMm()).' mm de ancho imprimible').': cada etiqueta sale como un ticket corto',
            'where' => $where,
            'direct' => $s->isConfigured(),
        ];
    }

    /** @return array<string,mixed> */
    private function labelData(Product $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->name,
            'code' => $p->code,
            'barcode' => $p->barcode,
            'has_barcode' => filled($p->barcode),
            'by_weight' => $p->allowsDecimalQuantity(),
            'stock' => (float) ($p->stocks->first()->quantity ?? 0),
        ];
    }

    /** Busca productos para agregarlos a la impresión (incluye los que aún no tienen precio). */
    public function search(Request $request): JsonResponse
    {
        $term = trim($request->string('q')->toString());
        if ($term === '') {
            return response()->json([]);
        }

        $branchId = $request->user()->branch_id;

        $products = Product::query()
            ->with(['stocks' => fn ($q) => $q->where('branch_id', $branchId)])
            ->search($term)
            ->bestMatchFirst($term)
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(fn (Product $p) => $this->labelData($p));

        return response()->json($products);
    }

    /** Genera el PDF. Con preview=true imprime una sola etiqueta por producto. */
    public function pdf(Request $request, LabelPdf $labels): Response
    {
        // Un PDF de cientos de tickets puede tardar más que el límite normal de PHP
        @set_time_limit(120);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:500'],
            'media' => ['required', Rule::in(['roll', 'sheet', 'thermal'])],
            'paper_width' => ['nullable', Rule::in([58, 80])],
            'w' => ['required', 'numeric', 'between:15,150'],
            'h' => ['required', 'numeric', 'between:8,300'],
            'cols' => ['required', 'integer', 'between:1,8'],
            'rows' => ['nullable', 'integer', 'between:1,30'],
            'gap_x' => ['nullable', 'numeric', 'between:0,20'],
            'gap_y' => ['nullable', 'numeric', 'between:0,20'],
            'margin_x' => ['nullable', 'numeric', 'between:0,50'],
            'margin_y' => ['nullable', 'numeric', 'between:0,50'],
            'show_store' => ['boolean'],
            'show_datetime' => ['boolean'],
            'show_name' => ['boolean'],
            'show_category' => ['boolean'],
            'show_code' => ['boolean'],
            'show_price' => ['boolean'],
            'show_border' => ['boolean'],
            'preview' => ['boolean'],
        ]);

        // En la ticketera el ancho imprimible es el del papel menos el margen del controlador (72 mm en el de 80, 48 mm en el de 58)
        if ($data['media'] === 'thermal' && ($data['w'] < 30 || $data['w'] > 80)) {
            throw ValidationException::withMessages(['w' => 'El ancho imprimible de una ticketera debe estar entre 30 y 80 mm.']);
        }

        $preview = (bool) ($data['preview'] ?? false);
        $products = Product::query()->with('category', 'fitments')->whereIn('id', Arr::pluck($data['items'], 'product_id'))->get()->keyBy('id');

        $items = [];
        foreach ($data['items'] as $row) {
            if ($product = $products->get($row['product_id'])) {
                $items[] = ['product' => $product, 'qty' => $preview ? 1 : (int) $row['qty']];
            }
        }

        if (! $items) {
            throw ValidationException::withMessages(['items' => 'Ninguno de los productos elegidos existe.']);
        }

        $company = $request->user()->branch?->company;
        $meta = [
            'store' => (string) ($company?->trade_name ?: $company?->legal_name ?: config('app.name')),
            // La fecha y hora del momento de imprimir: sirve para llevar el control del inventario
            'printed_at' => now()->format('d/m/Y H:i'),
        ];

        return $labels->render($items, $data, $meta)->stream('etiquetas.pdf');
    }

    /** Imprime las etiquetas directo en la ticketera (ESC/POS), sin PDF ni ventana de impresión. */
    public function print(Request $request, ThermalPrinter $printer): JsonResponse
    {
        @set_time_limit(120);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:500'],
            'show_store' => ['boolean'],
            'show_datetime' => ['boolean'],
            'show_name' => ['boolean'],
            'show_category' => ['boolean'],
            'show_code' => ['boolean'],
            'show_price' => ['boolean'],
            'preview' => ['boolean'],
        ]);

        $preview = (bool) ($data['preview'] ?? false);
        $products = Product::query()->with('category', 'fitments')->whereIn('id', Arr::pluck($data['items'], 'product_id'))->get()->keyBy('id');

        $items = [];
        foreach ($data['items'] as $row) {
            if ($product = $products->get($row['product_id'])) {
                $items[] = ['product' => $product, 'qty' => $preview ? 1 : (int) $row['qty']];
            }
        }

        if (! $items) {
            throw ValidationException::withMessages(['items' => 'Ninguno de los productos elegidos existe.']);
        }

        $company = $request->user()->branch?->company;
        $meta = [
            'store' => (string) ($company?->trade_name ?: $company?->legal_name ?: config('app.name')),
            'printed_at' => now()->format('d/m/Y H:i'),
        ];

        try {
            $count = $printer->printLabels($items, $data, $meta);
        } catch (PrinterException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => $count === 1 ? 'Se envió 1 etiqueta a la ticketera.' : "Se enviaron {$count} etiquetas a la ticketera.", 'rawbt' => $printer->deviceJob()]);
    }
}