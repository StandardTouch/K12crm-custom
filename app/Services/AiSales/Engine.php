<?php

namespace App\Services\AiSales;

/** One contract for every way the CRM talks to a model. Callers never know which driver answered. */
interface Engine
{
    public function name(): string;

    /** Returns text, or null when the engine cannot answer, so the caller falls back to rules and canned text. */
    public function complete(string $system, string $prompt, int $maxTokens = 400): ?string;
}
