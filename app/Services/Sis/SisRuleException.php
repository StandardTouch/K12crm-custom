<?php

namespace App\Services\Sis;

use RuntimeException;

/**
 * A business rule stopped a SIS write (no active year, sibling merge refused, invalid move date...).
 * The message is already translated and safe to show to the user.
 */
class SisRuleException extends RuntimeException
{
    public ?string $errorCode = null;

    public static function coded(string $message, string $code): self
    {
        $e = new self($message);
        $e->errorCode = $code;

        return $e;
    }
}
