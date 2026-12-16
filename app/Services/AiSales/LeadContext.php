<?php

namespace App\Services\AiSales;

use App\Models\Inquiry;
use App\Models\LeadMemory;
use App\Services\Ai;

/**
 * Builds the text that may go to a model. Data minimisation: without the school's "send record text" switch only
 * non-identifying facts go out (grade, campus, source, stage, confirmed memory kinds). Never names, phones or emails.
 */
class LeadContext
{
    /** @return array{text:string, fields:array<int,string>} */
    public static function build(Inquiry $lead): array
    {
        $fields = ['grade', 'campus', 'source', 'status', 'days_since_created'];
        $lines = [
            'Grade: '.($lead->grade?->name ?? 'unknown'),
            'Campus: '.($lead->campus?->name ?? 'unknown'),
            'Source: '.$lead->source,
            'Stage: '.$lead->status,
            'Days since enquiry: '.(int) $lead->created_at->diffInDays(now()),
        ];

        $memory = LeadMemory::where('inquiry_id', $lead->id)->where('status', '!=', 'superseded')->latest()->take(10)->get();
        if ($memory->isNotEmpty()) {
            $fields[] = 'lead_memory';
            foreach ($memory as $m) {
                $lines[] = "Memory ({$m->kind}, {$m->status}): ".(Ai::maySendRecords() ? $m->text : '[withheld]');
            }
        }

        if (Ai::maySendRecords()) {
            $fields = array_merge($fields, ['child_first_name', 'inquiry_message', 'recent_activity']);
            $lines[] = 'Parent message: '.($lead->message ?: 'none');
            foreach ($lead->activities()->take(6)->get() as $a) {
                $lines[] = '- '.$a->created_at->format('d M').': '.$a->body;
            }
        }

        return ['text' => implode("\n", $lines), 'fields' => $fields];
    }
}
