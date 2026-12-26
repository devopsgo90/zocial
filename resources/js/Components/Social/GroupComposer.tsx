import { useForm } from '@inertiajs/react';
import { Image as ImageIcon, Send, X } from 'lucide-react';
import { useRef, useState } from 'react';
import Avatar from '@/Components/UI/Avatar';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { Textarea } from '@/Components/UI/Input';
import type { AuthUser } from '@/Types';

/** TASK-139: members-only composer scoped to a group (no visibility picker). */
export default function GroupComposer({ groupSlug, user }: { groupSlug: string; user: AuthUser }) {
    const [photos, setPhotos] = useState<File[]>([]);
    const [video, setVideo] = useState<File | null>(null);
    const [fileError, setFileError] = useState<string | null>(null);
    const photoInput = useRef<HTMLInputElement>(null);
    const videoInput = useRef<HTMLInputElement>(null);

    const form = useForm({ content: '', photos: [] as File[], video: null as File | null });

    const addPhotos = (files: FileList | null) => {
        if (!files) return;
        const errs: string[] = [];
        const picked: File[] = [];
        Array.from(files).forEach((f) => {
            if (!/^image\/(jpeg|png|webp|gif)$/.test(f.type)) errs.push(f.name + ': unsupported image');
            else if (f.size > 10 * 1024 * 1024) errs.push(f.name + ': over 10 MB');
            else picked.push(f);
        });
        const next = [...photos, ...picked].slice(0, 10);
        setPhotos(next);
        form.setData('photos', next);
        setFileError(errs[0] ?? null);
        if (picked.length) setVideo(null);
    };

    const addVideo = (files: FileList | null) => {
        const f = files?.[0];
        if (!f) return;
        if (!/^video\/(mp4|webm|quicktime)$/.test(f.type)) setFileError('Videos must be MP4, WebM or QuickTime');
        else if (f.size > 100 * 1024 * 1024) setFileError('Videos must be 100 MB or smaller');
        else {
            setFileError(null);
            setVideo(f);
            form.setData('video', f);
            setPhotos([]);
            form.setData('photos', []);
        }
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!form.data.content && photos.length === 0 && !video) {
            setFileError('Write something or attach media first.');
            return;
        }
        form.post(`/g/${groupSlug}/posts`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setPhotos([]);
                setVideo(null);
                setFileError(null);
            },
        });
    };

    return (
        <Card>
            <form onSubmit={submit}>
                <div className="flex items-start gap-3">
                    <Avatar src={user.avatar_url} name={user.name} size="md" />
                    <div className="min-w-0 flex-1">
                        <Textarea
                            placeholder="Write something to this group…"
                            value={form.data.content}
                            onChange={(e) => form.setData('content', e.target.value)}
                            error={form.errors.content}
                            rows={2}
                            maxLength={5000}
                        />
                        {(photos.length > 0 || video) && (
                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                {photos.map((p, i) => (
                                    <span key={i} className="relative">
                                        <img src={URL.createObjectURL(p)} alt="" className="h-16 w-16 rounded-lg object-cover" />
                                        <button
                                            type="button"
                                            aria-label={`Remove ${p.name}`}
                                            onClick={() => {
                                                const next = photos.filter((_, j) => j !== i);
                                                setPhotos(next);
                                                form.setData('photos', next);
                                            }}
                                            className="absolute -right-1.5 -top-1.5 rounded-full bg-slate-900 text-white"
                                        >
                                            <X size={12} className="m-0.5" />
                                        </button>
                                    </span>
                                ))}
                                {video && (
                                    <span className="inline-flex items-center gap-1 rounded-lg bg-accent-soft px-2 py-1 text-xs font-bold text-ink">
                                        🎬 {video.name}
                                        <button type="button" aria-label="Remove video" onClick={() => { setVideo(null); form.setData('video', null); }}>
                                            <X size={12} />
                                        </button>
                                    </span>
                                )}
                            </div>
                        )}
                        <div className="mt-2 flex flex-wrap items-center gap-2">
                            <button type="button" onClick={() => photoInput.current?.click()} className="rounded-lg p-1.5 text-ink-soft transition hover:bg-accent-soft hover:text-primary" aria-label="Add photos">
                                <ImageIcon size={18} />
                            </button>
                            <button type="button" onClick={() => videoInput.current?.click()} className="rounded-lg p-1.5 text-ink-soft transition hover:bg-accent-soft hover:text-primary" aria-label="Add video">
                                🎬
                            </button>
                            {fileError && <span className="text-xs font-medium text-red-600">{fileError}</span>}
                            <Button type="submit" size="sm" className="ml-auto" loading={form.processing} disabled={!form.data.content && photos.length === 0 && !video}>
                                <Send size={14} /> Post to group
                            </Button>
                        </div>
                        <input ref={photoInput} type="file" accept="image/*" multiple hidden onChange={(e) => addPhotos(e.target.files)} />
                        <input ref={videoInput} type="file" accept="video/mp4,video/webm,video/quicktime" hidden onChange={(e) => addVideo(e.target.files)} />
                    </div>
                </div>
            </form>
        </Card>
    );
}
