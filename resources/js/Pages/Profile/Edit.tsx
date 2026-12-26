import { router, useForm } from '@inertiajs/react';
import AppLayout from '@/Components/Layout/AppLayout';
import Avatar from '@/Components/UI/Avatar';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { Input, Textarea } from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import { ImagePlus, Video } from 'lucide-react';
import { useRef, useState } from 'react';

interface ProfileData {
    name: string;
    username: string;
    bio: string | null;
    location: string | null;
    website: string | null;
    birth_date: string | null;
    gender: string | null;
    avatar_url: string | null;
    cover_url: string | null;
}

export default function ProfileEdit({ profile }: { profile: ProfileData }) {
    const [avatarPreview, setAvatarPreview] = useState<string | null>(null);
    const [coverPreview, setCoverPreview] = useState<string | null>(null);
    const avatarInput = useRef<HTMLInputElement>(null);
    const coverInput = useRef<HTMLInputElement>(null);

    const { data, setData, patch, processing, errors } = useForm({
        _method: 'patch',
        name: profile.name,
        username: profile.username,
        bio: profile.bio ?? '',
        location: profile.location ?? '',
        website: profile.website ?? '',
        birth_date: profile.birth_date ?? '',
        gender: profile.gender ?? '',
        avatar: null as File | null,
        cover_photo: null as File | null,
    });

    return (
        <AppLayout showRight={false}>
            <div className="mx-auto max-w-2xl space-y-5">
                <h1 className="text-2xl font-extrabold text-ink">Edit profile</h1>

                {/* cover */}
                <Card padded={false} className="overflow-hidden">
                    <button
                        type="button"
                        onClick={() => coverInput.current?.click()}
                        className="group relative block h-44 w-full bg-gradient-to-br from-primary-deep via-primary to-accent"
                        style={coverPreview || profile.cover_url ? { backgroundImage: `url(${coverPreview ?? profile.cover_url})`, backgroundSize: 'cover', backgroundPosition: 'center' } : undefined}
                    >
                        <span className="absolute inset-0 flex items-center justify-center bg-slate-950/0 text-sm font-semibold text-white opacity-0 transition group-hover:bg-slate-950/40 group-hover:opacity-100">
                            <Video size={16} className="mr-1.5" /> Change cover photo
                        </span>
                    </button>
                    <input
                        ref={coverInput}
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        className="hidden"
                        onChange={(e) => {
                            const f = e.target.files?.[0] ?? null;
                            setData('cover_photo', f);
                            setCoverPreview(f ? URL.createObjectURL(f) : null);
                        }}
                    />
                </Card>

                {/* avatar + form */}
                <Card>
                    <div className="flex items-center gap-4">
                        <Avatar src={avatarPreview ?? profile.avatar_url} name={profile.name} size="xl" />
                        <Button variant="outline" size="sm" onClick={() => avatarInput.current?.click()}>
                            <ImagePlus size={15} /> Change avatar
                        </Button>
                        <input
                            ref={avatarInput}
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            className="hidden"
                            onChange={(e) => {
                                const f = e.target.files?.[0] ?? null;
                                setData('avatar', f);
                                setAvatarPreview(f ? URL.createObjectURL(f) : null);
                            }}
                        />
                    </div>

                    <form
                        className="mt-6 space-y-4"
                        encType="multipart/form-data"
                        onSubmit={(e) => {
                            e.preventDefault();
                            patch('/settings/profile', { forceFormData: true, preserveScroll: true });
                        }}
                    >
                        <Input label="Name" value={data.name} onChange={(e) => setData('name', e.target.value)} error={errors.name} required />
                        <Input label="Username" value={data.username} onChange={(e) => setData('username', e.target.value.toLowerCase())} error={errors.username} required />
                        <Textarea label="Bio" value={data.bio} onChange={(e) => setData('bio', e.target.value)} error={errors.bio} maxLength={500} hint={`${data.bio.length}/500`} />
                        <Input label="Location" value={data.location} onChange={(e) => setData('location', e.target.value)} error={errors.location} placeholder="City, Country" />
                        <Input label="Website" type="url" value={data.website} onChange={(e) => setData('website', e.target.value)} error={errors.website} placeholder="https://…" />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Input label="Birth date" type="date" value={data.birth_date} onChange={(e) => setData('birth_date', e.target.value)} error={errors.birth_date} />
                            <Select
                                label="Gender"
                                value={data.gender}
                                onChange={(e) => setData('gender', e.target.value)}
                                error={errors.gender}
                                placeholder="Prefer not to say"
                                options={[
                                    { value: 'male', label: 'Male' },
                                    { value: 'female', label: 'Female' },
                                    { value: 'other', label: 'Other' },
                                    { value: 'undisclosed', label: 'Undisclosed' },
                                ]}
                            />
                        </div>

                        <div className="flex justify-end gap-3 border-t border-line pt-4">
                            <Button variant="ghost" type="button" onClick={() => window.history.back()}>
                                Cancel
                            </Button>
                            <Button type="submit" loading={processing}>
                                Save changes
                            </Button>
                        </div>
                    </form>
                </Card>
            </div>
        </AppLayout>
    );
}
