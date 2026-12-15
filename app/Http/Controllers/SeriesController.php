<?php

namespace App\Http\Controllers;

use App\Http\Requests\SeriesRequest;
use App\Models\DocumentSeries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SeriesController extends Controller
{
    public function index(Request $request): View
    {
        $series = DocumentSeries::where('branch_id', $request->user()->branch_id)
            ->orderBy('document_type')->orderByDesc('is_active')->get();

        return view('series.index', compact('series'));
    }

    public function store(SeriesRequest $request): RedirectResponse
    {
        $branchId = $request->user()->branch_id;
        $data = $request->validated();

        DB::transaction(function () use ($branchId, $data) {
            // Solo una serie activa por tipo: la nueva reemplaza a la anterior
            $this->deactivate($branchId, $data['document_type'], $data['series']);

            DocumentSeries::create([
                'branch_id' => $branchId,
                'document_type' => $data['document_type'],
                'series' => $data['series'],
                'correlative' => $data['correlative'] ?? 0,
                'is_active' => true,
            ]);
        });

        return back()->with('status', 'Serie creada y activada.');
    }

    public function activate(Request $request, DocumentSeries $series): RedirectResponse
    {
        abort_unless($series->branch_id === $request->user()->branch_id, 404);

        DB::transaction(function () use ($series) {
            $this->deactivate($series->branch_id, $series->document_type->value, $series->series);
            $series->update(['is_active' => true]);
        });

        return back()->with('status', "Serie {$series->series} activada.");
    }

    /** Una serie activa por tipo. Las notas de crédito llevan dos: una para facturas (F…) y otra para boletas (B…). */
    private function deactivate(int $branchId, string $type, string $series): void
    {
        DocumentSeries::where('branch_id', $branchId)->where('document_type', $type)
            ->when($type === 'nota_credito', fn ($q) => $q->where('series', 'like', $series[0].'%'))
            ->update(['is_active' => false]);
    }
}
