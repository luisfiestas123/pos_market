<?php

/*
 * Asistente de negocio con IA — independiente de proveedor.
 *
 * Se configura desde la pantalla "Ajustes > Asistente IA" (guardado en la base de datos, token cifrado).
 * Los valores de este archivo (.env) sirven como alternativa cuando no hay nada guardado en pantalla.
 *
 * Drivers:
 *  - anthropic          API nativa de Anthropic (/messages)
 *  - openai_compatible  Cualquier servicio con API estilo OpenAI (/chat/completions): OpenAI, Gemini, Groq,
 *                       OpenRouter, DeepSeek, Mistral, Together, Ollama/LM Studio/vLLM locales, etc.
 *
 * El modelo debe soportar "tool calling" (llamada a funciones); la pantalla de ajustes lo comprueba.
 */
return [
    'driver' => env('ASSISTANT_DRIVER', env('ANTHROPIC_API_KEY') ? 'anthropic' : 'openai_compatible'),
    'base_url' => env('ASSISTANT_BASE_URL'),
    'api_key' => env('ASSISTANT_API_KEY', env('ANTHROPIC_API_KEY')),
    'model' => env('ASSISTANT_MODEL', env('ANTHROPIC_MODEL', env('ANTHROPIC_API_KEY') ? 'claude-sonnet-5-5' : null)),

    'max_tokens' => (int) env('ASSISTANT_MAX_TOKENS', 1024),
    'temperature' => env('ASSISTANT_TEMPERATURE'),            // null = el valor por defecto del proveedor
    'max_tokens_param' => env('ASSISTANT_MAX_TOKENS_PARAM', 'max_tokens'), // max_tokens | max_completion_tokens | none
    'timeout' => (int) env('ASSISTANT_TIMEOUT', 60),
    'max_steps' => 6,        // máximo de rondas de consulta de datos por pregunta
    'anthropic_version' => '2023-06-01',

    // false = al asistente se le envía "Cliente 123" en vez del nombre real
    'share_customer_names' => (bool) env('ASSISTANT_SHARE_CUSTOMER_NAMES', true),

    // Atajos de la pantalla de ajustes (verifica la URL en la documentación de tu proveedor: pueden cambiar)
    'presets' => [
        'anthropic' => ['label' => 'Anthropic (Claude)', 'driver' => 'anthropic', 'base_url' => 'https://api.anthropic.com/v1'],
        'openai' => ['label' => 'OpenAI', 'driver' => 'openai_compatible', 'base_url' => 'https://api.openai.com/v1'],
        'gemini' => ['label' => 'Google Gemini (modo compatible con OpenAI)', 'driver' => 'openai_compatible', 'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai'],
        'openrouter' => ['label' => 'OpenRouter (muchos modelos con un solo token)', 'driver' => 'openai_compatible', 'base_url' => 'https://openrouter.ai/api/v1'],
        'groq' => ['label' => 'Groq', 'driver' => 'openai_compatible', 'base_url' => 'https://api.groq.com/openai/v1'],
        'deepseek' => ['label' => 'DeepSeek', 'driver' => 'openai_compatible', 'base_url' => 'https://api.deepseek.com/v1'],
        'mistral' => ['label' => 'Mistral', 'driver' => 'openai_compatible', 'base_url' => 'https://api.mistral.ai/v1'],
        'together' => ['label' => 'Together AI', 'driver' => 'openai_compatible', 'base_url' => 'https://api.together.xyz/v1'],
        'ollama' => ['label' => 'Ollama / modelo local (sin enviar datos a terceros)', 'driver' => 'openai_compatible', 'base_url' => 'http://localhost:11434/v1'],
        'custom' => ['label' => 'Otro servicio compatible con OpenAI', 'driver' => 'openai_compatible', 'base_url' => ''],
    ],
];
