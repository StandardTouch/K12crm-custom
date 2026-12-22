<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * HyperPay (Copy and Pay) driver. Creates a checkout for an invoice and reads its result.
 * Base URLs: test eu-test.oppwa.com, live oppwa.com. Endpoints follow the public Copy and Pay
 * reference (POST /v1/checkouts, GET /v1/checkouts/{id}/payment). Not verified with a live
 * merchant account yet; test entity ID and bearer token are needed.
 */
class HyperPay
{
    /** Result codes HyperPay documents as successful (000.000.x, 000.100.1xx, 000.3xx, 000.6xx). */
    private const SUCCESS = '/^(000\.000\.|000\.100\.1|000\.[36])/';

    public function __construct(private string $entityId, private string $token, private bool $live = false) {}

    public static function fromConfig(array $cfg): self
    {
        return new self($cfg['entity_id'] ?? '', $cfg['access_token'] ?? '', ($cfg['mode'] ?? 'test') === 'live');
    }

    public function baseUrl(): string
    {
        return $this->live ? 'https://oppwa.com' : 'https://eu-test.oppwa.com';
    }

    /** @return array{ok: bool, checkout_id: ?string, error: ?string} */
    public function createCheckout(int $amountMinor, string $currency, string $merchantTransactionId, int $decimals = 2): array
    {
        if ($this->entityId === '' || $this->token === '') {
            return ['ok' => false, 'checkout_id' => null, 'error' => 'hyperpay_not_configured'];
        }
        $amount = number_format($amountMinor / (10 ** $decimals), $decimals, '.', '');
        $res = Http::withToken($this->token)->asForm()->timeout(15)->post($this->baseUrl().'/v1/checkouts', [
            'entityId' => $this->entityId, 'amount' => $amount, 'currency' => $currency,
            'paymentType' => 'DB', 'merchantTransactionId' => $merchantTransactionId,
        ]);
        $json = $res->json() ?? [];
        $code = $json['result']['code'] ?? '';
        // 000.200.xxx means the checkout was created and is waiting for the parent to pay.
        $ok = $res->successful() && preg_match('/^000\.200\./', $code) === 1 && filled($json['id'] ?? null);

        return ['ok' => $ok, 'checkout_id' => $json['id'] ?? null, 'error' => $ok ? null : ($json['result']['description'] ?? 'hyperpay_http_'.$res->status())];
    }

    /** @return array{ok: bool, reference: ?string, error: ?string} */
    public function refund(string $paymentId, int $amountMinor, string $currency, int $decimals): array
    {
        if ($this->entityId === '' || $this->token === '') {
            return ['ok' => false, 'reference' => null, 'error' => 'configuration_pending'];
        }
        $res = Http::withToken($this->token)->asForm()->timeout(15)->post($this->baseUrl().'/v1/payments/'.$paymentId, [
            'entityId' => $this->entityId, 'amount' => number_format($amountMinor / (10 ** $decimals), $decimals, '.', ''),
            'currency' => $currency, 'paymentType' => 'RF',
        ]);
        $ok = $res->successful() && preg_match(self::SUCCESS, (string) $res->json('result.code')) === 1;
        Log::info('hyperpay.refund', ['payment' => $paymentId, 'ok' => $ok, 'id' => $res->json('id')]);

        return ['ok' => $ok, 'reference' => $res->json('id'), 'error' => $ok ? null : ($res->json('result.description') ?? 'hyperpay_http_'.$res->status())];
    }

    /** @return array{ok: bool, paid: bool, error: ?string, amount: ?string, currency: ?string, merchant_transaction_id: ?string} */
    public function paymentStatus(string $checkoutId): array
    {
        $res = Http::withToken($this->token)->timeout(15)->get($this->baseUrl().'/v1/checkouts/'.$checkoutId.'/payment', ['entityId' => $this->entityId]);
        $code = $res->json('result.code') ?? '';
        $paid = $res->successful() && preg_match(self::SUCCESS, $code) === 1;

        return [
            'ok' => $res->successful(),
            'paid' => $paid,
            'error' => $paid ? null : ($res->json('result.description') ?? 'not_paid'),
            'amount' => $res->json('amount'),
            'currency' => $res->json('currency'),
            'merchant_transaction_id' => $res->json('merchantTransactionId'),
            'payment_id' => $res->json('id'),
        ];
    }
}
