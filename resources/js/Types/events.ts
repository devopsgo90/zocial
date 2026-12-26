export type EventVisibility = 'public' | 'friends' | 'private';

export interface EventCreator {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
}

/** List card (Events/Index). */
export interface EventCard {
    id: number;
    slug: string;
    title: string;
    starts_at: string;
    ends_at: string | null;
    date_label: string;
    time_label: string;
    location: string | null;
    visibility: EventVisibility;
    is_group_event: boolean;
    group: { name: string; slug: string } | null;
    creator: EventCreator;
    attendees: { id: number; name: string; avatar_url: string | null }[];
    going_count: number;
}

/** Detail payload (Events/Show) — card fields plus body + state. */
export interface EventDetail extends Omit<EventCard, 'attendees' | 'going_count'> {
    description: string | null;
    is_own: boolean;
    ongoing: boolean;
    past: boolean;
    moderation: { status: string } | null;
}

export interface EventAttendee {
    id: number;
    name: string;
    username: string;
    avatar_url: string | null;
    response: 'going' | 'interested';
}

export type RsvpResponse = 'going' | 'interested' | null;
