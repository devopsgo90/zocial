import { useForm } from '@inertiajs/react';
import GuestLayout from '@/Components/Layout/GuestLayout';
import Button from '@/Components/UI/Button';
import { Input } from '@/Components/UI/Input';
import { Mail, Lock } from 'lucide-react';

interface Props {
    email: string;
    token: string;
}

export default function ResetPassword({ email, token }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        token,
        email,
        password: '',
        password_confirmation: '',
    });

    return (
        <GuestLayout>
            <h2 className="text-xl font-bold text-ink">Choose a new password</h2>

            <form
                className="mt-5 space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    post('/auth/reset-password', {
                        onFinish: () => {
                            setData('password', '');
                            setData('password_confirmation', '');
                        },
                    });
                }}
            >
                <Input
                    label="Email"
                    type="email"
                    icon={Mail}
                    value={data.email}
                    onChange={(e) => setData('email', e.target.value)}
                    error={errors.email}
                    required
                />
                <Input
                    label="New password"
                    type="password"
                    icon={Lock}
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    error={errors.password}
                    autoComplete="new-password"
                    required
                />
                <Input
                    label="Confirm new password"
                    type="password"
                    value={data.password_confirmation}
                    onChange={(e) => setData('password_confirmation', e.target.value)}
                    autoComplete="new-password"
                    required
                />
                <Button type="submit" block size="lg" loading={processing}>
                    Reset Password
                </Button>
            </form>
        </GuestLayout>
    );
}
