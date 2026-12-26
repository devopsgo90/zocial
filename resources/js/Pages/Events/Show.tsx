import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Components/Layout/AppLayout';
import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { CalendarDays, Hand, MapPin, Pencil, Star, Trash2 } from 'lucide-react';
import { csrfToken } from '@/Utils/api';
import { downloadEventIcs, formatEventRange } from '@/Utils/calendar';
import type { EventAttendee, EventDetail, RsvpResponse } from '@/Types/events';

interface Props {
    event: EventDetail;
    attending: RsvpResponse;
    attendeeCounts: { going: number; interested: number };
    attendees: EventAttendee[];
    canManage: boolean;
}

/**
 * S2 (TASK-277/278): event detail. RSVP buttons post JSON to /events/{slug}/rsvp
 * (the controller accepts going|interested|none and returns fresh counts).
 */
export default function EventShow({ event, attending: initial, attendeeCounts, attendees, canManage }: Props) {
    const [attending, setAttending] = useState<RsvpResponse>(initial);
    const [counts, setCounts] = useState(attendeeCounts);
    const [busy, setBusy] = useState(false);

    function rsvp(response: 'going' | 'interested') {
        const next = attending === response ? 'none' : response;
        const prev = attending;
        const prevCounts = counts;

        setAttending(next === 'none' ? null : next);
        setBusy(true);

        fetch(`/events/${event.slug}/rsvp`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
            body: JSON.stringify({ response: next }),
        })
            .then((r) => {
                if (!r.ok) throw new Error('rsvp failed');

                return r.json();
            })
            .then((d: { response: RsvpResponse; going: number; interested: number }) => {
                setAttending(d.response);
                setCounts({ going: d.going, interested: d.interested });
            })
            .catch(() => {
                setAttending(prev);
                setCounts(prevCounts);
            })
            .finally(() => setBusy(false));
    }

    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <Card className="space-y-4 p-5">
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <h1 className="text-2xl font-extrabold text-ink">{event.title}</h1>
                            <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-ink-soft">
                                <span className="inline-flex items-center gap-1.5 font-semibold text-primary-deep">
                                    <CalendarDays size={15} /> {formatEventRange(event.starts_at, event.ends_at)}
                                </span>
                                {event.location && (
                                    <span className="inline-flex items-center gap-1">
                                        <MapPin size={14} /> {event.location}
                                    </span>
                                )}
                            </p>
                        </div>
                        {event.ongoing && <Badge tone="success">Live now</Badge>}
                        {event.past && !event.ongoing && <Badge tone="neutral">Past</Badge>}
                    </div>

                    {event.moderation && (
                        <p className="rounded-lg bg-accent-soft px-3 py-2 text-xs text-primary-deep">
                            This event is <strong>{event.moderation.status}</strong> — only you can see it until it is approved.
                        </p>
                    )}

                    {event.description && <p className="whitespace-pre-line text-sm leading-relaxed text-ink">{event.description}</p>}

                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="button" variant={attending === 'going' ? 'primary' : 'outline'} disabled={busy} onClick={() => rsvp('going')}>
                            <Hand size={15} /> {attending === 'going' ? 'Going' : 'I’m going'}
                        </Button>
                        <Button
                            type="button"
                            variant={attending === 'interested' ? 'primary' : 'outline'}
                            disabled={busy}
                            onClick={() => rsvp('interested')}
                        >
                            <Star size={15} /> {attending === 'interested' ? 'Interested' : 'Interested'}
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => downloadEventIcs(event, `${event.slug}.ics`)}>
                            <CalendarDays size={15} /> Add to calendar
                        </Button>
                        {canManage && (
                            <>
                                <Link href={`/events/${event.slug}/edit`} className="ml-auto">
                                    <Button type="button" variant="ghost">
                                        <Pencil size={14} /> Edit
                                    </Button>
                                </Link>
                                <Button
                                    type="button"
                                    variant="danger"
                                    onClick={() => {
                                        if (window.confirm('Delete this event? Attendee responses are removed too.')) {
                                            router.delete(`/events/${event.slug}`);
                                        }
                                    }}
                                >
                                    <Trash2 size={14} /> Delete
                                </Button>
                            </>
                        )}
                    </div>
                </Card>

                <Card className="space-y-3 p-5">
                    <h2 className="text-sm font-bold uppercase tracking-wide text-ink-soft">
                        {counts.going} going · {counts.interested} interested
                    </h2>
                    {attendees.length === 0 ? (
                        <p className="text-sm text-ink-soft">No one has responded yet — be the first.</p>
                    ) : (
                        <ul className="flex flex-wrap gap-3">
                            {attendees.map((a) => (
                                <li key={a.id} className="flex items-center gap-2 rounded-full border border-line bg-surface py-1 pl-1 pr-3">
                                    <Avatar src={a.avatar_url} name={a.name} size="sm" />
                                    <span className="text-xs font-semibold text-ink">{a.name}</span>
                                    <span className="text-[10px] uppercase text-ink-soft">{a.response}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    <p className="text-xs text-ink-soft">
                        Hosted by{' '}
                        <Link href={`/u/${event.creator?.username ?? ''}`} className="font-semibold text-primary">
                            {event.creator?.name ?? 'the organiser'}
                        </Link>
                        {event.group ? (
                            <>
                                {' '}in{' '}
                                <Link href={`/groups/${event.group.slug}`} className="font-semibold text-primary">
                                    {event.group.name}
                                </Link>
                            </>
                        ) : null}
                    </p>
                </Card>

                <Link href="/events" className="inline-block text-sm font-semibold text-primary hover:text-primary-dark">
                    ← All events
                </Link>
            </div>
        </AppLayout>
    );
}
