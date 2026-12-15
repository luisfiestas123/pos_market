<?php

namespace App\Http\Controllers;

use App\Exceptions\AssistantUnavailableException;
use App\Services\Assistant\AiConfigResolver;
use App\Services\Assistant\AiProviderException;
use App\Services\Assistant\AssistantService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class AssistantController extends Controller
{
    public function __construct(private AssistantService $assistant) {}

    public function index(Request $request, AiConfigResolver $resolver): View
    {
        return view('reports.assistant', [
            'enabled' => $resolver->current() !== null,
            'isAdmin' => $request->user()->isAdmin(),
        ]);
    }

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:600'],
            'voice' => ['boolean'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:4000'],
        ]);

        $messages = collect($data['history'] ?? [])
            ->map(fn ($m) => ['role' => $m['role'], 'content' => $m['content']])
            ->values()->all();

        while ($messages && $messages[0]['role'] !== 'user') {
            array_shift($messages); // la conversación debe empezar con el usuario
        }
        $messages[] = ['role' => 'user', 'content' => $data['message']];

        // Varias consultas a la IA + herramientas pueden pasar de los 30 s por defecto de PHP
        @set_time_limit(150);

        try {
            return response()->json($this->assistant->ask($request->user(), $messages, (bool) ($data['voice'] ?? false)));
        } catch (AssistantUnavailableException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        } catch (ConnectionException $e) {
            report($e);

            return response()->json([
                'message' => 'El servicio de IA tardó demasiado en responder o no estuvo disponible. Intenta de nuevo en unos segundos.',
            ], 504);
        } catch (AiProviderException $e) {
            report($e);

            if ($e->status === 429) {
                return response()->json([
                    'message' => 'Se alcanzó el límite de uso por minuto del proveedor de IA. Espera unos 30 segundos y vuelve a preguntar. '
                        .($request->user()->isAdmin() ? 'Si pasa seguido, cambia a un plan con más capacidad o a otro modelo en Ajustes > Proveedor de IA.' : ''),
                ], 429);
            }

            // El administrador ve además el detalle técnico para poder corregir la configuración
            $detail = $request->user()->isAdmin() ? ' ('.Str::limit($e->getMessage(), 180).')' : '';

            return response()->json(['message' => $e->friendly().$detail], 502);
        } catch (Throwable $e) {
            report($e);

            $detail = $request->user()->isAdmin() ? ' Detalle: '.Str::limit($e->getMessage(), 180) : '';

            return response()->json([
                'message' => 'No pude consultar al asistente en este momento. Intenta de nuevo en unos segundos.'.$detail,
            ], 502);
        }
    }
}