import { router, usePage } from '@inertiajs/react';
import AppLayout from '@/Components/Layout/AppLayout';
import Button from '@/Components/UI/Button';
import { LogOut, MailCheck } from 'lucide-react';
import type { SharedProps } from '@/Types';

export default function VerifyEmail({ status }: { status?: string | null }) {
    const { auth } = usePage<SharedProps>().props;

    const resend = () => router.post('/auth/email/verification-notification', {}, { preserveScroll: true });
    const logout = () => router.post('/auth/logout');

    return (
        <AppLayout showRight={false}>
            <div className="mx-auto mt-10 max-w-md rounded-card border border-line/70 bg-white p-8 text-center shadow-card">
                <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-accent-soft text-primary">
                    <MailCheck size={26} />
                </div>
                <h1 className="mt-4 text-xl font-bold text-ink">Verify your email</h1>
                <p className="mt-2 text-sm text-ink-soft">
                    We&apos;ve sent a verification link to{' '}
                    <span className="font-semibold text-ink">{auth.user?.email}</span>. Click it to unlock posting,
                    messaging and the full feed.
                </p>

                {status === 'verification-link-sent' && (
                    <p className="mt-4 rounded-lg bg-green-50 px-4 py-2 text-sm font-medium text-green-700">
                        A fresh verification link has been sent to your email address.
                    </p>
                )}

                <div className="mt-6 flex items-center justify-center gap-3">
                    <Button onClick={resend}>Resend email</Button>
                    <Button variant="ghost" onClick={logout}>
                        <LogOut size={16} /> Log out
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
