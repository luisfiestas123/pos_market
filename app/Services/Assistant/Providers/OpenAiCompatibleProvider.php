<?php

namespace App\Services\Assistant\Providers;

use App\Services\Assistant\AiConfig;
use App\Services\Assistant\AiProviderException;
use App\Services\Assistant\AiResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/** Sirve para cualquier servicio con API estilo OpenAI (/chat/completions). */
class OpenAiCompatibleProvider implements AiProvider
{
    public function __construct(private AiConfig $config) {}

    public function complete(string $system, array $messages, array $tools): AiResponse
    {
        $payload = [
            'model' => $this->config->model,
            'messages' => $this->convert($system, $messages),
        ];

        if ($tools) {
            $payload['tools'] = array_map(fn ($t) => ['type' => 'function', 'function' => [
                'name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['input_schema'],
            ]], $tools);
        }
        if ($this->config->maxTokensParam !== 'none') {
            $payload[$this->config->maxTokensParam] = $this->config->maxTokens;
        }
        if ($this->config->temperature !== null) {
            $payload['temperature'] = $this->config->temperature;
        }

        $headers = $this->config->headers;
        if (filled($this->config->apiKey)) {
            $headers['Authorization'] = 'Bearer '.$this->config->apiKey;
        }

        $response = Http::withHeaders($headers)
            ->acceptJson()
            ->connectTimeout(min(10, max(3, $this->config->timeout)))
            ->timeout($this->config->timeout)
            ->retry(2, 500, function (Throwable $e, $request) {
                if ($e instanceof ConnectionException) {
                    return true;
                }
                if ($request instanceof Response || (property_exists($e, 'response') && $e->response instanceof Response)) {
                    $status = $e->response->status();

                    return in_array($status, [429, 500, 502, 503, 504], true);
                }

                return false;
            }, throw: false)
            ->post(rtrim($this->config->baseUrl, '/').'/chat/completions', $payload);

        if ($response->failed()) {
            throw new AiProviderException(
                'HTTP '.$response->status().': '.Str::limit($response->body(), 300),
                $response->status(),
            );
        }

        $message = $response->json('choices.0.message') ?? [];

        $text = $message['content'] ?? '';
        if (is_array($text)) { // algunos servicios devuelven partes de contenido
            $text = collect($text)->pluck('text')->filter()->implode("\n");
        }
        $text = trim((string) preg_replace('#<think>.*?</think>#s', '', (string) $text)); // modelos de razonamiento

        $calls = collect($message['tool_calls'] ?? [])->map(function ($c) {
            $rawArgs = $c['function']['arguments'] ?? '{}';
            $input = is_array($rawArgs) ? $rawArgs : (json_decode((string) $rawArgs, true) ?: []);

            return [
                'id' => $c['id'] ?? Str::random(12),
                'name' => $c['function']['name'] ?? '',
                'input' => (array) $input,
            ];
        })->filter(fn ($c) => $c['name'] !== '')->values()->all();

        return new AiResponse($text, $calls);
    }

    /** @return array<int,array<string,mixed>> */
    private function convert(string $system, array $messages): array
    {
        $out = [['role' => 'system', 'content' => $system]];

        foreach ($messages as $m) {
            if ($m['role'] === 'tool') {
                $out[] = ['role' => 'tool', 'tool_call_id' => $m['tool_call_id'], 'content' => $m['content']];
            } elseif ($m['role'] === 'assistant' && ! empty($m['tool_calls'])) {
                $out[] = [
                    'role' => 'assistant',
                    'content' => $m['content'] ?? '',
                    'tool_calls' => array_map(fn ($c) => [
                        'id' => $c['id'], 'type' => 'function',
                        'function' => ['name' => $c['name'], 'arguments' => json_encode($c['input'] ?: new \stdClass(), JSON_UNESCAPED_UNICODE)],
                    ], $m['tool_calls']),
                ];
            } else {
                $out[] = ['role' => $m['role'], 'content' => $m['content']];
            }
        }

        return $out;
    }
}