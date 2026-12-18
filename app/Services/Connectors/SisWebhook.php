<?php

namespace App\Services\Connectors;

use Illuminate\Support\Facades\Http;

/**
 * Sends an enrolment payload to a school's SIS endpoint. The body is signed with HMAC-SHA256
 * (X-Signature header) using the school's shared secret, so the SIS can check it came from us.
 */
class SisWebhook
{
    public static function sign(string $body, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $body, $secret);
    }

    /** @return array{ok: bool, status: int|null, error: string|null} */
    public static function send(string $url, string $secret, array $payload): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        try {
            $res = Http::withHeaders(['Content-Type' => 'application/json', 'X-Signature' => self::sign($body, $secret)])
                ->timeout(15)->withBody($body, 'application/json')->post($url);

            return ['ok' => $res->successful(), 'status' => $res->status(), 'error' => $res->successful() ? null : 'sis_'.$res->status()];
        } catch (\Throwable) {
            return ['ok' => false, 'status' => null, 'error' => 'sis_unreachable'];
        }
    }
}
