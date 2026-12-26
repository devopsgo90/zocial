import { Link } from '@inertiajs/react';
import AppLayout from '@/Components/Layout/AppLayout';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { CalendarDays, Globe2, Lock, MapPin, Users } from 'lucide-react';
import type { EventCard, EventVisibility } from '@/Types/events';

interface Props {
    upcoming: EventCard[];
    past: EventCard[];
    canCreate: boolean;
}

const vis: Record<EventVisibility, typeof Globe2> = { public: Globe2, friends: Users, private: Lock };

function EventRow({ event }: { event: EventCard }) {
    const VisIcon = vis[event.visibility];

    return (
        <Link href={`/events/${event.slug}`} className="block group">
            <Card className="flex items-stretch gap-4 transition group-hover:border-accent">
                <div className="flex w-16 shrink-0 flex-col items-center justify-center rounded-lg bg-accent-soft py-2 text-primary-deep">
                    <span className="text-[11px] font-bold uppercase">{event.date_label.split(',')[0]}</span>
                    <span className="text-xl font-extrabold leading-none">{event.date_label.split(' ').slice(1).join(' ')}</span>
                    <span className="mt-1 text-xs font-semibold">{event.time_label}</span>
                </div>
                <div className="min-w-0 flex-1">
                    <h3 className="truncate font-bold text-ink group-hover:text-primary-dark">{event.title}</h3>
                    <p className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-soft">
                        {event.location && (
                            <span className="inline-flex items-center gap-1">
                                <MapPin size={12} /> {event.location}
                            </span>
                        )}
                        <span className="inline-flex items-center gap-1">
                            <VisIcon size={12} /> {event.visibility}
                        </span>
                        {event.group && <span className="inline-flex items-center gap-1"><Users size={12} /> {event.group.name}</span>}
                    </p>
                    <p className="mt-1 flex items-center gap-2 text-xs text-ink-soft">
                        by {event.creator.name}
                        {event.going_count > 0 && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-accent-soft px-2 py-0.5 font-semibold text-primary-deep">
                                {event.going_count} going
                            </span>
                        )}
                    </p>
                </div>
                <div className="hidden items-center sm:flex">
                    <CalendarDays size={20} className="text-ink-soft" aria-hidden />
                </div>
            </Card>
        </Link>
    );
}

/** S2 (TASK-277): /events — upcoming first, past collapsed below. */
export default function EventsIndex({ upcoming, past, canCreate }: Props) {
    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <header className="flex items-center justify-between">
                    <h1 className="text-xl font-bold text-ink">Events</h1>
                    {canCreate && (
                        <Link href="/events/create">
                            <Button type="button">+ New event</Button>
                        </Link>
                    )}
                </header>

                {upcoming.length === 0 ? (
                    <Card>
                        <p className="py-8 text-center text-sm text-ink-soft">
                            No upcoming events you can see.{' '}
                            {canCreate && (
                                <Link href="/events/create" className="font-semibold text-primary">
                                    Create one
                                </Link>
                            )}
                        </p>
                    </Card>
                ) : (
                    <section aria-label="Upcoming events" className="space-y-3">
                        <h2 className="text-xs font-bold uppercase tracking-wide text-ink-soft">Upcoming</h2>
                        {upcoming.map((event) => (
                            <EventRow key={event.id} event={event} />
                        ))}
                    </section>
                )}

                {past.length > 0 && (
                    <section aria-label="Past events" className="space-y-3 pt-2">
                        <h2 className="text-xs font-bold uppercase tracking-wide text-ink-soft">Past</h2>
                        {past.map((event) => (
                            <EventRow key={event.id} event={event} />
                        ))}
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
