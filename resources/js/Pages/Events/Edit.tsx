import { router } from '@inertiajs/react';
import AppLayout from '@/Components/Layout/AppLayout';
import EventForm from '@/Components/Events/EventForm';
import type { GroupOption, EventFormData } from '@/Components/Events/EventForm';

interface Props {
    /** The edit payload mirrors the form fields exactly (EventController::formPayload). */
    event: EventFormData & { slug: string };
    groups: GroupOption[];
}

/** S2 (TASK-277): edit form for the creator (or group staff, server-gated). */
export default function EventEdit({ event, groups }: Props) {
    return (
        <AppLayout showRight={false}>
            <div className="mx-auto max-w-2xl space-y-4">
                <h1 className="text-xl font-extrabold text-ink">Edit event</h1>
                <EventForm
                    action={`/events/${event.slug}`}
                    method="patch"
                    submitLabel="Save changes"
                    initial={{ ...event, ends_at: event.ends_at ?? '', group_id: event.group_id ?? '' }}
                    groups={groups}
                    onCancel={() => router.get(`/events/${event.slug}`)}
                />
            </div>
        </AppLayout>
    );
}
