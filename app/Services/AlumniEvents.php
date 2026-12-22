<?php

namespace App\Services;

use App\Models\Alumnus;
use App\Models\AlumniEvent;
use App\Models\AlumniEventInvite;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Alumni events. Invitations go by email to alumni who said yes to being contacted and have an address.
 * Each invitation has its own RSVP link. Re-sending never invites the same person twice.
 */
class AlumniEvents
{
    /** Alumni the event is for: consented, with an email, in the leaving years and tag (if set). */
    public static function audience(AlumniEvent $event): Builder
    {
        $query = Alumnus::where('contact_consent', true)->whereNotNull('contact_email')->where('contact_email', '!=', '');

        if ($event->leaving_from) {
            $query->where('leaving_year', '>=', $event->leaving_from);
        }
        if ($event->leaving_to) {
            $query->where('leaving_year', '<=', $event->leaving_to);
        }
        if ($event->tag_id) {
            $ids = DB::table('taggables')
                ->where('school_id', Tenant::id())
                ->where('tag_id', $event->tag_id)
                ->where('taggable_type', (new Alumnus)->getMorphClass())
                ->pluck('taggable_id');
            $query->whereIn('id', $ids);
        }

        return $query;
    }

    /** Invites everyone in the audience who has not been invited yet. Returns how many were sent. */
    public static function invite(AlumniEvent $event, int $userId): int
    {
        $school = Tenant::school();
        $sent = 0;

        self::audience($event)->orderBy('id')->get()->each(function (Alumnus $alumnus) use ($event, $school, $userId, &$sent) {
            if (AlumniEventInvite::where('alumni_event_id', $event->id)->where('alumnus_id', $alumnus->id)->exists()) {
                return;
            }
            $invite = AlumniEventInvite::create([
                'alumni_event_id' => $event->id, 'alumnus_id' => $alumnus->id,
                'token' => Str::random(48), 'invited_at' => now(),
            ]);
            $link = url('/s/'.$school->slug.'/alumni/rsvp/'.$invite->token);
            // Alumni have no language field, so the school's default language is used.
            $m = MessageTemplates::render('alumni.event.invite', [
                'alumnus.name' => $alumnus->name, 'event.title' => $event->title,
                'event.when' => $event->starts_at?->format('d M Y, H:i') ?? '', 'event.venue' => $event->venue ?? '',
                'rsvp.link' => $link, 'school.name' => $school->name,
            ], [MessageTemplates::languageOf(null)]);
            Messaging::send('email', $alumnus, $alumnus->contact_email, $m['subject'], $m['body'], 'alumni-invite:'.$invite->id, $userId, purpose: Messaging::BULK);
            $sent++;
        });

        $event->update(['invites_sent_at' => now()]);

        return $sent;
    }

    /** Counts for the event page: invited, opened, registered, declined, attended. */
    public static function counts(AlumniEvent $event): array
    {
        $invites = AlumniEventInvite::where('alumni_event_id', $event->id);

        return [
            'invited' => (clone $invites)->whereNotNull('invited_at')->count(),
            'opened' => (clone $invites)->whereNotNull('opened_at')->count(),
            'registered' => (clone $invites)->whereNotNull('registered_at')->count(),
            'declined' => (clone $invites)->whereNotNull('declined_at')->count(),
            'attended' => (clone $invites)->whereNotNull('attended_at')->count(),
            'guests' => (int) (clone $invites)->whereNotNull('registered_at')->sum('guests'),
        ];
    }

    /** Whether an RSVP can still be given (no deadline, or the deadline has not passed). */
    public static function open(AlumniEvent $event): bool
    {
        return !$event->rsvp_by || $event->rsvp_by->endOfDay()->isFuture();
    }
}
