<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AssistantExportController extends Controller
{
    /**
     * Descarga un informe generado por el asistente.
     * La ruta exige enlace firmado (con vencimiento) y rol admin/encargado; además el archivo
     * solo lo puede bajar el usuario que lo pidió.
     */
    public function download(Request $request, string $file): StreamedResponse
    {
        abort_unless($request->integer('uid') === $request->user()->id, 403, 'Este documento lo pidió otro usuario.');
        abort_unless(preg_match('/^[0-9a-f-]{36}\.(xlsx|docx|pdf)$/', $file) === 1, 404);

        $path = "exports/{$file}";
        abort_unless(Storage::disk('local')->exists($path), 404, 'El documento ya venció. Pídeselo de nuevo al asistente.');

        $name = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $request->query('n', '')) ?: $file;

        return Storage::disk('local')->download($path, $name);
    }
}
