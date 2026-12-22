<?php

namespace App\Services;

use App\Models\Document;
use Carbon\Carbon;

/**
 * Expiry board and reminders for application documents (passports, medical forms, visas).
 * A reminder goes 60 and 14 days before the date, once per document per window. Past dates are
 * marked Expired. Each run is safe to repeat: idempotency keys stop a second send.
 */
class DocumentExpiry
{
    public const WINDOWS = [60, 14];

    /** @return array<string, \Illuminate\Support\Collection> bucket => documents */
    public static function board(?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $docs = Document::with(['application.family', 'application.student', 'documentType'])
            ->whereNotNull('expires_at')->where('status', '!=', 'Rejected')
            ->whereDate('expires_at', '<=', $today->copy()->addDays(90)->toDateString())
            ->orderBy('expires_at')->get();

        $days = fn (Document $d) => (int) $today->diffInDays(Carbon::parse($d->expires_at)->startOfDay(), false);

        return [
            'expired' => $docs->filter(fn ($d) => $days($d) < 0)->values(),
            'within30' => $docs->filter(fn ($d) => $days($d) >= 0 && $days($d) <= 30)->values(),
            'within60' => $docs->filter(fn ($d) => $days($d) > 30 && $days($d) <= 60)->values(),
            'within90' => $docs->filter(fn ($d) => $days($d) > 60 && $days($d) <= 90)->values(),
        ];
    }

    /** @return int number of documents marked Expired */
    public static function markExpired(?Carbon $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();

        return Document::whereNotNull('expires_at')->whereDate('expires_at', '<', $today->toDateString())
            ->whereIn('status', ['Pending', 'Verified'])
            ->update(['status' => 'Expired']);
    }

    /** @return int number of reminders sent (new sends only) */
    public static function remind(?Carbon $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $sent = 0;

        foreach (self::WINDOWS as $window) {
            $due = $today->copy()->addDays($window)->toDateString();
            $docs = Document::with('application.family', 'documentType')
                ->whereDate('expires_at', $due)->whereIn('status', ['Pending', 'Verified'])->get();

            foreach ($docs as $doc) {
                $family = $doc->application?->family;
                if (! $family) {
                    continue;
                }
                $m = MessageTemplates::forRecipient('admissions.document.expiring', ['document.name' => $doc->documentType->name, 'document.expires_on' => $doc->expires_at->format('d M Y')], $family);
                $key = "doc-expiry:{$doc->id}:{$window}:{$doc->version}";

                $result = Messaging::send('whatsapp', $doc->application, $family->primary_phone, $m['subject'], $m['body'], $key.':wa', purpose: Messaging::TRANSACTIONAL);
                Messaging::send('email', $doc->application, $family->primary_email, $m['subject'], $m['body'], $key.':email', purpose: Messaging::TRANSACTIONAL);
                $sent += $result ? 1 : 0;
            }
        }

        return $sent;
    }
}
