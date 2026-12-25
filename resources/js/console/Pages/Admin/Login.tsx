import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { AlertCircle, Lock, Mail } from 'lucide-react';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { Input } from '@/Components/UI/Input';
import type { SharedProps } from '@/Types';

type LoginProps = SharedProps & {
    csrfToken: string;
    errors: Record<string, string> | null;
    old: Record<string, string> | null;
};

// TASK-207: console sign-in. A plain POST (not an Inertia visit) because the
// controller's post-login redirect targets the 2FA challenge/enroll pages,
// which are Blade views — an X-Inertia follow-up to a Blade route would
// break the SPA flow. Validation errors and old input arrive via the GET
// /login props (show() reads them from the session).
export default function AdminLogin() {
    const { errors, old, csrfToken, flash } = usePage<LoginProps>().props;
    const [email, setEmail] = useState(old?.email ?? '');
    const [password, setPassword] = useState('');

    const generalError = errors?.credentials ?? errors?.error ?? null;

    return (
        <div className="flex min-h-screen items-center justify-center bg-surface px-4 py-12">
            <div className="w-full max-w-md">
                <div className="mb-6 flex flex-col items-center gap-3 text-center">
                    <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-primary shadow-card">
                        <span className="h-3.5 w-3.5 rounded-full bg-white" aria-hidden="true" />
                    </span>
                    <h1 className="text-xl font-bold text-ink">Zocial Owner Console</h1>
                    <p className="text-sm text-ink-soft">Sign in to manage your Zocial account.</p>
                </div>

                <Card className="shadow-pop">
                    {flash?.success && (
                        <div
                            role="status"
                            className="mb-4 flex items-start gap-2 rounded-lg border border-green-200 bg-green-50 px-3 py-2.5 text-sm text-green-800"
                        >
                            {flash.success}
                        </div>
                    )}

                    {generalError && (
                        <div
                            className="mb-4 flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2.5 text-sm text-red-700"
                            role="alert"
                        >
                            <AlertCircle size={16} className="mt-0.5 shrink-0" />
                            {generalError}
                        </div>
                    )}

                    <form method="POST" action="/login" className="space-y-4">
                        <input type="hidden" name="_token" value={csrfToken} />

                        <Input
                            label="Email"
                            type="email"
                            name="email"
                            autoComplete="email"
                            required
                            icon={Mail}
                            value={email}
                            onChange={(event) => setEmail(event.target.value)}
                            error={errors?.email}
                        />

                        <Input
                            label="Password"
                            type="password"
                            name="password"
                            autoComplete="current-password"
                            required
                            icon={Lock}
                            value={password}
                            onChange={(event) => setPassword(event.target.value)}
                            error={errors?.password}
                        />

                        <Button type="submit" variant="primary" size="lg" block>
                            Sign in
                        </Button>
                    </form>

                    <p className="mt-4 text-xs leading-relaxed text-ink-soft">
                        If two-factor authentication is enabled, you will be asked for a 6-digit code after a
                        successful password sign-in.
                    </p>
                </Card>
            </div>
        </div>
    );
}
