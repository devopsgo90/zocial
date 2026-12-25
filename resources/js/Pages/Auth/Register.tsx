import { Link, useForm } from '@inertiajs/react';
import GuestLayout from '@/Components/Layout/GuestLayout';
import Button from '@/Components/UI/Button';
import { Input } from '@/Components/UI/Input';
import { AtSign, Lock, Mail, User as UserIcon } from 'lucide-react';

export default function Register() {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        username: '',
        email: '',
        password: '',
        password_confirmation: '',
        terms: false as unknown as boolean,
    });

    return (
        <GuestLayout>
            <div className="md:hidden mb-6 text-center">
                <h1 className="text-2xl font-extrabold text-primary-deep">Zocial</h1>
            </div>

            <h2 className="text-xl font-bold text-ink">Create your account</h2>
            <p className="mt-1 text-sm text-ink-soft">It takes less than a minute.</p>

            <form
                className="mt-5 space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    post('/auth/register', {
                        onFinish: () => {
                            setData('password', '');
                            setData('password_confirmation', '');
                        },
                    });
                }}
            >
                <Input
                    label="Full name"
                    icon={UserIcon}
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    error={errors.name}
                    autoComplete="name"
                    required
                />
                <Input
                    label="Username"
                    icon={AtSign}
                    value={data.username}
                    onChange={(e) => setData('username', e.target.value.toLowerCase())}
                    error={errors.username}
                    hint="4–30 characters: lowercase letters, numbers, dots, underscores."
                    autoComplete="username"
                    required
                />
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
                <Input
                    label="Password"
                    type="password"
                    icon={Lock}
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    error={errors.password}
                    autoComplete="new-password"
                    required
                />
                <Input
                    label="Confirm password"
                    type="password"
                    value={data.password_confirmation}
                    onChange={(e) => setData('password_confirmation', e.target.value)}
                    autoComplete="new-password"
                    required
                />

                <label className="flex cursor-pointer items-start gap-2 text-sm text-ink-soft">
                    <input
                        type="checkbox"
                        checked={Boolean(data.terms)}
                        onChange={(e) => setData('terms', e.target.checked)}
                        className="mt-0.5 h-4 w-4 rounded border-line text-primary focus:ring-accent"
                    />
                    <span>
                        I agree to the <span className="font-semibold text-primary">Terms of Service</span> and{' '}
                        <span className="font-semibold text-primary">Privacy Policy</span>.
                        {errors.terms && <span className="block text-red-600">{errors.terms}</span>}
                    </span>
                </label>

                <Button type="submit" block size="lg" loading={processing}>
                    Create Account
                </Button>
            </form>

            <div className="mt-6 border-t border-line pt-5 text-center text-sm text-ink-soft">
                Already have an account?{' '}
                <Link href="/auth/login" className="font-bold text-primary hover:text-primary-dark">
                    Log in
                </Link>
            </div>
        </GuestLayout>
    );
}
