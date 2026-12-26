import { useForm } from '@inertiajs/react';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { Input, Textarea } from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import type { EventVisibility } from '@/Types/events';

export interface GroupOption {
    id: number;
    name: string;
    slug?: string;
}

export interface EventFormData {
    title: string;
    description: string;
    location: string;
    starts_at: string;
    ends_at: string;
    visibility: EventVisibility;
    group_id: number | '';
}

interface Props {
    action: string;
    method: 'post' | 'put' | 'patch';
    submitLabel: string;
    initial?: Partial<EventFormData>;
    groups?: GroupOption[];
    onCancel: () => void;
}

const emptyForm: EventFormData = {
    title: '',
    description: '',
    location: '',
    starts_at: '',
    ends_at: '',
    visibility: 'public',
    group_id: '',
};

/**
 * S2 (TASK-277): the event form, shared by create and edit so validation
 * copy and the visibility/group controls never drift apart.
 */
export default function EventForm({ action, method, submitLabel, initial, groups = [], onCancel }: Props) {
    const form = useForm<EventFormData>({ ...emptyForm, ...initial });

    // Normalize empty optional fields at submit (transform runs pre-request).
    function submit() {
        form.transform((d: EventFormData) => ({
            ...d,
            group_id: d.group_id === '' ? null : d.group_id,
            ends_at: d.ends_at || null,
        }));
        form[method](action, { preserveScroll: true, onSuccess: onCancel });
    }

    return (
        <Card>
            <form
                className="space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    submit();
                }}
            >
                <Input
                    label="Title"
                    value={form.data.title}
                    onChange={(e) => form.setData('title', e.target.value)}
                    error={form.errors.title}
                    maxLength={140}
                    placeholder="Community cleanup day"
                />

                <div className="grid gap-4 sm:grid-cols-2">
                    <Input
                        label="Starts"
                        type="datetime-local"
                        value={form.data.starts_at}
                        onChange={(e) => form.setData('starts_at', e.target.value)}
                        error={form.errors.starts_at}
                    />
                    <Input
                        label="Ends (optional)"
                        type="datetime-local"
                        value={form.data.ends_at}
                        onChange={(e) => form.setData('ends_at', e.target.value)}
                        error={form.errors.ends_at}
                    />
                </div>

                <Input
                    label="Location"
                    value={form.data.location}
                    onChange={(e) => form.setData('location', e.target.value)}
                    error={form.errors.location}
                    maxLength={255}
                    placeholder="North park, gate 2"
                />

                <Textarea
                    label="Description"
                    value={form.data.description}
                    onChange={(e) => form.setData('description', e.target.value)}
                    error={form.errors.description}
                    rows={5}
                    maxLength={5000}
                />

                <div className="grid gap-4 sm:grid-cols-2">
                    <Select
                        label="Who can see it"
                        value={form.data.visibility}
                        onChange={(e) => form.setData('visibility', e.target.value as EventVisibility)}
                        error={form.errors.visibility}
                        options={[
                            { value: 'public', label: 'Public' },
                            { value: 'friends', label: 'Friends only' },
                            { value: 'private', label: 'Only me' },
                        ]}
                    />
                    {groups.length > 0 && (
                        <Select
                            label="Host in a group (optional)"
                            value={String(form.data.group_id)}
                            onChange={(e) => form.setData('group_id', e.target.value === '' ? '' : Number(e.target.value))}
                            error={form.errors.group_id}
                            options={[{ value: '', label: 'No group' }, ...groups.map((g) => ({ value: String(g.id), label: g.name }))]}
                        />
                    )}
                </div>

                <p className="text-xs text-ink-soft">
                    Timezone: your browser timezone is used when saving.
                </p>

                <div className="flex items-center gap-2">
                    <Button type="submit" loading={form.processing}>
                        {submitLabel}
                    </Button>
                    <Button type="button" variant="ghost" onClick={onCancel}>
                        Cancel
                    </Button>
                </div>
            </form>
        </Card>
    );
}
