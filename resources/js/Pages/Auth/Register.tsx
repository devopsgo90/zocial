import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import GuestLayout from '@/Components/Layout/GuestLayout';
import LegalModal from '@/Components/Legal/LegalModal';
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
    const [legalOpen, setLegalOpen] = useState(false);
    const [legalTab, setLegalTab] = useState<'terms' | 'privacy'>('terms');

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

                <div className="flex items-start gap-2 text-sm text-ink-soft">
                    <input
                        id="terms-accept"
                        type="checkbox"
                        checked={Boolean(data.terms)}
                        onChange={(e) => setData('terms', e.target.checked)}
                        className="mt-0.5 h-4 w-4 rounded border-line text-primary focus:ring-accent"
                    />
                    <div className="space-y-1.5">
                        <label htmlFor="terms-accept" className="cursor-pointer">
                            I agree to the Terms of Service and Privacy Policy.
                        </label>
                        <p className="text-sm leading-relaxed text-ink-soft">
                            Please read them before you continue:{' '}
                            <button
                                type="button"
                                onClick={() => {
                                    setLegalTab('terms');
                                    setLegalOpen(true);
                                }}
                                className="font-semibold text-primary hover:underline"
                            >
                                Terms of Service
                            </button>
                            {' and '}
                            <button
                                type="button"
                                onClick={() => {
                                    setLegalTab('privacy');
                                    setLegalOpen(true);
                                }}
                                className="font-semibold text-primary hover:underline"
                            >
                                Privacy Policy
                            </button>
                            .
                        </p>
                        {errors.terms && <span className="block text-red-600">{errors.terms}</span>}
                    </div>
                </div>

                <Button type="submit" block size="lg" loading={processing}>
                    Create Account
                </Button>
            </form>

            <LegalModal
                show={legalOpen}
                onClose={() => setLegalOpen(false)}
                tab={legalTab}
                onTabChange={setLegalTab}
            />

            <div className="mt-6 border-t border-line pt-5 text-center text-sm text-ink-soft">
                Already have an account?{' '}
                <Link href="/auth/login" className="font-bold text-primary hover:text-primary-dark">
                    Log in
                </Link>
            </div>
        </GuestLayout>
    );
}
