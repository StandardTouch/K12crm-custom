<?php

namespace App\Services;

use App\Models\School;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Support tickets with SLA timers. SLA hours count only working hours:
 * 08:00 to 16:00 school time, on working days (Friday and Saturday in Saudi Arabia,
 * Saturday and Sunday elsewhere). Targets are configurable per school in settings.
 */
class Tickets
{
    /** Working hours per priority. Urgent 4, normal 24, low 72. */
    public const SLA_HOURS = ['urgent' => 4, 'normal' => 24, 'low' => 72];

    public const WINDOW_START = 8;
    public const WINDOW_END = 16;

    public static function open(array $data, string $channel, ?int $familyId, ?int $staffId = null): Ticket
    {
        $school = Tenant::school();
        $priority = $data['priority'] ?? 'normal';
        $priority = in_array($priority, Ticket::PRIORITIES, true) ? $priority : 'normal';
        $now = now();
        $category = $data['category'] ?? 'general';

        return DB::transaction(function () use ($data, $channel, $familyId, $staffId, $priority, $school, $now, $category) {
            $ticket = Ticket::create([
                'ref_no' => Sequences::next('TKT'),
                'family_id' => $familyId,
                'subject' => mb_substr($data['subject'], 0, 160),
                'category' => in_array($category, Ticket::CATEGORIES, true) ? $category : 'general',
                'priority' => $priority,
                'channel' => $channel,
                'status' => 'Open',
                'sla_due_at' => self::dueAt($now, self::SLA_HOURS[$priority], $school),
            ]);

            TicketMessage::create([
                'ticket_id' => $ticket->id,
                'author_type' => $staffId ? 'staff' : 'parent',
                'author_id' => $staffId,
                'body' => $data['body'],
            ]);

            StatusChanges::record($ticket, null, 'Open', $staffId ? 'staff' : ($channel === 'portal' ? 'parent' : 'system'), $staffId);

            Activities::log($ticket, 'system', 'Ticket opened ('.$priority.', SLA '.self::SLA_HOURS[$priority].' working hours).', $staffId);

            return $ticket;
        });
    }

    /**
     * A ticket from an inbound inbox message. The message becomes the first entry (from the parent),
     * the family is linked when the conversation is with a family, and the ticket keeps the message id.
     * Making a second ticket from the same message returns the first one.
     */
    public static function fromMessage(\App\Models\Message $message, int $userId): Ticket
    {
        if ($existing = Ticket::where('source_message_id', $message->id)->first()) {
            return $existing;
        }

        $family = $message->regarding instanceof \App\Models\Family ? $message->regarding : null;
        $ticket = self::open([
            'subject' => mb_substr(trim(preg_replace('/\s+/', ' ', $message->body)), 0, 80),
            'body' => $message->body,
        ], $message->channel, $family?->id);
        $ticket->update(['source_message_id' => $message->id]);

        Activities::log($ticket, 'system', 'Made from an inbox message.', $userId);
        if ($family) {
            Activities::log($family, 'ticket', 'Support ticket '.$ticket->ref_no.' opened from an inbox message.', $userId);
        }

        return $ticket;
    }

    /** Parent message on an open ticket. Moves it back to Open. */
    public static function parentReply(Ticket $ticket, string $body, ?int $guardianId = null): TicketMessage
    {
        $message = TicketMessage::create(['ticket_id' => $ticket->id, 'author_type' => 'parent', 'body' => $body]);
        if ($ticket->status === 'Waiting on parent') {
            $ticket->update(['status' => 'Open']);
            StatusChanges::record($ticket, 'Waiting on parent', 'Open', 'parent', $guardianId);
        }

        return $message;
    }

    /** Staff reply. The first one stops the first-response clock, and the ticket waits on the parent. */
    public static function staffReply(Ticket $ticket, string $body, int $userId): TicketMessage
    {
        $message = TicketMessage::create(['ticket_id' => $ticket->id, 'author_type' => 'staff', 'author_id' => $userId, 'body' => $body]);
        $from = $ticket->status;
        $updates = ['status' => 'Waiting on parent'];
        if (!$ticket->first_response_at) {
            $updates['first_response_at'] = now();
        }
        $ticket->update($updates);
        StatusChanges::record($ticket, $from, 'Waiting on parent', 'staff', $userId);
        self::emailReply($ticket, $message);

        return $message;
    }

    /** The family hears by email when staff answer their ticket. */
    private static function emailReply(Ticket $ticket, TicketMessage $reply): void
    {
        $family = $ticket->family;
        if (! $family?->primary_email) {
            return;
        }
        $m = MessageTemplates::forRecipient('support.ticket.reply', [
            'family.name' => $family->name, 'ticket.ref' => $ticket->ref_no, 'ticket.subject' => $ticket->subject,
            'ticket.reply' => $reply->body, 'school.name' => Tenant::school()?->name ?? '',
        ], $family);
        Messaging::send('email', $ticket, $family->primary_email, $m['subject'], $m['body'], 'ticket-reply:'.$reply->id, purpose: Messaging::TRANSACTIONAL);
    }

    public static function resolve(Ticket $ticket, ?int $userId = null): void
    {
        $userId ??= auth('web')->id();
        $from = $ticket->status;
        $ticket->update(['status' => 'Resolved', 'resolved_at' => now()]);
        StatusChanges::record($ticket, $from, 'Resolved', 'staff', $userId);
        Activities::log($ticket, 'system', 'Ticket resolved.', $userId);
    }

    /**
     * Marks tickets past their SLA. Returns the tickets newly breached, so each breach fires once.
     * Run every 15 minutes by the scheduler.
     */
    /** Only the current school's tickets. Returns [] when no school is in context. */
    public static function checkBreaches(): array
    {
        $schoolId = Tenant::id();
        if ($schoolId === null) {
            return [];
        }
        $newly = [];
        Ticket::query()->where('tickets.school_id', $schoolId)->whereIn('status', ['Open', 'Waiting on parent'])
            ->whereNull('first_response_at')->where('sla_breached', false)
            ->whereNotNull('sla_due_at')->where('sla_due_at', '<=', now())
            ->get()->each(function (Ticket $t) use (&$newly) {
                $t->update(['sla_breached' => true]);
                $newly[] = $t;
                CrmNotify::ticketSlaBreached($t);
                Automation::fire('ticket.sla_breached', $t, ['event' => 'sla']);
            });

        return $newly;
    }

    /** Adds working hours to a start time, skipping non-working time. */
    public static function dueAt(\DateTimeInterface $start, int $hours, ?School $school): \DateTimeImmutable
    {
        $tz = $school?->timezone ?? 'UTC';
        $weekend = self::weekendDays($school);
        $cursor = CarbonImmutable::instance($start)->setTimezone($tz);
        $remaining = $hours * 60;

        $guard = 0;
        while ($remaining > 0 && $guard++ < 10000) {
            if (in_array($cursor->dayOfWeek, $weekend, true) || $cursor->hour < self::WINDOW_START) {
                $cursor = $cursor->hour < self::WINDOW_START && !in_array($cursor->dayOfWeek, $weekend, true)
                    ? $cursor->setTime(self::WINDOW_START, 0)
                    : $cursor->addDay()->setTime(self::WINDOW_START, 0);
                continue;
            }
            if ($cursor->hour >= self::WINDOW_END) {
                $cursor = $cursor->addDay()->setTime(self::WINDOW_START, 0);
                continue;
            }
            $windowEnd = $cursor->setTime(self::WINDOW_END, 0);
            $available = intdiv($windowEnd->getTimestamp() - $cursor->getTimestamp(), 60);
            $take = min($remaining, $available);
            $cursor = $cursor->addMinutes($take);
            $remaining -= $take;
        }

        return $cursor->setTimezone(config('app.timezone'))->toDateTimeImmutable();
    }

    /** Carbon weekday numbers (0 = Sunday) the school does not work: its response setting, else its country. */
    public static function weekendDays(?School $school): array
    {
        $codes = $school?->setting('response.weekend') ?: \App\Support\Countries::weekend($school?->country);
        $numbers = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];

        return array_values(array_map(fn ($c) => $numbers[$c], $codes));
    }
}
