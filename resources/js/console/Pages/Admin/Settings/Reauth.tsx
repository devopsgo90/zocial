import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { Input } from '@/Components/UI/Input';
import AdminLayout from '../Layout/AdminLayout';
import type { SharedProps } from '@/Types';

type ReauthProps = SharedProps & {
    title?: string;
    csrfToken: string;
    errors: Record<string, string> | null;
};

// TASK-208: standalone password confirmation. Success opens the 10-minute
// reauth window (server records owner_password_confirmed_at) and redirects
// to the intended page; sensitive actions accept this window or a
// current_password field in the same request.
export default function AdminSettingsReauth() {
    const { errors, csrfToken } = usePage<ReauthProps>().props;
    const [current, setCurrent] = useState('');

    return (
        <AdminLayout>
            <div className="mx-auto max-w-md space-y-6">
                <div>
                    <h1 className="text-2xl font-bold text-ink">Confirm your password</h1>
                    <p className="mt-1 text-sm text-ink-soft">
                        This opens a 10-minute window during which sensitive actions
                        (2FA reset, recovery-code regeneration) are allowed without
                        asking again.
                    </p>
                </div>

                <Card>
                    <form method="POST" action="/password/reauth" className="space-y-4">
                        <input type="hidden" name="_token" value={csrfToken} />

                        <Input
                            label="Current password"
                            type="password"
                            name="current_password"
                            autoComplete="current-password"
                            required
                            icon={KeyRound}
                            value={current}
                            onChange={(event) => setCurrent(event.target.value)}
                            error={errors?.current_password}
                        />

                        <Button type="submit" variant="primary" size="lg" block>
                            Confirm password
                        </Button>
                    </form>
                </Card>
            </div>
        </AdminLayout>
    );
}
