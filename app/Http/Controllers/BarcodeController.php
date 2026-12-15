<?php

namespace App\Http\Controllers;

use App\Services\InternalBarcode;
use Illuminate\Http\JsonResponse;

class BarcodeController extends Controller
{
    /** Devuelve el siguiente código de barras interno libre (solo lo sugiere; se guarda con el producto). */
    public function next(): JsonResponse
    {
        return response()->json(['code' => InternalBarcode::next()]);
    }
}