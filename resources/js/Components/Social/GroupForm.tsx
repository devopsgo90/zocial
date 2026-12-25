import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { Image as ImageIcon, Shield, X } from 'lucide-react';
import Button from '@/Components/UI/Button';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import { Input, Textarea } from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import type { Group } from '@/Types';

export interface GroupFormValues {
    name: string;
    description: string;
    privacy: string;
    category: string;
    avatar: File | null;
    cover_photo: File | null;
}

interface Props {
    /** Edit target; undefined = create mode. */
    group?: Group;
    categories: string[];
    action: string;
    method: 'post' | 'patch';
    submitLabel: string;
    onCancel?: () => void;
}

/** TASK-134/138: shared create/edit form (name, description, privacy, category, avatar, cover). */
export default function GroupForm({ group, categories, action, method, submitLabel, onCancel }: Props) {
    const form = useForm<GroupFormValues>({
        name: group?.name ?? '',
        description: group?.description ?? '',
        privacy: group?.privacy ?? 'public',
        category: group?.category ?? '',
        avatar: null,
        cover_photo: null,
    });
    const [avatarPreview, setAvatarPreview] = useState<string | null>(group?.avatar_url ?? null);
    const [coverPreview, setCoverPreview] = useState<string | null>(group?.cover_url ?? null);
    const avatarInput = useRef<HTMLInputElement>(null);
    const coverInput = useRef<HTMLInputElement>(null);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form[method](action, {
            forceFormData: true,
            onSuccess: onCancel,
        });
    };

    const onFile = (key: 'avatar' | 'cover_photo', files: FileList | null, setPreview: (v: string | null) => void) => {
        const f = files?.[0];
        if (!f) return;
        if (!/^image\/(jpeg|png|webp)$/.test(f.type)) {
            form.setError(key as never, 'Use a JPG, PNG or WebP image.');
            return;
        }
        const max = key === 'avatar' ? 5 : 8;
        if (f.size > max * 1024 * 1024) {
            form.setError(key as never, `Image must be ${max} MB or smaller.`);
            return;
        }
        form.setData(key, f);
        setPreview(URL.createObjectURL(f));
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{group ? 'Group settings' : 'Create a group'}</CardTitle>
                <Shield size={16} className="text-primary" />
            </CardHeader>
            <form onSubmit={submit} className="space-y-4">
                {/* cover */}
                <div>
                    <p className="mb-1.5 text-sm font-semibold text-ink">Cover photo</p>
                    <button
                        type="button"
                        onClick={() => coverInput.current?.click()}
                        className="relative block h-36 w-full overflow-hidden rounded-xl border border-dashed border-line bg-surface transition hover:border-accent"
                    >
                        {coverPreview ? (
                            <img src={coverPreview} alt="Cover preview" className="h-full w-full object-cover" />
                        ) : (
                            <span className="flex h-full items-center justify-center gap-2 text-sm font-semibold text-ink-soft">
                                <ImageIcon size={18} /> {group?.cover_url ? 'Replace cover' : 'Add a cover photo (optional)'}
                            </span>
                        )}
                    </button>
                    <input ref={coverInput} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(e) => onFile('cover_photo', e.target.files, setCoverPreview)} />
                    {form.errors.cover_photo && <p className="mt-1 text-xs font-medium text-red-600">{form.errors.cover_photo}</p>}
                </div>

                {/* avatar */}
                <div className="flex items-center gap-4">
                    <button
                        type="button"
                        onClick={() => avatarInput.current?.click()}
                        className="relative h-20 w-20 shrink-0 overflow-hidden rounded-full border border-dashed border-line bg-surface transition hover:border-accent"
                    >
                        {avatarPreview ? (
                            <img src={avatarPreview} alt="Avatar preview" className="h-full w-full object-cover" />
                        ) : (
                            <span className="flex h-full items-center justify-center text-ink-soft">
                                <ImageIcon size={20} />
                            </span>
                        )}
                    </button>
                    <div>
                        <p className="text-sm font-semibold text-ink">Group icon</p>
                        <p className="text-xs text-ink-soft">Square image, JPG/PNG/WebP up to 5 MB.</p>
                        {avatarPreview && (
                            <button
                                type="button"
                                onClick={() => {
                                    form.setData('avatar', null);
                                    setAvatarPreview(group?.avatar_url ?? null);
                                }}
                                className="mt-1 inline-flex items-center gap-1 text-xs font-bold text-primary hover:underline"
                            >
                                <X size={12} /> Remove
                            </button>
                        )}
                    </div>
                    <input ref={avatarInput} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(e) => onFile('avatar', e.target.files, setAvatarPreview)} />
                </div>
                {form.errors.avatar && <p className="text-xs font-medium text-red-600">{form.errors.avatar}</p>}

                <Input label="Group name" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} maxLength={120} placeholder="e.g. Jakarta Design Club" />

                <Textarea label="Description" rows={4} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={form.errors.description} maxLength={2000} placeholder="What is this group about? Who should join?" />

                <div className="grid gap-4 sm:grid-cols-2">
                    <Select
                        label="Privacy"
                        value={form.data.privacy}
                        onChange={(e) => form.setData('privacy', e.target.value)}
                        error={form.errors.privacy}
                        options={[
                            { value: 'public', label: '🌐 Public — anyone can see and join' },
                            { value: 'private', label: '🔒 Private — join by request or invite' },
                        ]}
                    />
                    <Select
                        label="Category"
                        value={form.data.category}
                        onChange={(e) => form.setData('category', e.target.value)}
                        error={form.errors.category}
                        placeholder="Uncategorized"
                        options={categories.map((c) => ({ value: c, label: c.charAt(0).toUpperCase() + c.slice(1) }))}
                    />
                </div>

                <div className="flex justify-end gap-2 pt-1">
                    {onCancel && (
                        <Button type="button" variant="secondary" onClick={onCancel}>
                            Cancel
                        </Button>
                    )}
                    <Button type="submit" loading={form.processing}>
                        {submitLabel}
                    </Button>
                </div>
            </form>
        </Card>
    );
}
