import { BarChart3, Megaphone, Settings, ShieldAlert, Users, Activity } from 'lucide-react';
import { usePage } from '@inertiajs/react';
import Card from '@/Components/UI/Card';
import AdminLayout from './Layout/AdminLayout';
import type { SharedProps } from '@/Types';

const AREAS = [
    { label: 'Live monitoring', description: 'Service health, queues and recent owner activity.', icon: Activity },
    { label: 'Moderation center', description: 'Review flagged content and moderation decisions.', icon: ShieldAlert },
    { label: 'Advertisements', description: 'Manage creatives, placements and campaigns.', icon: Megaphone },
    { label: 'Users', description: 'User management and account actions.', icon: Users },
    { label: 'Analytics', description: 'Platform metrics and trends.', icon: BarChart3 },
    { label: 'Settings', description: 'Console and account configuration.', icon: Settings },
];

type DashboardProps = SharedProps & {
    title?: string;
};

export default function AdminDashboard() {
    const { auth, title } = usePage<DashboardProps>().props;

    return (
        <AdminLayout>
            <div className="mx-auto max-w-5xl space-y-6">
                <div>
                    <h1 className="text-2xl font-bold text-ink">Welcome back, {auth.user?.name ?? 'owner'}</h1>
                    <p className="mt-1 text-sm text-ink-soft">
                        This console shell is in place; each area ships with its own task.
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {AREAS.map((area) => {
                        const Icon = area.icon;
                        return (
                            <Card key={area.label}>
                                <Icon size={20} className="text-primary" />
                                <h2 className="mt-3 text-sm font-bold text-ink">{area.label}</h2>
                                <p className="mt-1 text-sm text-ink-soft">{area.description}</p>
                            </Card>
                        );
                    })}
                </div>

                <Card>
                    <h2 className="text-base font-bold text-ink">Dashboard under construction</h2>
                    <p className="mt-1 text-sm text-ink-soft">
                        Live monitoring, the moderation center, advertisements, user management, analytics and
                        settings are being built. Sign-out is enabled now.
                    </p>
                </Card>
            </div>
        </AdminLayout>
    );
}
