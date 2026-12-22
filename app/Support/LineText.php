<?php

namespace App\Support;

/** System invoice lines are stored in English and translated only when shown. */
final class LineText
{
    private const MAP = [
        'Deposit (refundable)' => 'ui.lines.deposit_refundable',
        'Deposit (non-refundable)' => 'ui.lines.deposit_non_refundable',
        'Deposit credit' => 'ui.lines.deposit_credit',
    ];

    public static function show(string $description): string
    {
        return isset(self::MAP[$description]) ? __(self::MAP[$description]) : $description;
    }
}
