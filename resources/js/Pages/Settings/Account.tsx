import { useForm } from '@inertiajs/react';
import AppLayout from '@/Components/Layout/AppLayout';
import Button from '@/Components/UI/Button';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import { Input } from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import { AlertTriangle } from 'lucide-react';
import { useState } from 'react';

interface SettingsProps {
    account: { name: string; username: string; email: string; email_verified: boolean };
    settings: {
        profile_visibility: 'public' | 'friends' | 'private';
        privacy_default: 'public' | 'friends' | 'private';
        show_friend_list: boolean;
        notify_friend_requests: boolean;
        notify_likes: boolean;
        notify_comments: boolean;
        notify_shares: boolean;
        notify_messages: boolean;
    };
}

type Section = 'profile' | 'password' | 'privacy' | 'notifications' | 'danger';

const navItems: { id: Section; label: string }[] = [
    { id: 'profile', label: 'Account' },
    { id: 'password', label: 'Password' },
    { id: 'privacy', label: 'Privacy' },
    { id: 'notifications', label: 'Notifications' },
    { id: 'danger', label: 'Deactivation' },
];

export default function SettingsAccount(props: SettingsProps) {
    const [section, setSection] = useState<Section>('profile');

    return (
        <AppLayout
            showRight
            rightOverride={
                <Card padded={false}>
                    <CardHeader className="border-b border-line px-5 py-3.5">
                        <CardTitle>Settings</CardTitle>
                    </CardHeader>
                    <nav className="p-2">
                        {navItems.map((item) => (
                            <button
                                key={item.id}
                                type="button"
                                onClick={() => setSection(item.id)}
                                className={`flex w-full items-center rounded-lg px-3 py-2.5 text-left text-sm font-semibold transition ${
                                    section === item.id ? 'bg-accent-soft text-primary-deep' : 'text-ink-soft hover:bg-surface'
                                }`}
                            >
                                {item.label}
                            </button>
                        ))}
                    </nav>
                </Card>
            }
        >
            <div className="mx-auto max-w-xl space-y-4">
                <h1 className="text-2xl font-extrabold text-ink">{navItems.find((n) => n.id === section)?.label}</h1>

                {section === 'profile' && <AccountSection {...props} />}
                {section === 'password' && <PasswordSection />}
                {section === 'privacy' && <PrivacySection {...props} />}
                {section === 'notifications' && <NotificationsSection {...props} />}
                {section === 'danger' && <DangerSection />}
            </div>
        </AppLayout>
    );
}

function AccountSection({ account }: SettingsProps) {
    const { data, setData, patch, processing, errors } = useForm({
        name: account.name,
        username: account.username,
        email: account.email,
        current_password: '',
    });

    return (
        <Card>
            <form
                className="space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    patch('/settings/account', { preserveScroll: true, onSuccess: () => setData('current_password', '') });
                }}
            >
                <Input label="Name" value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} required />
                <Input label="Username" value={data.username} onChange={(e) => setData('username', e.target.value.toLowerCase())} error={errors.username} required />
                <Input
                    label="Email"
                    type="email"
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    error={errors.email}
                    hint={account.email_verified ? 'Verified' : 'Unverified — changing email requires your current password.'}
                    required
                />
                {data.email !== account.email && (
                    <Input
                        label="Confirm with current password"
                        type="password"
                        value={data.current_password}
                        onChange={(e) => setData('current_password', e.target.value)}
                        error={errors.current_password}
                        autoComplete="current-password"
                    />
                )}
                <div className="flex justify-end border-t border-line pt-4">
                    <Button type="submit" loading={processing}>Save account</Button>
                </div>
            </form>
        </Card>
    );
}

function PasswordSection() {
    const { data, setData, patch, processing, errors, reset } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    return (
        <Card>
            <form
                className="space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    patch('/settings/password', { preserveScroll: true, onSuccess: () => reset() });
                }}
            >
                <Input label="Current password" type="password" value={data.current_password} onChange={(e) => setData('current_password', e.target.value)} error={errors.current_password} autoComplete="current-password" required />
                <Input label="New password" type="password" value={data.password} onChange={(e) => setData('password', e.target.value)} error={errors.password} autoComplete="new-password" required />
                <Input label="Confirm new password" type="password" value={data.password_confirmation} onChange={(e) => setData('password_confirmation', e.target.value)} autoComplete="new-password" required />
                <div className="flex justify-end border-t border-line pt-4">
                    <Button type="submit" loading={processing}>Change password</Button>
                </div>
            </form>
        </Card>
    );
}

function PrivacySection({ settings }: SettingsProps) {
    const { data, setData, patch, processing } = useForm({
        profile_visibility: settings.profile_visibility,
        privacy_default: settings.privacy_default,
        show_friend_list: settings.show_friend_list ? '1' : '0',
    });

    return (
        <Card>
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); patch('/settings/privacy', { preserveScroll: true }); }}>
                <Select
                    label="Who can see my profile"
                    value={data.profile_visibility}
                    onChange={(e) => setData('profile_visibility', e.target.value as never)}
                    options={[
                        { value: 'public', label: 'Everyone' },
                        { value: 'friends', label: 'Friends only' },
                        { value: 'private', label: 'Only me' },
                    ]}
                />
                <Select
                    label="Default post visibility"
                    value={data.privacy_default}
                    onChange={(e) => setData('privacy_default', e.target.value as never)}
                    options={[
                        { value: 'public', label: 'Public' },
                        { value: 'friends', label: 'Friends only' },
                        { value: 'private', label: 'Only me' },
                    ]}
                />
                <label className="flex cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                    <input
                        type="checkbox"
                        checked={data.show_friend_list === '1'}
                        onChange={(e) => setData('show_friend_list', e.target.checked ? '1' : '0')}
                        className="h-4 w-4 rounded border-line text-primary focus:ring-accent"
                    />
                    Show my friend list on my profile
                </label>
                <div className="flex justify-end border-t border-line pt-4">
                    <Button type="submit" loading={processing}>Save privacy</Button>
                </div>
            </form>
        </Card>
    );
}

function NotificationsSection({ settings }: SettingsProps) {
    const { data, setData, patch, processing } = useForm({
        notify_friend_requests: settings.notify_friend_requests ? '1' : '0',
        notify_likes: settings.notify_likes ? '1' : '0',
        notify_comments: settings.notify_comments ? '1' : '0',
        notify_shares: settings.notify_shares ? '1' : '0',
        notify_messages: settings.notify_messages ? '1' : '0',
    });

    const toggle = (key: keyof typeof data, label: string) => (
        <label key={key} className="flex cursor-pointer items-center justify-between py-2.5 text-sm font-medium text-ink">
            {label}
            <button
                type="button"
                role="switch"
                aria-checked={data[key] === '1'}
                onClick={() => setData(key, data[key] === '1' ? '0' : '1')}
                className={`relative h-6 w-11 rounded-full transition ${data[key] === '1' ? 'bg-primary' : 'bg-line'}`}
            >
                <span className={`absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all ${data[key] === '1' ? 'left-[22px]' : 'left-0.5'}`} />
            </button>
        </label>
    );

    return (
        <Card>
            <form onSubmit={(e) => { e.preventDefault(); patch('/settings/notifications', { preserveScroll: true }); }}>
                <div className="divide-y divide-line/70">
                    {toggle('notify_friend_requests', 'Friend requests')}
                    {toggle('notify_likes', 'Likes on your posts')}
                    {toggle('notify_comments', 'Comments and replies')}
                    {toggle('notify_shares', 'Shares of your posts')}
                    {toggle('notify_messages', 'New messages')}
                </div>
                <div className="flex justify-end border-t border-line pt-4">
                    <Button type="submit" loading={processing}>Save preferences</Button>
                </div>
            </form>
        </Card>
    );
}

function DangerSection() {
    const [confirming, setConfirming] = useState(false);
    const { data, setData, post, processing, errors } = useForm({ password: '' });

    return (
        <Card className="border-red-200">
            <div className="flex items-start gap-3">
                <AlertTriangle className="mt-0.5 shrink-0 text-red-500" size={20} />
                <div>
                    <h3 className="font-bold text-ink">Deactivate account</h3>
                    <p className="mt-1 text-sm text-ink-soft">
                        Your profile and content are hidden immediately. Sign in again any time to reactivate.
                    </p>
                    {!confirming ? (
                        <Button variant="danger" size="sm" className="mt-4" onClick={() => setConfirming(true)}>
                            Deactivate my account
                        </Button>
                    ) : (
                        <form
                            className="mt-4 space-y-3"
                            onSubmit={(e) => { e.preventDefault(); post('/settings/deactivate'); }}
                        >
                            <Input
                                label="Confirm your password"
                                type="password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                error={errors.password}
                                autoComplete="current-password"
                                required
                            />
                            <div className="flex gap-2">
                                <Button type="submit" variant="danger" loading={processing}>Yes, deactivate</Button>
                                <Button type="button" variant="ghost" onClick={() => setConfirming(false)}>Cancel</Button>
                            </div>
                        </form>
                    )}
                </div>
            </div>
        </Card>
    );
}
