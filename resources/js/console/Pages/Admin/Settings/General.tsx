import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import AdminLayout from '../Layout/AdminLayout';

type Settings = {
    poll: { online: number; activity: number; charts: number };
    online_timeout: number;
    ads: Record<string, number | string[]>;
    ip_allowlist: string[];
    defaults: Record<string, unknown>;
};

type Props = {
    settings: Settings;
    routes: { password: string; twoFactor: string; recoveryCodes: string; moderation: string };
};

const MB = 1024 * 1024;
const GB = 1024 * 1024 * 1024;

function Field({ label, hint, children }: { label: string; hint?: string; children: React.ReactNode }) {
    return (
        <label className="block">
            <span className="text-xs font-semibold uppercase text-ink-soft">{label}</span>
            {children}
            {hint && <span className="mt-1 block text-xs text-ink-soft">{hint}</span>}
        </label>
    );
}

const input = 'mt-1 w-full rounded-input border border-line bg-card px-3 py-2 text-sm text-ink';

export default function AdminSettingsGeneral({ settings, routes }: Props) {
    const { data, setData, post, processing, errors, recentlySuccessful } = useForm({
        poll_online: String(settings.poll.online),
        poll_activity: String(settings.poll.activity),
        poll_charts: String(settings.poll.charts),
        online_timeout: String(settings.online_timeout),
        banner_max_mb: (Number(settings.ads.banner_max_bytes ?? 5 * MB) / MB).toFixed(2),
        video_max_mb: (Number(settings.ads.video_max_bytes ?? 50 * MB) / MB).toFixed(2),
        video_max_seconds: String(settings.ads.video_max_seconds ?? 60),
        total_quota_gb: (Number(settings.ads.total_quota_bytes ?? 5 * GB) / GB).toFixed(2),
        impression_dedupe_minutes: String(Math.round(Number(settings.ads.impression_dedupe_seconds ?? 1800) / 60)),
        feed_every_n_posts: String(settings.ads.feed_every_n_posts ?? 8),
        ip_allowlist: settings.ip_allowlist.join('\n'),
    });

    const [localError, setLocalError] = useState<string | null>(null);

    function submit(e: React.FormEvent) {
        e.preventDefault();
        setLocalError(null);

        const numeric: Array<keyof typeof data> = [
            'poll_online', 'poll_activity', 'poll_charts', 'online_timeout',
            'banner_max_mb', 'video_max_mb', 'video_max_seconds', 'total_quota_gb',
            'impression_dedupe_minutes', 'feed_every_n_posts',
        ];

        for (const key of numeric) {
            const value = Number(data[key]);

            if (!Number.isFinite(value) || value <= 0) {
                setLocalError(`${String(key)} must be a positive number.`);

                return;
            }
        }

        post('/settings', { preserveScroll: true });
    }

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-6">
            <div className="mb-4">
                <h1 className="text-xl font-bold text-ink">Settings</h1>
                <p className="text-sm text-ink-soft">
                    Runtime defaults from config/admin.php, overridable here. Changes apply on the next request and are audited.
                </p>
            </div>

            <form onSubmit={submit} className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader><CardTitle>Dashboard refresh</CardTitle></CardHeader>
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Field label="Online (s)" hint="min 5"><input className={input} value={data.poll_online} onChange={(e) => setData('poll_online', e.target.value)} /></Field>
                        <Field label="Activity (s)" hint="min 5"><input className={input} value={data.poll_activity} onChange={(e) => setData('poll_activity', e.target.value)} /></Field>
                        <Field label="Charts (s)" hint="min 10"><input className={input} value={data.poll_charts} onChange={(e) => setData('poll_charts', e.target.value)} /></Field>
                    </div>
                </Card>

                <Card>
                    <CardHeader><CardTitle>Presence</CardTitle></CardHeader>
                    <Field label="Online timeout (s)" hint="Seconds of activity after which a user counts as offline (15–86400).">
                        <input className={input} value={data.online_timeout} onChange={(e) => setData('online_timeout', e.target.value)} />
                    </Field>
                </Card>

                <Card>
                    <CardHeader><CardTitle>Advertisement limits</CardTitle></CardHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Banner max (MB)"><input className={input} value={data.banner_max_mb} onChange={(e) => setData('banner_max_mb', e.target.value)} /></Field>
                        <Field label="Video max (MB)"><input className={input} value={data.video_max_mb} onChange={(e) => setData('video_max_mb', e.target.value)} /></Field>
                        <Field label="Video length (s)"><input className={input} value={data.video_max_seconds} onChange={(e) => setData('video_max_seconds', e.target.value)} /></Field>
                        <Field label="Total ad storage (GB)"><input className={input} value={data.total_quota_gb} onChange={(e) => setData('total_quota_gb', e.target.value)} /></Field>
                        <Field label="Impression dedupe (min)"><input className={input} value={data.impression_dedupe_minutes} onChange={(e) => setData('impression_dedupe_minutes', e.target.value)} /></Field>
                        <Field label="Feed ad every N posts"><input className={input} value={data.feed_every_n_posts} onChange={(e) => setData('feed_every_n_posts', e.target.value)} /></Field>
                    </div>
                </Card>

                <Card>
                    <CardHeader><CardTitle>Admin IP allowlist</CardTitle></CardHeader>
                    <Field label="Allowed IPs" hint="One per line. Empty disables the allowlist (loopback is always allowed).">
                        <textarea
                            rows={5}
                            className={input}
                            value={data.ip_allowlist}
                            onChange={(e) => setData('ip_allowlist', e.target.value)}
                            placeholder={'203.0.113.10\n198.51.100.7'}
                        />
                    </Field>
                </Card>

                <Card className="lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="text-sm">
                            {localError && <p className="font-semibold text-red-600">{localError}</p>}
                            {errors.ip_allowlist && <p className="text-red-600">{errors.ip_allowlist}</p>}
                            {recentlySuccessful && <p className="font-semibold text-green-700">Saved.</p>}
                        </div>
                        <div className="flex items-center gap-3">
                            <div className="flex gap-3 text-sm text-ink-soft">
                                <a href={routes.password} className="font-medium text-primary-deep hover:underline">Change password</a>
                                <a href={routes.twoFactor} className="font-medium text-primary-deep hover:underline">Manage 2FA</a>
                                <a href={routes.recoveryCodes} className="font-medium text-primary-deep hover:underline">Recovery codes</a>
                                <a href={routes.moderation} className="font-medium text-primary-deep hover:underline">Moderation settings</a>
                            </div>
                            <button type="submit" disabled={processing} className="rounded-input bg-accent px-5 py-2 text-sm font-semibold text-white disabled:opacity-60">
                                {processing ? 'Saving…' : 'Save settings'}
                            </button>
                        </div>
                    </div>
                </Card>
            </form>
            </div>
        </AdminLayout>
    );
}
