<?php

namespace App\Services;

use App\Models\Family;
use App\Models\MessageTemplate;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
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
        'inquiry.ref' => 'Inquiry reference',
        'application.ref' => 'Application reference',
        'stage.name' => 'Stage',
        'offer.letter' => 'Offer letter text',
        'offer.expires_on' => 'Offer expiry date',
        'offer.days_left' => 'Days left on the offer',
        'document.name' => 'Document name',
        'document.reason' => 'Reason for re-upload',
        'document.expires_on' => 'Document expiry date',
        'correction.note' => 'Corrections asked for',
        'alumnus.name' => 'Alumni name',
        'event.title' => 'Event title',
        'event.when' => 'Event date and time',
        'event.venue' => 'Event venue',
        'rsvp.link' => 'RSVP link',
        'report.name' => 'Report name',
        'report.rows' => 'Report row count',
        'report.link' => 'Report download link',
        'consent.title' => 'Consent form title',
        'ticket.ref' => 'Ticket reference',
        'ticket.subject' => 'Ticket subject',
        'ticket.reply' => 'Staff reply',
        'reenrolment.year' => 'Academic year',
        'reenrolment.deposit' => 'Re-enrolment deposit',
        'reenrolment.closes_on' => 'Closing date',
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
        'admissions.inquiry.ack' => [
            'label' => "Inquiry received (to the parent)",
            'languages' => [
                'en' => ['subject' => "We received your inquiry", 'body' => "Dear {{family.name}},\n\nThank you for your interest in {{school.name}}. Your reference is {{inquiry.ref}}. A member of our admissions team will contact you shortly.\n\nKind regards,\nAdmissions"],
                'ar' => ['subject' => "استلمنا استفساركم", 'body' => "عزيزي/عزيزتي {{family.name}}،\n\nشكرًا لاهتمامكم بـ {{school.name}}. رقمكم المرجعي هو {{inquiry.ref}}. سيتواصل معكم أحد أعضاء فريق القبول قريبًا.\n\nمع خالص التحية،\nقسم القبول"],
            ],
        ],
        'admissions.stage.update' => [
            'label' => "Application step update (stages set to tell the parent)",
            'languages' => [
                'en' => ['subject' => "Application update: {{stage.name}}", 'body' => "Dear {{family.name}},\n\nThe application for {{student.name}} ({{application.ref}}) is now at this step: {{stage.name}}. You can follow it in the parent portal.\n\n{{school.name}}"],
                'ar' => ['subject' => "تحديث الطلب: {{stage.name}}", 'body' => "عزيزي/عزيزتي {{family.name}}،\n\nطلب {{student.name}} ({{application.ref}}) الآن في مرحلة: {{stage.name}}. يمكنكم متابعته من بوابة ولي الأمر.\n\n{{school.name}}"],
            ],
        ],
        'admissions.decision.rejected' => [
            'label' => "Application not successful",
            'languages' => [
                'en' => ['subject' => "Your application to {{school.name}}", 'body' => "Dear {{family.name}},\n\nThank you for applying to {{school.name}} for {{student.name}}. After careful review, we are not able to offer a place this time. Our admissions team will be glad to talk this through with you. Reply to this message and we will call you.\n\n{{school.name}}"],
                'ar' => ['subject' => "طلبكم لدى {{school.name}}", 'body' => "عزيزي/عزيزتي {{family.name}}،\n\nنشكركم على التقديم إلى {{school.name}} لـ {{student.name}}. بعد مراجعة دقيقة، لا يمكننا تقديم مقعد هذه المرة. يسعد فريق القبول مناقشة ذلك معكم. يرجى الرد على هذه الرسالة وسنتصل بكم.\n\n{{school.name}}"],
            ],
        ],
        'admissions.decision.waitlisted' => [
            'label' => "Application on the waiting list",
            'languages' => [
                'en' => ['subject' => "Waiting list: {{student.name}}", 'body' => "Dear {{family.name}},\n\n{{student.name}}'s application ({{application.ref}}) is on our waiting list. We will contact you as soon as a place opens.\n\n{{school.name}}"],
                'ar' => ['subject' => "قائمة الانتظار: {{student.name}}", 'body' => "عزيزي/عزيزتي {{family.name}}،\n\nطلب {{student.name}} ({{application.ref}}) على قائمة الانتظار لدينا. سنتواصل معكم فور توفر مقعد.\n\n{{school.name}}"],
            ],
        ],
        'admissions.offer.sent' => [
            'label' => "Offer letter email",
            'languages' => [
                'en' => ['subject' => "Your admission offer", 'body' => "{{offer.letter}}\n\nYou can accept the offer in the parent portal."],
                'ar' => ['subject' => "عرض القبول", 'body' => "{{offer.letter}}\n\nيمكنكم قبول العرض من بوابة ولي الأمر."],
            ],
        ],
        'admissions.offer.reminder' => [
            'label' => "Offer expiry reminder",
            'languages' => [
                'en' => ['subject' => "Your offer expires in {{offer.days_left}} day(s)", 'body' => "Dear {{family.name}},\n\nYour admission offer expires on {{offer.expires_on}}. Please accept it in the parent portal to keep the place."],
                'ar' => ['subject' => "ينتهي عرضكم خلال {{offer.days_left}} يوم", 'body' => "عزيزي/عزيزتي {{family.name}}،\n\nينتهي عرض القبول بتاريخ {{offer.expires_on}}. يرجى قبوله من بوابة ولي الأمر للاحتفاظ بالمقعد."],
            ],
        ],
        'admissions.seat.available' => [
            'label' => "Seat available (waiting list)",
            'languages' => [
                'en' => ['subject' => "A seat is available", 'body' => "Dear {{family.name}},\n\nA seat is now available for {{student.name}} (application {{application.ref}}). Our admissions team will contact you about the next step."],
                'ar' => ['subject' => "يتوفر مقعد", 'body' => "عزيزي/عزيزتي {{family.name}}،\n\nأصبح هناك مقعد متاح لـ {{student.name}} (الطلب {{application.ref}}). سيتواصل معكم فريق القبول بشأن الخطوة التالية."],
            ],
        ],
        'admissions.document.reupload' => [
            'label' => "Document needs a new upload",
            'languages' => [
                'en' => ['subject' => "Document needs a new upload", 'body' => "Please upload your {{document.name}} again: {{document.reason}}. You can do this in the parent portal."],
                'ar' => ['subject' => "مستند يحتاج إلى إعادة رفع", 'body' => "يرجى رفع {{document.name}} مرة أخرى: {{document.reason}}. يمكنكم ذلك من بوابة ولي الأمر."],
            ],
        ],
        'admissions.document.expiring' => [
            'label' => "Document expiring soon",
            'languages' => [
                'en' => ['subject' => "Document expiring soon", 'body' => "Your {{document.name}} expires on {{document.expires_on}}. Please upload a renewed copy in the parent portal before then."],
                'ar' => ['subject' => "مستند على وشك الانتهاء", 'body' => "تنتهي صلاحية {{document.name}} بتاريخ {{document.expires_on}}. يرجى رفع نسخة مجددة من بوابة ولي الأمر قبل ذلك."],
            ],
        ],
        'admissions.correction.request' => [
            'label' => "Corrections needed",
            'languages' => [
                'en' => ['subject' => "Corrections needed", 'body' => "Please review and correct the details on application {{application.ref}}: {{correction.note}}. Open the parent portal to send the corrections."],
                'ar' => ['subject' => "مطلوب تصحيحات", 'body' => "يرجى مراجعة البيانات وتصحيحها في الطلب {{application.ref}}: {{correction.note}}. افتحوا بوابة ولي الأمر لإرسال التصحيحات."],
            ],
        ],
        'alumni.event.invite' => [
            'label' => "Alumni event invitation",
            'languages' => [
                'en' => ['subject' => "{{event.title}}", 'body' => "Dear {{alumnus.name}},\n\nYou are invited to {{event.title}}.\nDate: {{event.when}}\nPlace: {{event.venue}}\n\nPlease let us know whether you can come: {{rsvp.link}}\n\n{{school.name}}"],
                'ar' => ['subject' => "{{event.title}}", 'body' => "عزيزي/عزيزتي {{alumnus.name}}،\n\nيسعدنا دعوتكم إلى {{event.title}}.\nالتاريخ: {{event.when}}\nالمكان: {{event.venue}}\n\nيرجى إعلامنا بحضوركم: {{rsvp.link}}\n\n{{school.name}}"],
            ],
        ],
        'reenrolment.invite' => [
            'label' => "Re-enrolment invitation",
            'languages' => [
                'en' => ['subject' => "Confirm {{student.name}}'s place for {{reenrolment.year}}", 'body' => "Dear {{family.name}},\n\nPlease confirm {{student.name}}'s place for {{reenrolment.year}} in the parent portal. Closing date: {{reenrolment.closes_on}}. Deposit: {{reenrolment.deposit}}.\n\n{{school.name}}"],
                'ar' => ['subject' => "تأكيد مقعد {{student.name}} للعام {{reenrolment.year}}", 'body' => "عزيزي/عزيزتي {{family.name}}،\n\nيرجى تأكيد مقعد {{student.name}} للعام {{reenrolment.year}} من بوابة ولي الأمر. تاريخ الإغلاق: {{reenrolment.closes_on}}. مبلغ التأمين: {{reenrolment.deposit}}.\n\n{{school.name}}"],
            ],
        ],
        'reenrolment.reminder' => [
            'label' => "Re-enrolment reminder",
            'languages' => [
                'en' => ['subject' => "Reminder: {{student.name}}'s place for {{reenrolment.year}}", 'body' => "Dear {{family.name}},\n\nWe have not had your answer about {{student.name}} yet. Please reply in the parent portal. Closing date: {{reenrolment.closes_on}}.\n\n{{school.name}}"],
                'ar' => ['subject' => "تذكير: مقعد {{student.name}} للعام {{reenrolment.year}}", 'body' => "عزيزي/عزيزتي {{family.name}}،\n\nلم يصلنا ردكم بشأن {{student.name}} بعد. يرجى الرد من بوابة ولي الأمر. تاريخ الإغلاق: {{reenrolment.closes_on}}.\n\n{{school.name}}"],
            ],
        ],
        'reports.scheduled.ready' => [
            'label' => "Scheduled report ready (to staff)",
            'languages' => [
                'en' => ['subject' => "Report: {{report.name}}", 'body' => "The scheduled report \"{{report.name}}\" is ready ({{report.rows}} rows).\n\nDownload it here (the link works for 7 days and needs a login): {{report.link}}\n\nSent by {{school.name}}."],
                'ar' => ['subject' => "تقرير: {{report.name}}", 'body' => "التقرير المجدول \"{{report.name}}\" جاهز ({{report.rows}} صفًا).\n\nيمكن تنزيله من هنا (يعمل الرابط لمدة 7 أيام ويتطلب تسجيل الدخول): {{report.link}}\n\nأُرسل من {{school.name}}."],
            ],
        ],
        'sis.consent.reminder' => [
            'label' => "Consent form reminder (SIS)",
            'languages' => [
                'en' => ['subject' => "Consent needed: {{consent.title}}", 'body' => "Please sign the consent form \"{{consent.title}}\" for {{student.name}}. You can sign it in the parent portal."],
                'ar' => ['subject' => "مطلوب موافقة: {{consent.title}}", 'body' => "يرجى توقيع نموذج الموافقة \"{{consent.title}}\" الخاص بـ {{student.name}}. يمكنكم التوقيع من بوابة ولي الأمر."],
            ],
        ],
        'support.ticket.reply' => [
            'label' => "Reply to a support ticket (to the parent)",
            'languages' => [
                'en' => ['subject' => "Reply to your request {{ticket.ref}}: {{ticket.subject}}", 'body' => "Dear {{family.name}},\n\nWe have replied to your request:\n\n{{ticket.reply}}\n\nYou can answer in the parent portal.\n\n{{school.name}}"],
                'ar' => ['subject' => "رد على طلبكم {{ticket.ref}}: {{ticket.subject}}", 'body' => "عزيزي/عزيزتي {{family.name}}،\n\nلقد رددنا على طلبكم:\n\n{{ticket.reply}}\n\nيمكنكم الرد من بوابة ولي الأمر.\n\n{{school.name}}"],
            ],
        ],
    ];

    /** Adds any missing default rows for the current school. Existing wording is never overwritten. */
    public static function ensureDefaults(): void
    {
        $schoolId = Tenant::id();
        $now = now();
        $rows = [];
        foreach (self::DEFAULTS as $key => $def) {
            foreach ($def['languages'] as $language => $text) {
                $rows[] = [
                    'school_id' => $schoolId, 'key' => $key, 'language' => $language,
                    'subject' => $text['subject'], 'body' => $text['body'], 'wa_status' => 'Not submitted',
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        DB::table('message_templates')->insertOrIgnore($rows);
    }

    /** The language to write to this record's family in: en or ar. */
    public static function languageOf(?Model $who): string
    {
        $language = match (true) {
            $who instanceof Family => $who->preferred_language,
            $who instanceof \App\Models\Inquiry => $who->language,
            $who instanceof \App\Models\Guardian, $who instanceof \App\Models\Application, $who instanceof \App\Models\Student => $who->family?->preferred_language,
            default => null,
        } ?: (Tenant::school()?->default_locale ?: 'en');

        return in_array($language, ['en', 'ar'], true) ? $language : 'en';
    }

    /** @return array{subject: string, body: string} */
    public static function forRecipient(string $key, array $values, ?Model $who): array
    {
        return self::render($key, $values, [self::languageOf($who)]);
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
            'inquiry.ref' => 'INQ-26-000045',
            'application.ref' => 'APP-26-000045',
            'stage.name' => 'Documents Pending',
            'offer.letter' => 'We are pleased to offer a place.',
            'offer.expires_on' => '15 Jan 2027',
            'offer.days_left' => '3',
            'document.name' => 'Passport',
            'document.reason' => 'The copy is not readable',
            'document.expires_on' => '15 Jan 2027',
            'correction.note' => 'Please check the date of birth',
            'alumnus.name' => 'Alumni Name',
            'event.title' => 'Alumni evening',
            'event.when' => '15 Jan 2027, 18:00',
            'event.venue' => 'Main hall',
            'rsvp.link' => 'https://example.test/rsvp',
            'report.name' => 'Open leads',
            'report.rows' => '25',
            'report.link' => 'https://example.test/report',
            'consent.title' => 'School trip',
            'ticket.ref' => 'TKT-26-000045',
            'ticket.subject' => 'Question about fees',
            'ticket.reply' => 'Thank you, we have checked this.',
            'reenrolment.year' => \App\Support\YearLabel::format(2027),
            'reenrolment.deposit' => Tenant::school()->formatMoney(50000),
            'reenrolment.closes_on' => '15 Mar 2027',
        ];
    }
}
