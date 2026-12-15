<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Oculta un módulo que este negocio no usa. Ej.: EnsureFeature::class.':orders_enabled' */
class EnsureFeature
{
    public function handle(Request $request, Closure $next, string $key): Response
    {
        abort_unless(config("casamarket.{$key}"), 404);

        return $next($request);
    }
}
