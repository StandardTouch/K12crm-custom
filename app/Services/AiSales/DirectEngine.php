<?php

namespace App\Services\AiSales;

use App\Services\Ai;

/** The Claude or OpenRouter call already used by the rest of the CRM. */
class DirectEngine implements Engine
{
    public function name(): string
    {
        return 'direct';
    }

    public function complete(string $system, string $prompt, int $maxTokens = 400): ?string
    {
        return Ai::complete($system, $prompt, $maxTokens);
    }
}
