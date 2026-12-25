import { Link, useForm } from '@inertiajs/react';
import GuestLayout from '@/Components/Layout/GuestLayout';
import Button from '@/Components/UI/Button';
import { Input } from '@/Components/UI/Input';
import { Mail } from 'lucide-react';

export default function ForgotPassword({ status }: { status?: string | null }) {
    const { data, setData, post, processing, errors } = useForm({ email: '' });

    return (
        <GuestLayout>
            <h2 className="text-xl font-bold text-ink">Reset your password</h2>
            <p className="mt-1 text-sm text-ink-soft">
                Email us your address and we&apos;ll send a link to choose a new one.
            </p>

            {status && (
                <p className="mt-4 rounded-lg bg-green-50 px-4 py-2.5 text-sm font-medium text-green-700">{status}</p>
            )}

            <form
                className="mt-5 space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    post('/auth/forgot-password');
                }}
            >
                <Input
                    label="Email"
                    type="email"
                    icon={Mail}
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    error={errors.email}
                    autoComplete="email"
                    required
                />
                <Button type="submit" block size="lg" loading={processing}>
                    Email Password Reset Link
                </Button>
            </form>

            <div className="mt-6 text-center text-sm">
                <Link href="/auth/login" className="font-semibold text-primary hover:text-primary-dark">
                    Back to log in
                </Link>
            </div>
        </GuestLayout>
    );
}
