/**
 * S2 (TASK-277): client-side calendar export. No backend endpoint — the
 * browser downloads an .ics built from the event row, so adding an event to
 * any calendar app works offline and needs no new surface.
 */

function icsDate(iso: string): string {
    const d = new Date(iso);

    return Number.isNaN(d.getTime()) ? '' : `${d.toISOString().replace(/[-:]/g, '').split('.')[0]}Z`;
}

function icsEscape(text: string): string {
    return text.replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,').replace(/\n/g, '\\n');
}

export function buildEventIcs(event: {
    title: string;
    starts_at: string;
    ends_at?: string | null;
    location?: string | null;
    description?: string | null;
    slug?: string;
}): string {
    const start = icsDate(event.starts_at);
    const end = event.ends_at ? icsDate(event.ends_at) : '';
    const lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Zocial//Events//EN',
        'CALSCALE:GREGORIAN',
        'BEGIN:VEVENT',
        `UID:zocial-event-${event.slug ?? 'x'}@zocial`,
        `DTSTAMP:${icsDate(new Date().toISOString())}`,
        `DTSTART:${start}`,
    ];

    if (end) {
        lines.push(`DTEND:${end}`);
    }

    lines.push(`SUMMARY:${icsEscape(event.title)}`);

    if (event.location) {
        lines.push(`LOCATION:${icsEscape(event.location)}`);
    }

    if (event.description) {
        lines.push(`DESCRIPTION:${icsEscape(event.description.slice(0, 500))}`);
    }

    lines.push('END:VEVENT', 'END:VCALENDAR');

    return lines.join('\r\n');
}

/** Triggers the download; safe to call from a click handler. */
export function downloadEventIcs(event: Parameters<typeof buildEventIcs>[0], filename = 'event.ics'): void {
    const blob = new Blob([buildEventIcs(event)], { type: 'text/calendar;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');

    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
}

/** "Sat, 3 Jan · 19:00 – 21:00" style label for the detail header. */
export function formatEventRange(startsAt: string, endsAt?: string | null): string {
    const start = new Date(startsAt);

    if (Number.isNaN(start.getTime())) {
        return startsAt;
    }

    const day = start.toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' });
    const from = start.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });

    if (!endsAt) {
        return `${day} · ${from}`;
    }

    const end = new Date(endsAt);
    const sameDay = end.toDateString() === start.toDateString();
    const to = end.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });

    return sameDay
        ? `${day} · ${from}–${to}`
        : `${day} ${from} → ${end.toLocaleDateString(undefined, { day: 'numeric', month: 'short' })} ${to}`;
}
