import { Link, useForm } from '@inertiajs/react';
import GuestLayout from '@/Components/Layout/GuestLayout';
import Button from '@/Components/UI/Button';
import { Input } from '@/Components/UI/Input';
import { Mail, Lock } from 'lucide-react';

interface Props {
    canReset?: boolean;
    status?: string | null;
}

export default function Login({ canReset = true, status }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false as unknown as boolean,
    });

    return (
        <GuestLayout>
            <div className="md:hidden mb-6 text-center">
                <h1 className="text-2xl font-extrabold text-primary-deep">Zocial</h1>
                <p className="text-sm text-ink-soft">Connect. Share. Belong.</p>
            </div>

            {status && (
                <p className="mb-4 rounded-lg bg-green-50 px-4 py-2.5 text-sm font-medium text-green-700">{status}</p>
            )}

            <h2 className="text-xl font-bold text-ink">Log in</h2>

            <form
                className="mt-5 space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    post('/auth/login', { onFinish: () => setData('password', '') });
                }}
            >
                <Input
                    label="Email"
                    type="email"
                    icon={Mail}
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    error={errors.email}
                    autoComplete="username"
                    required
                />
                <Input
                    label="Password"
                    type="password"
                    icon={Lock}
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    error={errors.password}
                    autoComplete="current-password"
                    required
                />

                <div className="flex items-center justify-between text-sm">
                    <label className="flex cursor-pointer items-center gap-2 text-ink-soft">
                        <input
                            type="checkbox"
                            checked={Boolean(data.remember)}
                            onChange={(e) => setData('remember', e.target.checked)}
                            className="h-4 w-4 rounded border-line text-primary focus:ring-accent"
                        />
                        Remember me
                    </label>
                    {canReset && (
                        <Link href="/auth/forgot-password" className="font-semibold text-primary hover:text-primary-dark">
                            Forgot password?
                        </Link>
                    )}
                </div>

                <Button type="submit" block size="lg" loading={processing}>
                    Log In
                </Button>
            </form>

            <div className="mt-6 border-t border-line pt-5 text-center text-sm text-ink-soft">
                Don&apos;t have an account?{' '}
                <Link href="/auth/register" className="font-bold text-primary hover:text-primary-dark">
                    Create one
                </Link>
            </div>
        </GuestLayout>
    );
}
