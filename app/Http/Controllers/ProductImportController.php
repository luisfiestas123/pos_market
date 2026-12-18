<?php

namespace App\Http\Controllers;

use App\Services\ProductImport;
use App\Services\ProductSheet;
use App\Services\ProductSuggestions;
use DomainException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductImportController extends Controller
{
    public function __construct(private ProductSheet $sheet, private ProductImport $import) {}

    public function create(): View
    {
        return view('products.import', ['items' => null]);
    }

    /** La plantilla se arma en el momento: las listas traen las piezas, motos y colores que ya usa el negocio. */
    public function template(ProductSuggestions $suggestions): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'plantilla');
        $this->sheet->template(['types' => $suggestions->types(), 'colors' => $suggestions->colors(), 'motos' => $suggestions->motorcycles()], $path);

        return response()->download($path, 'plantilla_productos.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Guarda el archivo aparte y lo revisa. Todavía no crea nada. */
    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'extensions:xlsx', 'max:5120']], [
            'file.required' => 'Elige el archivo de Excel.',
            'file.extensions' => 'El archivo debe ser de Excel (.xlsx). Ábrelo y usa «Guardar como → Libro de Excel».',
            'file.max' => 'El archivo no puede pesar más de 5 MB.',
            'file.*' => 'No se pudo subir el archivo. Vuelve a intentarlo.',
        ]);

        foreach ($this->disk()->files('imports') as $old) {
            if ($this->disk()->lastModified($old) < now()->subDay()->getTimestamp()) {
                $this->disk()->delete($old);
            }
        }

        $token = (string) Str::uuid();
        $file = $this->file($request, $token);
        $request->file('file')->storeAs('imports', basename($file), 'local');

        try {
            $this->sheet->rows($this->disk()->path($file));
        } catch (DomainException $e) {
            $this->disk()->delete($file);

            return back()->withErrors($e->getMessage());
        }

        return redirect()->route('products.import.show', $token);
    }

    public function show(Request $request, string $token): View|RedirectResponse
    {
        $file = $this->file($request, $token);
        if (! $this->disk()->exists($file)) {
            return redirect()->route('products.import')->withErrors('Ese archivo ya no está. Vuelve a subirlo.');
        }
        $result = $this->import->review($this->sheet->rows($this->disk()->path($file)), $this->import->known());

        return view('products.import', ['items' => collect($result['items']), 'new' => $result['new'], 'token' => $token]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        @set_time_limit(600); // miles de productos pueden tardar más que el límite normal de PHP

        // Quien aparta el archivo lo procesa: un segundo toque en el botón ya no lo encuentra
        $file = $this->file($request, $token);
        $busy = "{$file}.subiendo";
        if (! $this->disk()->exists($file) || ! $this->disk()->move($file, $busy)) {
            return redirect()->route('products.import')->withErrors('Ese archivo ya se subió o ya no está. Revisa tu lista de productos antes de volver a subirlo.');
        }

        try {
            // Se vuelve a leer y revisar: lo que manda la pantalla no decide qué se guarda
            $known = $this->import->known();
            $result = $this->import->review($this->sheet->rows($this->disk()->path($busy)), $known);
            $created = $this->import->create($result['items'], $known, $request->user());
        } catch (\Throwable $e) {
            $this->disk()->move($busy, $file);
            throw $e;
        }
        $this->disk()->delete($busy);

        $errors = collect($result['items'])->where('status', 'error')->count();
        $status = $created->count() === 1 ? 'Se guardó 1 producto.' : "Se guardaron {$created->count()} productos.";
        if ($errors) {
            $status .= ' '.($errors === 1 ? 'Queda 1 fila' : "Quedan {$errors} filas").' por corregir: arréglalas en el mismo Excel y vuelve a subirlo. Lo que ya se guardó no se repite.';
        }

        // La pantalla de etiquetas recibe hasta 50 productos: una etiqueta por cada pieza que hay
        $labels = $created->filter(fn ($p) => $p['stock'] > 0)->chunk(50)
            ->map(fn ($part) => $part->map(fn ($p) => "{$p['id']}:{$p['stock']}")->implode(','))->values()->all();

        return redirect()->route('products.import')->with('status', $status)->with('import_labels', $labels);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }

    /** Cada usuario solo alcanza sus propios archivos. */
    private function file(Request $request, string $token): string
    {
        return "imports/{$request->user()->id}-{$token}.xlsx";
    }
}
