<?php

namespace App\Http\Controllers;

use App\Exceptions\AssistantUnavailableException;
use App\Services\Assistant\AiConfigResolver;
use App\Services\Assistant\AssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

        try {
            return response()->json($this->assistant->ask($request->user(), $messages, (bool) ($data['voice'] ?? false)));
        } catch (AssistantUnavailableException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'No pude consultar al asistente en este momento. Intenta de nuevo en unos segundos.'], 502);
        }
    }
}
