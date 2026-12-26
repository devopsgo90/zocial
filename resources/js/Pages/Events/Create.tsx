import { router } from '@inertiajs/react';
import AppLayout from '@/Components/Layout/AppLayout';
import EventForm from '@/Components/Events/EventForm';
import type { GroupOption } from '@/Components/Events/EventForm';

interface Props {
    groups: GroupOption[];
}

/** S2 (TASK-277): create form. */
export default function EventCreate({ groups }: Props) {
    return (
        <AppLayout showRight={false}>
            <div className="mx-auto max-w-2xl space-y-4">
                <h1 className="text-xl font-extrabold text-ink">Create an event</h1>
                <EventForm
                    action="/events"
                    method="post"
                    submitLabel="Publish event"
                    groups={groups}
                    onCancel={() => router.get('/events')}
                />
            </div>
        </AppLayout>
    );
}
