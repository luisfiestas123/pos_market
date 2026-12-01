<?php

namespace App\Services\Assistant;

use App\Models\AiSetting;

/** Configuración efectiva del proveedor de IA (venga de la pantalla de ajustes o del .env). */
final class AiConfig
{
    /** @param array<string,string> $headers */
    public function __construct(
        public string $driver,
        public string $baseUrl,
        public ?string $apiKey,
        public string $model,
        public int $maxTokens = 1024,
        public ?float $temperature = null,
        public string $maxTokensParam = 'max_tokens',
        public array $headers = [],
        public int $timeout = 60,
        public bool $shareCustomerNames = true,
    ) {}

    public static function fromSetting(AiSetting $s): self
    {
        return new self(
            driver: $s->driver,
            baseUrl: $s->base_url,
            apiKey: $s->api_key ?: null,
            model: $s->model,
            maxTokens: (int) $s->max_tokens,
            temperature: $s->temperature,
            maxTokensParam: $s->max_tokens_param,
            headers: $s->extra_headers ?? [],
            timeout: (int) config('assistant.timeout'),
            shareCustomerNames: (bool) $s->share_customer_names,
        );
    }

    public static function fromEnv(): ?self
    {
        $driver = (string) config('assistant.driver');
        $temperature = config('assistant.temperature');

        $config = new self(
            driver: $driver,
            baseUrl: (string) (config('assistant.base_url') ?: self::defaultBaseUrl($driver)),
            apiKey: config('assistant.api_key') ?: null,
            model: (string) config('assistant.model'),
            maxTokens: (int) config('assistant.max_tokens'),
            temperature: $temperature === null || $temperature === '' ? null : (float) $temperature,
            maxTokensParam: (string) config('assistant.max_tokens_param'),
            timeout: (int) config('assistant.timeout'),
            shareCustomerNames: (bool) config('assistant.share_customer_names'),
        );

        return $config->isUsable() ? $config : null;
    }

    public static function defaultBaseUrl(string $driver): string
    {
        return $driver === 'anthropic' ? 'https://api.anthropic.com/v1' : '';
    }

    /** Anthropic exige token; los servicios compatibles con OpenAI pueden no pedirlo (modelos locales). */
    public function isUsable(): bool
    {
        return $this->model !== '' && $this->baseUrl !== ''
            && ($this->driver !== 'anthropic' || filled($this->apiKey));
    }
}
