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

class AnthropicProvider implements AiProvider
{
    public function __construct(private AiConfig $config) {}

    public function complete(string $system, array $messages, array $tools): AiResponse
    {
        $payload = [
            'model' => $this->config->model,
            'max_tokens' => $this->config->maxTokens,
            'system' => $system,
            'messages' => $this->convert($messages),
        ];
        if ($tools) {
            $payload['tools'] = $tools;
        }
        if ($this->config->temperature !== null) {
            $payload['temperature'] = $this->config->temperature;
        }

        $headers = $this->config->headers + [
            'x-api-key' => (string) $this->config->apiKey,
            'anthropic-version' => (string) config('assistant.anthropic_version'),
        ];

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

                    return in_array($status, [429, 500, 502, 503, 529], true);
                }

                return false;
            }, throw: false)
            ->post(rtrim($this->config->baseUrl, '/').'/messages', $payload);

        if ($response->failed()) {
            throw new AiProviderException(
                'HTTP '.$response->status().': '.Str::limit($response->body(), 300),
                $response->status(),
            );
        }

        $blocks = collect($response->json('content') ?? []);

        return new AiResponse(
            trim($blocks->where('type', 'text')->pluck('text')->implode("\n")),
            $blocks->where('type', 'tool_use')->map(fn ($b) => [
                'id' => $b['id'], 'name' => $b['name'], 'input' => (array) ($b['input'] ?? []),
            ])->values()->all(),
        );
    }

    /** @return array<int,array<string,mixed>> */
    private function convert(array $messages): array
    {
        $out = [];
        $results = [];

        $flush = function () use (&$out, &$results) {
            if ($results) {
                $out[] = ['role' => 'user', 'content' => $results]; // todos los resultados juntos en un solo turno
                $results = [];
            }
        };

        foreach ($messages as $m) {
            if ($m['role'] === 'tool') {
                $block = ['type' => 'tool_result', 'tool_use_id' => $m['tool_call_id'], 'content' => $m['content']];
                if (! empty($m['is_error'])) {
                    $block['is_error'] = true;
                }
                $results[] = $block;

                continue;
            }

            $flush();

            if ($m['role'] === 'assistant' && ! empty($m['tool_calls'])) {
                $blocks = [];
                if (($m['content'] ?? '') !== '') {
                    $blocks[] = ['type' => 'text', 'text' => $m['content']];
                }
                foreach ($m['tool_calls'] as $call) {
                    // Un input vacío debe viajar como objeto {}, no como lista []
                    $blocks[] = ['type' => 'tool_use', 'id' => $call['id'], 'name' => $call['name'], 'input' => $call['input'] ?: new \stdClass()];
                }
                $out[] = ['role' => 'assistant', 'content' => $blocks];
            } else {
                $out[] = ['role' => $m['role'], 'content' => $m['content']];
            }
        }
        $flush();

        return $out;
    }
}