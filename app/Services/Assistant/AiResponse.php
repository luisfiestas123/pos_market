<?php

namespace App\Services\Assistant;

final class AiResponse
{
    /** @param array<int,array{id:string,name:string,input:array<string,mixed>}> $toolCalls */
    public function __construct(public string $text, public array $toolCalls = []) {}

    public function wantsTools(): bool
    {
        return $this->toolCalls !== [];
    }
}
