<?php

namespace App\Services\Assistant\Providers;

use App\Services\Assistant\AiResponse;

/**
 * Contrato común. Los mensajes usan un formato neutral que cada driver traduce a su API:
 *   ['role' => 'user', 'content' => string]
 *   ['role' => 'assistant', 'content' => string, 'tool_calls' => [['id','name','input'], ...]]
 *   ['role' => 'tool', 'tool_call_id' => string, 'content' => string, 'is_error' => bool]
 * Las herramientas llegan como ['name','description','input_schema' (JSON Schema)].
 */
interface AiProvider
{
    /**
     * @param  array<int,array<string,mixed>>  $messages
     * @param  array<int,array<string,mixed>>  $tools
     */
    public function complete(string $system, array $messages, array $tools): AiResponse;
}
