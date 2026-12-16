<?php

namespace App\Services\AiSales;

use App\Models\LeadMemory;

class Memory
{
    public const KINDS = ['preference', 'objection', 'fact', 'question', 'commitment', 'next_action'];

    public static function add(int $leadId, string $kind, string $text, string $source = 'staff', ?int $userId = null, ?array $evidence = null): LeadMemory
    {
        $schoolId = \App\Models\Inquiry::withoutGlobalScopes()->findOrFail($leadId)->school_id;

        return LeadMemory::create([
            'school_id' => $schoolId,
            'inquiry_id' => $leadId, 'kind' => $kind, 'text' => $text, 'source' => $source,
            'status' => $source === 'staff' ? 'confirmed' : 'unconfirmed', 'user_id' => $userId, 'evidence' => $evidence,
        ]);
    }

    public static function confirm(LeadMemory $m, int $userId): void
    {
        $m->update(['status' => 'confirmed', 'user_id' => $userId]);
    }

    /** A staff edit never overwrites: the old item is kept as superseded and the new one points to its provenance. */
    public static function edit(LeadMemory $m, string $text, int $userId): LeadMemory
    {
        $new = self::add($m->inquiry_id, $m->kind, $text, 'staff', $userId, $m->evidence);
        $m->update(['status' => 'superseded', 'superseded_by' => $new->id]);

        return $new;
    }
}
