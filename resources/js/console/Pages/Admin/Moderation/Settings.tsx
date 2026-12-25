import { usePage } from '@inertiajs/react';
import { AlertTriangle, ExternalLink, Settings, ShieldAlert } from 'lucide-react';
import Badge from '@/Components/UI/Badge';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import AdminLayout from '../Layout/AdminLayout';

type Category = { value: string; label: string };

type Settings = {
    thresholds: Record<string, number>;
    enabled_categories: string[];
    hold_all_media: boolean;
    pending_stale_seconds: number;
    blocked_domains: string[];
    custom_terms: string[];
    external_provider: string;
    external_key_configured: boolean;
    video: { frame_interval: number; max_frames: number };
};

type Props = {
    title?: string;
    settings: Settings;
    categories: Category[];
};

export default function ModerationSettings() {
    const { settings, categories, csrfToken } = usePage<Props & { csrfToken: string }>().props;

    const configurable = categories.filter((category) => category.value in settings.thresholds);
    const systemCategories = categories.filter((category) => ! (category.value in settings.thresholds));

    return (
        <AdminLayout>
            <div className="mx-auto max-w-4xl space-y-4">
                <header>
                    <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                        <Settings size={22} className="text-primary" /> Moderation settings
                    </h1>
                    <p className="mt-1 text-sm text-ink-soft">
                        Applied to new submissions immediately. Existing items are not re-scanned by this page.
                    </p>
                </header>

                {settings.external_provider === 'enabled' && (
                    <Card className="border-amber-300 bg-amber-50">
                        <div className="flex items-start gap-2">
                            <AlertTriangle size={18} className="mt-0.5 shrink-0 text-amber-600" />
                            <div className="text-sm text-amber-900">
                                <p className="font-semibold">External provider is enabled</p>
                                <p>
                                    The adapter is connected. Disabling it requires setting the provider back to
                                    none in admin settings; the key itself is never displayed here.
                                </p>
                            </div>
                        </div>
                    </Card>
                )}

                <form method="POST" action="/moderation/settings" className="space-y-4">
                    <input type="hidden" name="_token" value={csrfToken} />

                    <Card>
                        <div className="mb-3">
                            <h2 className="text-base font-extrabold text-ink">Thresholds and category policy</h2>
                        </div>
                        <p className="mb-3 text-sm text-ink-soft">
                            A score at or above the threshold flags the item. Disabled categories are ignored.
                            Only the owner can change these values.
                        </p>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {configurable.map((category) => (
                                <label
                                    key={category.value}
                                    className="flex items-center justify-between gap-3 rounded-lg border border-line px-3 py-2"
                                >
                                    <span className="text-sm font-medium text-ink">{category.label}</span>
                                    <input
                                        type="checkbox"
                                        name="enabled_categories[]"
                                        value={category.value}
                                        defaultChecked={settings.enabled_categories.includes(category.value)}
                                        className="h-4 w-4 accent-primary"
                                    />
                                </label>
                            ))}
                        </div>

                        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {configurable.map((category) => (
                                <div key={`threshold-${category.value}`}>
                                    <label
                                        htmlFor={`threshold-${category.value}`}
                                        className="mb-1 block text-xs font-semibold text-ink-soft"
                                    >
                                        {category.label} threshold
                                    </label>
                                    <input
                                        id={`threshold-${category.value}`}
                                        type="number"
                                        step="0.05"
                                        min="0"
                                        max="1"
                                        name={`thresholds[${category.value}]`}
                                        defaultValue={settings.thresholds[category.value] ?? 0.65}
                                        className="h-10 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-accent/30"
                                    />
                                </div>
                            ))}
                        </div>

                        {systemCategories.length > 0 && (
                            <div className="mt-4 rounded-lg bg-surface p-3 text-xs text-ink-soft">
                                <p className="font-semibold text-ink">System categories</p>
                                <p className="mt-1">
                                    {systemCategories.map((category) => category.label).join(' · ')}
                                    {' '}always flag and are not configurable.
                                </p>
                            </div>
                        )}
                    </Card>

                    <Card>
                        <div className="mb-3">
                            <h2 className="text-base font-extrabold text-ink">Media and stale items</h2>
                        </div>
                        <label className="flex items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50/60 px-3 py-2">
                            <span className="flex items-center gap-2 text-sm font-medium text-ink">
                                <ShieldAlert size={16} className="text-amber-600" />
                                Hold all media for owner review
                            </span>
                            <input type="hidden" name="hold_all_media" value="0" />
                            <input
                                type="checkbox"
                                name="hold_all_media"
                                value="1"
                                defaultChecked={settings.hold_all_media}
                                className="h-4 w-4 accent-primary"
                            />
                        </label>
                        <p className="mt-2 text-xs text-ink-soft">
                            When enabled, any post or comment with media is held for a human instead of being
                            auto-classified. This is the fail-closed fallback (D4c).
                        </p>

                        <div className="mt-4 grid gap-3 sm:grid-cols-2">
                            <div>
                                <label htmlFor="pending_stale_seconds" className="mb-1 block text-xs font-semibold text-ink-soft">
                                    Pending stale after (seconds)
                                </label>
                                <input
                                    id="pending_stale_seconds"
                                    type="number"
                                    min="60"
                                    max="86400"
                                    name="pending_stale_seconds"
                                    defaultValue={settings.pending_stale_seconds}
                                    className="h-10 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-accent/30"
                                />
                            </div>
                            <div>
                                <label htmlFor="video_frame_interval" className="mb-1 block text-xs font-semibold text-ink-soft">
                                    Video frame interval (seconds)
                                </label>
                                <input
                                    id="video_frame_interval"
                                    type="number"
                                    min="1"
                                    max="60"
                                    name="video_frame_interval"
                                    defaultValue={settings.video.frame_interval}
                                    className="h-10 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-accent/30"
                                />
                            </div>
                            <div>
                                <label htmlFor="video_max_frames" className="mb-1 block text-xs font-semibold text-ink-soft">
                                    Max video frames
                                </label>
                                <input
                                    id="video_max_frames"
                                    type="number"
                                    min="1"
                                    max="30"
                                    name="video_max_frames"
                                    defaultValue={settings.video.max_frames}
                                    className="h-10 w-full rounded-lg border border-line bg-white px-3 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-accent/30"
                                />
                            </div>
                        </div>
                    </Card>

                    <Card>
                        <div className="mb-3">
                            <h2 className="text-base font-extrabold text-ink">Custom terms and blocked domains</h2>
                        </div>
                        <div className="space-y-3">
                            <div>
                                <label htmlFor="custom_terms" className="mb-1 block text-sm font-semibold text-ink">
                                    Custom terms (one per line)
                                </label>
                                <textarea
                                    id="custom_terms"
                                    name="custom_terms"
                                    rows={5}
                                    defaultValue={settings.custom_terms.join('\n')}
                                    className="w-full rounded-lg border border-line bg-white p-3 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-accent/30"
                                    placeholder={"e.g. internal codename\nanother term"}
                                />
                                <p className="mt-1 text-xs text-ink-soft">
                                    Matched case-insensitively with the same normalization as the built-in lexicons.
                                </p>
                            </div>
                            <div>
                                <label htmlFor="blocked_domains" className="mb-1 block text-sm font-semibold text-ink">
                                    Blocked domains (one per line)
                                </label>
                                <textarea
                                    id="blocked_domains"
                                    name="blocked_domains"
                                    rows={4}
                                    defaultValue={settings.blocked_domains.join('\n')}
                                    className="w-full rounded-lg border border-line bg-white p-3 text-sm text-ink outline-none focus:border-primary focus:ring-2 focus:ring-accent/30"
                                    placeholder={"spam-example.test\nbad-domain.example"}
                                />
                                <p className="mt-1 text-xs text-ink-soft">
                                    Posts containing these domains are flagged as spam.
                                </p>
                            </div>
                        </div>
                    </Card>

                    <Card>
                        <div className="mb-3">
                            <h2 className="text-base font-extrabold text-ink">External provider (D5: off)</h2>
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2 text-sm text-ink-soft">
                                <ExternalLink size={16} />
                                <span>
                                    External moderation adapter: <strong>{settings.external_provider}</strong>
                                    {settings.external_key_configured ? ' (key configured)' : ' (no key)'}
                                </span>
                            </div>
                            <Badge tone="neutral">Not connected</Badge>
                        </div>
                        <p className="mt-2 text-xs text-ink-soft">
                            The adapter is implemented but disabled. It cannot be enabled from this screen:
                            an owner-entered key and endpoint are required, and the key is never shown or
                            returned by this page.
                        </p>
                    </Card>

                    <div className="flex justify-end">
                        <Button type="submit">
                            <ShieldAlert size={16} /> Save settings
                        </Button>
                    </div>
                </form>
            </div>
        </AdminLayout>
    );
}