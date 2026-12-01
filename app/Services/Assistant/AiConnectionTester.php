<?php

namespace App\Services\Assistant;

use Throwable;

/** Verifica credenciales, URL, modelo y soporte de herramientas (tool calling). */
class AiConnectionTester
{
    public function __construct(private AiProviderFactory $factory) {}

    /** @return array{ok:bool,message:string,latency_ms?:int,reply?:string,tools_supported?:bool} */
    public function test(AiConfig $config): array
    {
        if (! $config->isUsable()) {
            return ['ok' => false, 'message' => 'Faltan datos: URL base, modelo y (para Anthropic) el token.'];
        }

        $provider = $this->factory->make($config);
        $started = microtime(true);

        try {
            $reply = $provider->complete('Responde de forma breve.', [['role' => 'user', 'content' => 'Responde únicamente con la palabra OK.']], []);
        } catch (AiProviderException $e) {
            return ['ok' => false, 'message' => $e->friendly()];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'No se pudo conectar con el proveedor. Revisa la URL base y tu conexión.'];
        }

        $latency = (int) round((microtime(true) - $started) * 1000);

        $toolsOk = false;
        try {
            $probe = $provider->complete(
                'Usa las herramientas cuando se te pida.',
                [['role' => 'user', 'content' => 'Llama a la herramienta ping.']],
                [['name' => 'ping', 'description' => 'Devuelve pong. Úsala cuando te lo pidan.', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass()]]],
            );
            $toolsOk = $probe->wantsTools();
        } catch (Throwable) {
            $toolsOk = false;
        }

        return [
            'ok' => true,
            'message' => $toolsOk
                ? 'Conexión correcta y el modelo soporta herramientas.'
                : 'Conexión correcta, pero este modelo no usó herramientas: el asistente necesita un modelo con "tool calling" para consultar tus datos.',
            'latency_ms' => $latency,
            'reply' => mb_substr($reply->text, 0, 80),
            'tools_supported' => $toolsOk,
        ];
    }
}
