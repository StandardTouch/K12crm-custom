<?php

namespace App\Services\AiSales;

/** Used when no model is reachable. Always declines, so rules and canned text answer. */
class NullEngine implements Engine
{
    public function name(): string
    {
        return 'null';
    }

    public function complete(string $system, string $prompt, int $maxTokens = 400): ?string
    {
        return null;
    }
}
