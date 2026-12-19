<?php

namespace App\Services;

use App\Models\Inquiry;
use App\Support\Tenant;
use Illuminate\Support\Str;

/**
 * Who the after-hours AI WhatsApp replies may answer. An admin approves autopilot in one of four scopes:
 *  - all: every conversation in the school
 *  - after: leads created on or after a date
 *  - source: leads from chosen sources, such as instagram, facebook, tiktok, snapchat, website or whatsapp
 *  - lead: individual leads, picked one by one
 * Brand new contacts (no lead yet) are answered only when the school turns on new_contacts, and then
 * only if an approval also covers them: scope all, or a source rule that includes whatsapp.
 */
class AiWhatsAppApprovals
{
    public const SCOPES = ['all', 'after', 'source', 'lead'];

    /** @return list<array{id: string, scope: string, after: ?string, sources: list<string>, lead_ids: list<int>, approved_by: ?int, approved_at: string}> */
    public static function rules(): array
    {
        return array_values((array) (Tenant::school()?->setting('ai_whatsapp.approvals', []) ?? []));
    }

    public static function newContactsAllowed(): bool
    {
        return (bool) (Tenant::school()?->setting('ai_whatsapp.new_contacts', false) ?? false);
    }

    /** Whether an AI reply may go to this contact. $known is false for a brand new contact. */
    public static function allows(Inquiry $lead, bool $known): bool
    {
        if (! $known && ! self::newContactsAllowed()) {
            return false;
        }

        foreach (self::rules() as $rule) {
            $match = match ($rule['scope']) {
                'all' => true,
                'after' => $lead->created_at && $rule['after'] && $lead->created_at->toDateString() >= $rule['after'],
                'source' => in_array(strtolower((string) $lead->source), $rule['sources'], true),
                'lead' => in_array($lead->id, $rule['lead_ids'], true),
                default => false,
            };
            if ($match) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $data */
    public static function approve(array $data, ?int $userId): array
    {
        $rule = [
            'id' => Str::random(8),
            'scope' => $data['scope'],
            'after' => $data['scope'] === 'after' ? $data['after'] : null,
            'sources' => $data['scope'] === 'source' ? array_values(array_unique(array_map('strtolower', $data['sources']))) : [],
            'lead_ids' => $data['scope'] === 'lead' ? array_values(array_unique(array_map('intval', $data['lead_ids']))) : [],
            'approved_by' => $userId,
            'approved_at' => now()->toIso8601String(),
        ];
        self::write(['approvals' => array_merge(self::rules(), [$rule])]);

        return $rule;
    }

    public static function revoke(string $id): void
    {
        self::write(['approvals' => array_values(array_filter(self::rules(), fn ($r) => $r['id'] !== $id))]);
    }

    public static function setNewContacts(bool $on): void
    {
        self::write(['new_contacts' => $on]);
    }

    /** Merges into the school's ai_whatsapp settings, so turning the feature on or off keeps the approvals. */
    public static function write(array $changes): void
    {
        $school = Tenant::school();
        $current = $school->setting('ai_whatsapp', []);
        $school->update(['settings' => array_replace($school->settings ?? [], ['ai_whatsapp' => array_replace((array) $current, $changes)])]);
    }
}
