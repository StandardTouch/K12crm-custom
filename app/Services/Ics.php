<?php

namespace App\Services;

use Carbon\CarbonInterface;

/** Builds a single-event .ics file (RFC 5545) in UTC. */
class Ics
{
    public static function event(string $uid, string $summary, CarbonInterface $start, CarbonInterface $end, string $description = ''): string
    {
        $esc = fn (string $s) => str_replace(["\\", ";", ",", "\n"], ["\\\\", "\\;", "\\,", "\\n"], $s);
        $stamp = fn (CarbonInterface $t) => $t->copy()->utc()->format('Ymd\THis\Z');

        return implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Standard Touch School CRM//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.$esc($uid).'@k12crm',
            'DTSTAMP:'.$stamp(now()),
            'DTSTART:'.$stamp($start),
            'DTEND:'.$stamp($end),
            'SUMMARY:'.$esc($summary),
            'DESCRIPTION:'.$esc($description),
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ]);
    }
}
