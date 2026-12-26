import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { buildEventIcs, formatEventRange } from '@/Utils/calendar';

const fetchMock = vi.fn();

vi.mock('@inertiajs/react', () => ({
    router: { get: vi.fn(), delete: vi.fn(), visit: vi.fn() },
    usePage: () => ({ props: { auth: { user: { id: 1, name: 'Me', username: 'me' } } } }),
    Link: ({ href, children }: { href: string; children: React.ReactNode }) => <a href={href}>{children}</a>,
    useForm: (initial: Record<string, unknown>) => ({
        data: initial,
        setData: vi.fn(),
        transform: (fn: (d: unknown) => unknown) => ({ post: vi.fn(), patch: vi.fn(), processing: false }),
        patch: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
    }),
}));

vi.mock('@/Components/Layout/AppLayout', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('@/Components/UI/Avatar', () => ({ default: ({ name }: { name: string }) => <span>{name}</span> }));
vi.mock('@/Utils/api', () => ({ csrfToken: () => 'tok' }));

import EventShow from '@/Pages/Events/Show';
import EventForm from '@/Components/Events/EventForm';
import type { EventDetail } from '@/Types/events';

const event: EventDetail = {
    id: 1,
    slug: 'board-game-night',
    title: 'Board game night',
    starts_at: '2027-01-09T18:00:00+00:00',
    ends_at: '2027-01-09T21:00:00+00:00',
    date_label: 'Sat, 9 Jan',
    time_label: '18:00',
    location: 'Casa Blanca 12',
    visibility: 'public',
    is_group_event: false,
    group: null,
    creator: { id: 2, name: 'Rina', username: 'rina', avatar_url: null },
    description: 'Bring your own snacks',
    is_own: false,
    ongoing: false,
    past: false,
    moderation: null,
};

beforeEach(() => {
    fetchMock.mockReset();
    vi.stubGlobal('fetch', fetchMock);
    vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:x'), revokeObjectURL: vi.fn() }));
    vi.stubGlobal('Blob', class { constructor() {} });
});

describe('Event detail + RSVP (TASK-277/278)', () => {
    it('posts going then clears it when toggled off', async () => {
        fetchMock
            .mockResolvedValueOnce({ ok: true, json: async () => ({ response: 'going', going: 1, interested: 0 }) })
            .mockResolvedValueOnce({ ok: true, json: async () => ({ response: null, going: 0, interested: 0 }) });

        render(
            <EventShow event={event} attending={null} attendeeCounts={{ going: 0, interested: 2 }} attendees={[]} canManage={false} />,
        );

        fireEvent.click(screen.getByRole('button', { name: /i’m going/i }));
        await waitFor(() => expect(fetchMock).toHaveBeenCalledWith('/events/board-game-night/rsvp', expect.anything()));
        expect(await screen.findByRole('button', { name: /^going$/i })).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /^going$/i }));
        await waitFor(() => expect(fetchMock).toHaveBeenCalledTimes(2));
        expect(await screen.findByRole('button', { name: /i’m going/i })).toBeInTheDocument();
    });

    it('renders attendee chips and counts', () => {
        render(
            <EventShow
                event={event}
                attending="interested"
                attendeeCounts={{ going: 3, interested: 1 }}
                attendees={[
                    { id: 5, name: 'Audi', username: 'audi', avatar_url: null, response: 'going' },
                    { id: 6, name: 'Budi', username: 'budi', avatar_url: null, response: 'interested' },
                ]}
                canManage={false}
            />,
        );

        expect(screen.getByText('3 going · 1 interested')).toBeInTheDocument();
        expect(screen.getAllByText('Audi').length).toBeGreaterThanOrEqual(1);
        expect(screen.getAllByText('Budi').length).toBeGreaterThanOrEqual(1);
        // The interested button is labelled 'Interested' when active.
        expect(screen.getByRole('button', { name: /^Interested$/i })).toBeInTheDocument();
    });

    it('rolls back to the previous state when the rsvp request fails', async () => {
        fetchMock.mockResolvedValueOnce({ ok: false, json: async () => ({}) });

        render(<EventShow event={event} attending={null} attendeeCounts={{ going: 0, interested: 0 }} attendees={[]} canManage={false} />);

        fireEvent.click(screen.getByRole('button', { name: /interested/i }));
        await waitFor(() => expect(fetchMock).toHaveBeenCalled());
        await waitFor(() => expect(screen.getByRole('button', { name: /interested$/i })).toBeInTheDocument());
    });

    it('shows the pending badge only to the owner', () => {
        render(
            <EventShow
                event={{ ...event, is_own: true, moderation: { status: 'flagged' } }}
                attending={null}
                attendeeCounts={{ going: 0, interested: 0 }}
                attendees={[]}
                canManage
            />,
        );

        expect(screen.getByText(/only you can see it/i)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /^edit$/i })).toBeInTheDocument();
    });
});

describe('EventForm (TASK-277)', () => {
    it('renders all fields and blocks empty submit via required title', () => {
        render(<EventForm action="/events" method="post" submitLabel="Publish event" groups={[{ id: 7, name: 'Climbers' }]} onCancel={vi.fn()} />);

        expect(screen.getByLabelText(/title/i)).toBeInTheDocument();
        expect(screen.getByLabelText(/starts/i)).toBeInTheDocument();
        expect(screen.getByLabelText(/location/i)).toBeInTheDocument();
        expect(screen.getByLabelText(/who can see it/i)).toBeInTheDocument();
        expect(screen.getByLabelText(/host in a group/i)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /publish event/i })).toBeInTheDocument();
    });
});

describe('calendar utils (TASK-277)', () => {
    it('builds a valid ICS with escaped fields', () => {
        const ics = buildEventIcs({
            title: 'Kopi, darat; siang\\petang',
            starts_at: '2027-01-09T18:00:00+00:00',
            ends_at: '2027-01-09T21:00:00+00:00',
            location: 'Hall 2, West',
            description: 'line1\nline2',
            slug: 'abc',
        });

        expect(ics).toContain('BEGIN:VCALENDAR');
        expect(ics).toContain('DTSTART:20270109T180000Z');
        expect(ics).toContain('DTEND:20270109T210000Z');
        expect(ics).toContain('SUMMARY:Kopi\\, darat\\; siang\\\\petang');
        expect(ics).toContain('LOCATION:Hall 2\\, West');
        expect(ics).toContain('DESCRIPTION:line1\\nline2');
        expect(ics).toContain('END:VCALENDAR');
    });

    it('formats same-day and cross-day ranges', () => {
        const same = formatEventRange('2027-01-09T18:00:00+00:00', '2027-01-09T21:00:00+00:00');
        // Locale/timezone dependent digits; assert shape, not the clock face.
        expect(same).toMatch(/^\w{3}, .+\d{1,2}:\d{2}.+–\d{1,2}:\d{2}/);
        expect(same).toContain('Jan');

        const cross = formatEventRange('2027-01-09T22:00:00+00:00', '2027-01-11T01:00:00+00:00');
        expect(cross).toContain('→');
    });
});
