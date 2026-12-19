<?php

namespace App\Services\Connectors;

use Illuminate\Support\Facades\Http;

/**
 * One-way sync from the CRM to ERPNext (Frappe REST API). Token auth: "token key:secret".
 * Pushes the student, and the family as a Customer. Invoices and payments are pushed by the
 * same pattern once the school confirms its item and company mapping.
 * Not yet tested against a live ERPNext: needs the school's URL and API key.
 */
class ErpNext
{
    /** @return array{ok: bool, status: int|null, error: string|null, name: string|null} */
    public static function pushCustomer(string $baseUrl, string $key, string $secret, string $familyName): array
    {
        return self::post($baseUrl, $key, $secret, 'Customer', [
            'customer_name' => $familyName,
            'customer_type' => 'Individual',
            'customer_group' => 'All Customer Groups',
            'territory' => 'All Territories',
        ]);
    }

    public static function pushStudent(string $baseUrl, string $key, string $secret, array $student): array
    {
        return self::post($baseUrl, $key, $secret, 'Student', [
            'first_name' => $student['first_name'],
            'last_name' => $student['last_name'],
            'date_of_birth' => $student['date_of_birth'] ?? null,
            'student_email_id' => $student['email'] ?? null,
        ]);
    }

    private static function post(string $baseUrl, string $key, string $secret, string $doctype, array $data): array
    {
        try {
            $res = Http::withHeaders(['Authorization' => 'token '.$key.':'.$secret, 'Accept' => 'application/json'])
                ->timeout(20)->post(rtrim($baseUrl, '/').'/api/resource/'.rawurlencode($doctype), $data);

            return [
                'ok' => $res->successful(),
                'status' => $res->status(),
                'error' => $res->successful() ? null : 'erpnext_'.$res->status(),
                'name' => $res->successful() ? data_get($res->json(), 'data.name') : null,
            ];
        } catch (\Throwable) {
            return ['ok' => false, 'status' => null, 'error' => 'erpnext_unreachable', 'name' => null];
        }
    }
}
