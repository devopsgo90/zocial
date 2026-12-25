import { useForm } from '@inertiajs/react';
import { FormEvent, useEffect, useState } from 'react';
import Card from '@/Components/UI/Card';
import AdminLayout from '../Layout/AdminLayout';
import AdPreview from './AdPreview';

export type AdValues = {
    id: number;
    title: string;
    description: string | null;
    format: string;
    placement: string;
    destination_url: string;
    starts_at: string;
    ends_at: string | null;
    is_active: boolean;
    media_url: string;
    mime_type: string | null;
};

type Props = { ad: AdValues | null; mode: 'create' | 'edit' };

const toLocalInput = (iso: string | null): string => {
    if (! iso) return '';

    const date = new Date(iso);
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

const localInput = (date: Date): string => {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

export default function AdForm({ ad, mode }: Props) {
    const form = useForm({
        title: ad?.title ?? '',
        description: ad?.description ?? '',
        format: ad?.format ?? 'banner',
        placement: ad?.placement ?? 'sidebar_banner',
        destination_url: ad?.destination_url ?? '',
        starts_at: ad ? toLocalInput(ad.starts_at) : localInput(new Date(Date.now() + 3600_000)),
        ends_at: ad ? toLocalInput(ad.ends_at) : localInput(new Date(Date.now() + 7 * 86400_000)),
        is_active: ad ? (ad.is_active ? '1' : '0') : '1',
        media: null as File | null,
    });

    // TASK-239: live preview. A freshly picked file is framed through a
    // temporary object URL; saved media streams via the owner-only media route.
    const [fileUrl, setFileUrl] = useState<string | null>(null);
    useEffect(() => {
        if (!form.data.media) {
            setFileUrl(null);

            return;
        }

        const url = URL.createObjectURL(form.data.media);
        setFileUrl(url);

        return () => URL.revokeObjectURL(url);
    }, [form.data.media]);

    const previewSrc = fileUrl ?? ad?.media_url ?? null;
    const previewIsVideo = form.data.media
        ? form.data.media.type.startsWith('video/')
        : ad?.mime_type
            ? ad.mime_type.startsWith('video/')
            : form.data.format === 'video';

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.transform((current) => {
            const { media, ...rest } = current;

            return media ? { ...rest, media } : rest;
        });

        if (mode === 'create') {
            form.post('/ads', { forceFormData: true, preserveScroll: true });
        } else if (ad) {
            form.post(`/ads/${ad.id}`, { forceFormData: true, preserveScroll: true });
        }
    };

    return (
        <AdminLayout>
            <div className="mx-auto max-w-4xl p-4 sm:p-6">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-bold text-ink">
                        {mode === 'create' ? 'New advertisement' : 'Edit advertisement'}
                    </h1>
                    <a href="/ads" className="text-sm font-medium text-primary-deep hover:underline">
                        Back to advertisements
                    </a>
                </div>

                <Card>
                    <form onSubmit={submit} className="grid gap-4">
                        <div>
                            <label className="mb-1 block text-sm font-semibold text-ink">Title</label>
                            <input
                                value={form.data.title}
                                onChange={(event) => form.setData('title', event.target.value)}
                                maxLength={255}
                                required
                                className="w-full rounded-input border border-line bg-white px-3 py-2 text-sm text-ink"
                            />
                            {form.errors.title && <p className="mt-1 text-xs text-red-600">{form.errors.title}</p>}
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-semibold text-ink">Description</label>
                            <textarea
                                value={form.data.description ?? ''}
                                onChange={(event) => form.setData('description', event.target.value)}
                                rows={3}
                                className="w-full rounded-input border border-line bg-white px-3 py-2 text-sm text-ink"
                            />
                            {form.errors.description && <p className="mt-1 text-xs text-red-600">{form.errors.description}</p>}
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-sm font-semibold text-ink">Format</label>
                                <select
                                    value={form.data.format}
                                    onChange={(event) => form.setData('format', event.target.value)}
                                    className="w-full rounded-input border border-line bg-white px-3 py-2 text-sm text-ink"
                                >
                                    <option value="banner">Banner</option>
                                    <option value="video">Video</option>
                                </select>
                            </div>
                            <div>
                                <label className="mb-1 block text-sm font-semibold text-ink">Placement</label>
                                <select
                                    value={form.data.placement}
                                    onChange={(event) => form.setData('placement', event.target.value)}
                                    className="w-full rounded-input border border-line bg-white px-3 py-2 text-sm text-ink"
                                >
                                    <option value="feed_banner">Feed banner</option>
                                    <option value="feed_video">Feed video</option>
                                    <option value="sidebar_banner">Sidebar banner</option>
                                    <option value="explore_banner">Explore banner</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-semibold text-ink">Destination URL (http/https)</label>
                            <input
                                type="url"
                                value={form.data.destination_url}
                                onChange={(event) => form.setData('destination_url', event.target.value)}
                                placeholder="https://example.com"
                                required
                                className="w-full rounded-input border border-line bg-white px-3 py-2 text-sm text-ink"
                            />
                            {form.errors.destination_url && <p className="mt-1 text-xs text-red-600">{form.errors.destination_url}</p>}
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label className="mb-1 block text-sm font-semibold text-ink">Starts at</label>
                                <input
                                    type="datetime-local"
                                    value={form.data.starts_at}
                                    onChange={(event) => form.setData('starts_at', event.target.value)}
                                    required
                                    className="w-full rounded-input border border-line bg-white px-3 py-2 text-sm text-ink"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-sm font-semibold text-ink">Ends at (optional)</label>
                                <input
                                    type="datetime-local"
                                    value={form.data.ends_at}
                                    onChange={(event) => form.setData('ends_at', event.target.value)}
                                    className="w-full rounded-input border border-line bg-white px-3 py-2 text-sm text-ink"
                                />
                            </div>
                        </div>
                        {form.errors.ends_at && <p className="text-xs text-red-600">{form.errors.ends_at}</p>}

                        <label className="flex items-center gap-2 text-sm font-medium text-ink">
                            <input
                                type="checkbox"
                                checked={form.data.is_active === '1'}
                                onChange={(event) => form.setData('is_active', event.target.checked ? '1' : '0')}
                            />
                            Active (live now)
                        </label>

                        <div>
                            <label className="mb-1 block text-sm font-semibold text-ink">
                                Media {mode === 'create' ? '' : '(optional — replaces current)'}
                            </label>
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"
                                onChange={(event) => form.setData('media', event.target.files?.[0] ?? null)}
                                className="w-full text-sm text-ink-soft"
                            />
                            {form.errors.media && <p className="mt-1 text-xs text-red-600">{form.errors.media}</p>}
                        </div>

                        <AdPreview
                            format={previewIsVideo ? 'video' : 'banner'}
                            placement={form.data.placement}
                            src={previewSrc}
                            title={form.data.title}
                        />

                        <div className="flex items-center gap-3">
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="rounded-input bg-accent px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                            >
                                {form.processing ? 'Saving…' : mode === 'create' ? 'Create advertisement' : 'Save changes'}
                            </button>
                            <a href="/ads" className="text-sm text-ink-soft hover:underline">Cancel</a>
                        </div>
                    </form>
                </Card>
            </div>
        </AdminLayout>
    );
}