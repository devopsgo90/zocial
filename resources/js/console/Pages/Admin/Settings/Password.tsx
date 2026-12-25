import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { Input } from '@/Components/UI/Input';
import AdminLayout from '../Layout/AdminLayout';
import type { SharedProps } from '@/Types';

type PasswordProps = SharedProps & {
    title?: string;
    csrfToken: string;
    errors: Record<string, string> | null;
};

// TASK-208: password change. Requires the current password; the server
// verifies it against the owner (Hash::check) and enforces the 8-char
// minimum + confirmation. On success the server regenerates the session and
// opens the reauth window; a flash success renders via the layout banner.
export default function AdminSettingsPassword() {
    const { errors, csrfToken } = usePage<PasswordProps>().props;
    const [current, setCurrent] = useState('');
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');

    return (
        <AdminLayout>
            <div className="mx-auto max-w-md space-y-6">
                <div>
                    <h1 className="text-2xl font-bold text-ink">Password</h1>
                    <p className="mt-1 text-sm text-ink-soft">
                        Changing your password requires your current password. Sensitive
                        actions (2FA reset, recovery-code regeneration) ask for password
                        confirmation again once the 10-minute window expires.
                    </p>
                </div>

                <Card>
                    <form method="POST" action="/settings/password" className="space-y-4">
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

                        <Input
                            label="New password"
                            type="password"
                            name="password"
                            autoComplete="new-password"
                            required
                            value={password}
                            onChange={(event) => setPassword(event.target.value)}
                            error={errors?.password}
                        />

                        <Input
                            label="Confirm new password"
                            type="password"
                            name="password_confirmation"
                            autoComplete="new-password"
                            required
                            value={confirmation}
                            onChange={(event) => setConfirmation(event.target.value)}
                            error={errors?.password_confirmation}
                        />

                        <Button type="submit" variant="primary" size="lg" block>
                            Update password
                        </Button>
                    </form>
                </Card>
            </div>
        </AdminLayout>
    );
}
