<?php

namespace App\Services\AiSales;

use App\Models\HermesProfile;
use Illuminate\Support\Facades\Http;

/** Calls the school's own Hermes profile over HTTPS with its per-school key. Only used when the profile is Ready. */
class HermesEngine implements Engine
{
    public function __construct(private HermesProfile $profile) {}

    public function name(): string
    {
        return 'hermes';
    }

    public function complete(string $system, string $prompt, int $maxTokens = 400): ?string
    {
        try {
            $res = Http::withToken($this->profile->api_key)->acceptJson()->timeout(20)
                ->post(rtrim($this->profile->endpoint, '/').'/chat/completions', [
                    'max_tokens' => $maxTokens,
                    'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $prompt]],
                ]);
            $text = $res->successful() ? data_get($res->json(), 'choices.0.message.content') : null;

            return filled($text) ? trim($text) : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
