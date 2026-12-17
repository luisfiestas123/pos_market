<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => \App\Http\Middleware\EnsureUserHasRole::class]);
        // Expulsa a los usuarios desactivados aunque ya tuvieran la sesión abierta
        $middleware->web(append: [\App\Http\Middleware\EnsureUserIsActive::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Página abierta demasiado tiempo (419): en vez de una pantalla en blanco, vuelve al formulario con lo escrito
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() !== 419) {
                return $response;
            }
            $message = 'La página estuvo abierta mucho tiempo y por seguridad no se guardó. Ya está renovada: vuelve a intentarlo.';
            if ($request->expectsJson()) {
                return response()->json(['message' => 'La sesión de esta página venció. Recárgala (F5) y vuelve a intentarlo.'], 419);
            }
            // Las claves y los tokens nunca se devuelven al formulario
            $input = array_filter($request->except('_token', '_method'), fn ($key) => ! preg_match('/pass|key|token|secret|cert/i', (string) $key), ARRAY_FILTER_USE_KEY);
            $back = redirect()->back()->withInput(array_filter($input, fn ($v) => is_scalar($v) || is_array($v)));

            return $request->user() ? $back->withErrors(['session' => $message]) : $back->with('status', $message);
        });
    })->create();
