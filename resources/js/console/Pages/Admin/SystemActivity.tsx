import { useEffect, useState } from 'react';
import Badge from '@/Components/UI/Badge';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import AdminLayout from './Layout/AdminLayout';

type LogRow = {
    id: number;
    action: string;
    owner: string | null;
    target: string | null;
    metadata: Record<string, unknown> | null;
    ip: string | null;
    created_at: string | null;
};

type Pagination = {
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev: string | null;
    next: string | null;
};

type Health = {
    generated_at: string;
    checks: { database: boolean; redis: boolean };
    queue: { pending: number | null; failed_last_24h: number | null; failed_total: number | null };
    disk: { total_bytes: number; free_bytes: number; used_percent: number | null };
    presence: { online: number | null; online_timeout_seconds: number };
};

type Props = {
    logs: LogRow[];
    pagination: Pagination;
    filters: { action: string; target: string; from: string; to: string };
    actions: string[];
    poll: number;
};

function formatTime(value: string | null): string {
    return value ? new Date(value).toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '—';
}

function formatGb(bytes: number): string {
    return `${(bytes / 1024 ** 3).toFixed(1)} GB`;
}

function tone(ok: boolean | null): 'success' | 'danger' {
    return ok ? 'success' : 'danger';
}

export default function AdminSystemActivity({ logs, pagination, filters, actions, poll }: Props) {
    const [health, setHealth] = useState<Health | null>(null);
    const [form, setForm] = useState(filters);

    useEffect(() => {
        let cancelled = false;

        const load = () =>
            fetch('/api/system-health', { credentials: 'same-origin' })
                .then((res) => res.json())
                .then((payload: Health) => !cancelled && setHealth(payload))
                .catch(() => undefined);

        load();
        const timer = window.setInterval(load, Math.max(10, poll) * 1000);

        return () => {
            cancelled = true;
            window.clearInterval(timer);
        };
    }, [poll]);

    const disk = health?.disk;

    return (
        <AdminLayout>
            <div className="mx-auto max-w-6xl space-y-6">
            <div className="mb-4">
                <h1 className="text-xl font-bold text-ink">System Activity</h1>
                <p className="text-sm text-ink-soft">Audit log with filters, and a live health panel.</p>
            </div>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
                <Card className="!p-3">
                    <p className="text-xs uppercase text-ink-soft">Database</p>
                    <Badge tone={tone(health ? health.checks.database : null)}>{health?.checks.database ? 'ok' : health ? 'down' : '…'}</Badge>
                </Card>
                <Card className="!p-3">
                    <p className="text-xs uppercase text-ink-soft">Redis</p>
                    <Badge tone={tone(health ? health.checks.redis : null)}>{health?.checks.redis ? 'ok' : health ? 'down' : '…'}</Badge>
                </Card>
                <Card className="!p-3">
                    <p className="text-xs uppercase text-ink-soft">Queue depth</p>
                    <p className="text-lg font-bold text-ink tabular-nums">{health?.queue.pending ?? '—'}</p>
                </Card>
                <Card className="!p-3">
                    <p className="text-xs uppercase text-ink-soft">Failed jobs</p>
                    <p className="text-lg font-bold text-ink tabular-nums">
                        {health?.queue.failed_last_24h ?? '—'}
                        <span className="text-xs font-medium text-ink-soft"> / {health?.queue.failed_total ?? '—'} total</span>
                    </p>
                </Card>
                <Card className="!p-3">
                    <p className="text-xs uppercase text-ink-soft">Disk</p>
                    {disk ? (
                        <>
                            <p className="text-lg font-bold text-ink tabular-nums">{disk.used_percent}% used</p>
                            <div className="mt-1 h-1.5 overflow-hidden rounded bg-surface">
                                <div className={`h-full ${disk.used_percent && disk.used_percent > 85 ? 'bg-red-500' : 'bg-accent'}`} style={{ width: `${disk.used_percent ?? 0}%` }} />
                            </div>
                            <p className="mt-1 text-[10px] text-ink-soft">{formatGb(disk.free_bytes)} free of {formatGb(disk.total_bytes)}</p>
                        </>
                    ) : (
                        <p className="text-lg font-bold text-ink">—</p>
                    )}
                </Card>
            </div>

            {health && (
                <p className="mb-4 text-xs text-ink-soft">
                    Health refreshed every {Math.max(10, poll)}s · last update {new Date(health.generated_at).toLocaleTimeString('en-GB')} · online:{' '}
                    {health.presence.online ?? '—'} (timeout {health.presence.online_timeout_seconds}s)
                </p>
            )}

            <Card padded={false}>
                <CardHeader className="flex-wrap px-5 pt-4">
                    <CardTitle>Audit log</CardTitle>
                    <form
                        className="flex flex-wrap items-center gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const params = new URLSearchParams();
                            if (form.action) params.set('action', form.action);
                            if (form.target) params.set('target', form.target);
                            if (form.from) params.set('from', form.from);
                            if (form.to) params.set('to', form.to);
                            window.location.href = `/system-activity${params.toString() ? `?${params.toString()}` : ''}`;
                        }}
                    >
                        <input
                            list="audit-actions"
                            placeholder="action (e.g. moderation.)"
                            value={form.action}
                            onChange={(e) => setForm({ ...form, action: e.target.value })}
                            className="w-44 rounded-input border border-line bg-card px-2.5 py-1.5 text-xs text-ink"
                        />
                        <datalist>
                            {actions.map((a) => <option key={a} value={a} />)}
                        </datalist>
                        <input
                            placeholder="target type or id"
                            value={form.target}
                            onChange={(e) => setForm({ ...form, target: e.target.value })}
                            className="w-40 rounded-input border border-line bg-card px-2.5 py-1.5 text-xs text-ink"
                        />
                        <input type="date" value={form.from} onChange={(e) => setForm({ ...form, from: e.target.value })} className="rounded-input border border-line bg-card px-2 py-1.5 text-xs text-ink" />
                        <input type="date" value={form.to} onChange={(e) => setForm({ ...form, to: e.target.value })} className="rounded-input border border-line bg-card px-2 py-1.5 text-xs text-ink" />
                        <button type="submit" className="rounded-input bg-accent px-3 py-1.5 text-xs font-semibold text-white">Filter</button>
                    </form>
                </CardHeader>

                <table className="w-full text-left text-sm">
                    <thead>
                        <tr className="border-t border-line/70 text-xs uppercase text-ink-soft">
                            <th className="px-5 py-2 font-semibold">When</th>
                            <th className="px-5 py-2 font-semibold">Action</th>
                            <th className="px-5 py-2 font-semibold">Owner</th>
                            <th className="px-5 py-2 font-semibold">Target</th>
                            <th className="px-5 py-2 font-semibold">Details</th>
                            <th className="px-5 py-2 font-semibold">IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        {logs.map((row) => (
                            <tr key={row.id} className="border-t border-line/50 align-top">
                                <td className="whitespace-nowrap px-5 py-2 text-ink-soft">{formatTime(row.created_at)}</td>
                                <td className="px-5 py-2 font-semibold text-ink">{row.action}</td>
                                <td className="px-5 py-2 text-ink-soft">{row.owner ?? 'system'}</td>
                                <td className="px-5 py-2 text-ink-soft">{row.target ?? '—'}</td>
                                <td className="max-w-[320px] truncate px-5 py-2 text-xs text-ink-soft" title={row.metadata ? JSON.stringify(row.metadata) : undefined}>
                                    {row.metadata ? JSON.stringify(row.metadata) : '—'}
                                </td>
                                <td className="px-5 py-2 text-xs text-ink-soft">{row.ip ?? '—'}</td>
                            </tr>
                        ))}
                        {logs.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-5 py-8 text-center text-sm text-ink-soft">No audit entries match this filter.</td>
                            </tr>
                        )}
                    </tbody>
                </table>

                <div className="flex items-center justify-between border-t border-line/70 px-5 py-3 text-sm text-ink-soft">
                    <span>Showing {pagination.from ?? 0}–{pagination.to ?? 0} of {pagination.total}</span>
                    <div className="flex gap-3">
                        {pagination.prev ? <a href={pagination.prev} className="hover:underline">Previous</a> : <span />}
                        <span>{pagination.current_page} / {pagination.last_page}</span>
                        {pagination.next ? <a href={pagination.next} className="hover:underline">Next</a> : <span />}
                    </div>
                </div>
            </Card>
            </div>
        </AdminLayout>
    );
}
