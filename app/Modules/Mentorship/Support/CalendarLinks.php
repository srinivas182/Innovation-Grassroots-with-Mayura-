<?php

namespace App\Modules\Mentorship\Support;

use App\Modules\Mentorship\Models\Meeting;

/**
 * S46 "Add to calendar" for a mentoring session (minutes 23 Dec, point 8): one-tap links for Google Calendar and
 * Outlook (personal and work), and an .ics file for phone calendars. Two-way sync needs the client's own Google and
 * Microsoft app keys and is a later add-on.
 */
final class CalendarLinks
{
    /** @return array{google: string, outlook: string, office: string, ics: string} */
    public static function for(Meeting $m): array
    {
        $start = $m->starts_at->copy()->utc();
        $end = $start->copy()->addMinutes($m->minutes);
        $title = 'Mentoring: '.($m->team->name ?? 'team session');
        $details = trim(($m->agenda ? $m->agenda."\n\n" : '').'Join: '.$m->join_url);
        $outlook = fn (string $host): string => 'https://'.$host.'/calendar/0/deeplink/compose?'.http_build_query([
            'path' => '/calendar/action/compose', 'rru' => 'addevent', 'subject' => $title, 'body' => $details, 'location' => $m->join_url,
            'startdt' => $start->format('Y-m-d\TH:i:s\Z'), 'enddt' => $end->format('Y-m-d\TH:i:s\Z'),
        ]);

        return [
            'google' => 'https://calendar.google.com/calendar/render?'.http_build_query([
                'action' => 'TEMPLATE', 'text' => $title, 'details' => $details, 'location' => $m->join_url,
                'dates' => $start->format('Ymd\THis\Z').'/'.$end->format('Ymd\THis\Z'),
            ]),
            'outlook' => $outlook('outlook.live.com'),
            'office' => $outlook('outlook.office.com'),
            'ics' => '/teams/'.($m->team->slug ?? '').'/workspace/meetings/'.$m->id.'/calendar.ics',
        ];
    }

    public static function ics(Meeting $m): string
    {
        $esc = fn (string $t): string => str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $t);
        $start = $m->starts_at->copy()->utc();
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Grassroots Enterprise//Mentoring//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT', 'UID:meeting-'.$m->id.'@grassrootsenterprise.co.za', 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$start->format('Ymd\THis\Z'), 'DTEND:'.$start->copy()->addMinutes($m->minutes)->format('Ymd\THis\Z'),
            'SUMMARY:'.$esc('Mentoring: '.($m->team->name ?? 'team session')),
            'DESCRIPTION:'.$esc(trim(($m->agenda ? $m->agenda."\n\n" : '').'Join: '.$m->join_url)),
            'LOCATION:'.$esc($m->join_url), 'URL:'.$m->join_url,
            'BEGIN:VALARM', 'TRIGGER:-PT1H', 'ACTION:DISPLAY', 'DESCRIPTION:Mentoring session in one hour', 'END:VALARM',
            'END:VEVENT', 'END:VCALENDAR',
        ];

        return implode("\r\n", $lines)."\r\n";
    }
}
