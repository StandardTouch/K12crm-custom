<?php

namespace App\Services;

use App\Models\Family;
use App\Models\MessageTemplate;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Message templates in English and Arabic, with merge fields like {{student.name}}.
 *
 * Each school starts with the default wording below (seeded the first time a template is used),
 * and admins can change it. A missing language falls back to English. WhatsApp sends a template
 * only once it is approved; until then the message goes out by SMS, or by email if there is no phone.
 */
class MessageTemplates
{
    public const FIELDS = [
        'family.name' => 'Family name',
        'student.name' => 'Student name',
        'school.name' => 'School name',
        'invoice.number' => 'Invoice number',
        'invoice.balance' => 'Balance due',
        'invoice.due_date' => 'Due date',
        'appointment.title' => 'Appointment title',
        'appointment.when' => 'Appointment date and time',
        'appointment.calendar_link' => 'Calendar file link',
    ];

    public const WA_STATUSES = ['Not submitted', 'Pending', 'Approved', 'Rejected'];

    /** key => label, and the default subject and body per language */
    public const DEFAULTS = [
        'payment.reminder.due' => [
            'label' => 'Payment reminder (3 days before and on the due date)',
            'languages' => [
                'en' => ['subject' => 'Payment reminder {{invoice.number}}', 'body' => 'Hello {{family.name}}, a reminder that {{invoice.balance}} is due for {{student.name}} on {{invoice.due_date}} (invoice {{invoice.number}}). You can pay from the parent portal, or reply to this message if you need help.'],
                'ar' => ['subject' => 'تذكير بالدفع {{invoice.number}}', 'body' => 'مرحبًا {{family.name}}، تذكير بأن مبلغ {{invoice.balance}} مستحق عن {{student.name}} بتاريخ {{invoice.due_date}} (الفاتورة {{invoice.number}}). يمكنكم الدفع من بوابة ولي الأمر، أو الرد على هذه الرسالة إن احتجتم إلى مساعدة.'],
            ],
        ],
        'payment.reminder.overdue' => [
            'label' => 'Overdue payment (7 days after the due date)',
            'languages' => [
                'en' => ['subject' => 'Overdue invoice {{invoice.number}}', 'body' => 'Hello {{family.name}}, invoice {{invoice.number}} for {{student.name}} was due on {{invoice.due_date}}, and {{invoice.balance}} is still outstanding. Please pay from the parent portal, or reply to this message and we will help.'],
                'ar' => ['subject' => 'فاتورة متأخرة {{invoice.number}}', 'body' => 'مرحبًا {{family.name}}، الفاتورة {{invoice.number}} الخاصة بـ {{student.name}} كان موعد استحقاقها {{invoice.due_date}}، ولا يزال مبلغ {{invoice.balance}} غير مسدد. يرجى السداد من بوابة ولي الأمر، أو الرد على هذه الرسالة لنساعدكم.'],
            ],
        ],
        'appointment.booked' => [
            'label' => 'Appointment booked (confirmation)',
            'languages' => [
                'en' => ['subject' => 'Booked: {{appointment.title}}', 'body' => "Hello {{family.name}}, {{appointment.title}} is booked for {{appointment.when}}.\n\nAdd it to your calendar: {{appointment.calendar_link}}\n\nTo change it, reply to this message."],
                'ar' => ['subject' => 'تم الحجز: {{appointment.title}}', 'body' => "مرحبًا {{family.name}}، تم حجز {{appointment.title}} بتاريخ {{appointment.when}}.\n\nأضفه إلى تقويمك: {{appointment.calendar_link}}\n\nلتغيير الموعد، ردّوا على هذه الرسالة."],
            ],
        ],
        'appointment.reminder' => [
            'label' => 'Appointment reminder (24 hours and 2 hours before)',
            'languages' => [
                'en' => ['subject' => 'Reminder: {{appointment.title}}', 'body' => "Reminder: {{appointment.title}} for {{student.name}} is on {{appointment.when}}.\n\nAdd it to your calendar: {{appointment.calendar_link}}\n\nTo move it, reply to this message and we will find another time."],
            ],
        ],
    ];

    /** Adds any missing default rows for the current school. Existing wording is never overwritten. */
    public static function ensureDefaults(): void
    {
        $schoolId = Tenant::id();
        $now = now();
        foreach (self::DEFAULTS as $key => $def) {
            foreach ($def['languages'] as $language => $text) {
                DB::table('message_templates')->insertOrIgnore([
                    'school_id' => $schoolId, 'key' => $key, 'language' => $language,
                    'subject' => $text['subject'], 'body' => $text['body'], 'wa_status' => 'Not submitted',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public static function find(string $key, string $language): ?MessageTemplate
    {
        self::ensureDefaults();

        return MessageTemplate::where('key', $key)->where('language', $language)->first()
            ?? MessageTemplate::where('key', $key)->where('language', 'en')->first();
    }

    /**
     * Renders one message. With several languages the parts are joined, English first.
     *
     * @return array{subject: string, body: string}
     */
    public static function render(string $key, array $values, array $languages = ['en']): array
    {
        $subjects = [];
        $bodies = [];

        foreach ($languages as $language) {
            $template = self::find($key, $language);
            if (! $template) {
                continue;
            }
            $subjects[] = self::fill((string) $template->subject, $values);
            $bodies[] = self::fill($template->body, $values);
        }

        return [
            'subject' => $subjects[0] ?? '',
            'body' => implode("\n\n", $bodies),
        ];
    }

    public static function fill(string $text, array $values): string
    {
        return preg_replace_callback('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', function ($m) use ($values) {
            return array_key_exists($m[1], $values) ? (string) $values[$m[1]] : '';
        }, $text);
    }

    /** Merge-field names used in the text that this system does not know. */
    public static function unknownFields(string ...$texts): array
    {
        $unknown = [];
        foreach ($texts as $text) {
            preg_match_all('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', $text, $found);
            foreach ($found[1] as $name) {
                if (! array_key_exists($name, self::FIELDS)) {
                    $unknown[$name] = true;
                }
            }
        }

        return array_keys($unknown);
    }

    /**
     * WhatsApp is used for a template only when every language of it is approved.
     * Otherwise the message goes by SMS, or by email when there is no phone.
     */
    public static function channelFor(string $key, string $channel, Family $family): string
    {
        if ($channel !== 'whatsapp') {
            return $channel;
        }

        self::ensureDefaults();
        $rows = MessageTemplate::where('key', $key)->get();
        if ($rows->isNotEmpty() && $rows->every(fn ($r) => $r->wa_status === 'Approved')) {
            return 'whatsapp';
        }

        if ($family->primary_phone) {
            return 'sms';
        }

        return 'email';
    }

    /** Sample values for previews in the settings screen. */
    public static function sample(): array
    {
        return [
            'family.name' => 'Parent Name',
            'student.name' => 'Student Name',
            'school.name' => Tenant::school()->name,
            'invoice.number' => 'INV-26-000123',
            'invoice.balance' => Tenant::school()->formatMoney(105000),
            'invoice.due_date' => '15 Dec 2026',
            'appointment.title' => 'Parent interview',
            'appointment.when' => 'Mon 14 Dec 2026, 10:00',
            'appointment.calendar_link' => 'https://example.test/calendar.ics',
        ];
    }
}
