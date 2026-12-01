<?php

namespace App\Services\Assistant;

use App\Services\Assistant\Providers\AiProvider;
use App\Services\Assistant\Providers\AnthropicProvider;
use App\Services\Assistant\Providers\OpenAiCompatibleProvider;
use InvalidArgumentException;

class AiProviderFactory
{
    public function make(AiConfig $config): AiProvider
    {
        return match ($config->driver) {
            'anthropic' => new AnthropicProvider($config),
            'openai_compatible' => new OpenAiCompatibleProvider($config),
            default => throw new InvalidArgumentException("Driver de IA no soportado: {$config->driver}"),
        };
    }
}
