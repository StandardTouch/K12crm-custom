<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A mail server on the public internet. Stops the SMTP screen being used to probe internal addresses. */
class PublicMailHost implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $host = strtolower(trim((string) $value));
        $ips = [$host];

        if (! filter_var($host, FILTER_VALIDATE_IP)) {
            // A full domain name only: no "localhost", single labels or numeric address shorthands.
            if (! preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $host)
                || preg_match('/\.(localhost|local|internal)$/', $host)) {
                $fail('platform_email.hostNotAllowed')->translate();

                return;
            }
            $records = @dns_get_record($host, DNS_AAAA) ?: [];
            $ips = array_merge(gethostbynamel($host) ?: [], array_column($records, 'ipv6'));
            if (! $ips) {
                $fail('platform_email.hostNotFound')->translate();

                return;
            }
        }

        foreach ($ips as $ip) {
            if (str_starts_with($ip, '::') || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                $fail('platform_email.hostNotAllowed')->translate();

                return;
            }
        }
    }
}
