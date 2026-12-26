import { useForm } from '@inertiajs/react';
import Avatar from '@/Components/UI/Avatar';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { Textarea } from '@/Components/UI/Input';
import { Image as ImageIcon, Video, X } from 'lucide-react';
import { useRef, useState } from 'react';

interface Props {
    userName: string;
    userAvatar: string | null;
    defaultVisibility: string;
    autoOpen?: boolean;
}

const MAX_PHOTOS = 10;
const MAX_PHOTO_MB = 10;
const MAX_VIDEO_MB = 100;

export default function Composer({
    userName,
    userAvatar,
    defaultVisibility,
    autoOpen = false,
}: Props) {
    const [open, setOpen] = useState(autoOpen);
    const [photos, setPhotos] = useState<File[]>([]);
    const [video, setVideo] = useState<File | null>(null);
    const [fileError, setFileError] = useState<string | null>(null);

    const photoInput = useRef<HTMLInputElement>(null);
    const videoInput = useRef<HTMLInputElement>(null);

    const form = useForm({
        content: '',
        visibility: defaultVisibility,
        photos: [] as File[],
        video: null as File | null,
    });

    const addPhotos = (files: FileList | null) => {
        if (!files) return;
        const errs: string[] = [];
        const picked: File[] = [];

        Array.from(files).forEach((f) => {
            if (!/^image\/(jpeg|png|webp|gif)$/.test(f.type)) {
                errs.push(f.name + ': not a supported image');
                return;
            }
            if (f.size > MAX_PHOTO_MB * 1024 * 1024) {
                errs.push(f.name + ': larger than ' + MAX_PHOTO_MB + ' MB');
                return;
            }
            picked.push(f);
        });

        const next = [...photos, ...picked].slice(0, MAX_PHOTOS);
        if (photos.length + picked.length > MAX_PHOTOS) {
            errs.push('Maximum ' + MAX_PHOTOS + ' photos');
        }
        setPhotos(next);
        form.setData('photos', next);
        setFileError(errs[0] ?? null);
        if (picked.length) setVideo(null);
    };

    const addVideo = (files: FileList | null) => {
        const f = files?.[0];
        if (!f) return;
        if (!/^video\/(mp4|webm|quicktime)$/.test(f.type)) {
            setFileError('Videos must be MP4, WebM or QuickTime');
            return;
        }
        if (f.size > MAX_VIDEO_MB * 1024 * 1024) {
            setFileError('Videos must be ' + MAX_VIDEO_MB + ' MB or smaller');
            return;
        }
        setFileError(null);
        setVideo(f);
        form.setData('video', f);
        setPhotos([]);
        form.setData('photos', []);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!form.data.content && photos.length === 0 && !video) {
            setFileError('Write something or attach a photo/video first.');
            return;
        }
        form.post('/posts', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setPhotos([]);
                setVideo(null);
                setOpen(false);
                setFileError(null);
            },
        });
    };

    return (
        <Card>
            <form onSubmit={submit}>
                <div className="flex items-start gap-3">
                    <Avatar src={userAvatar} name={userName} size="md" />
                    <div className="min-w-0 flex-1">
                        {open ? (
                            <>
                                <Textarea
                                    autoFocus
                                    placeholder={'What\'s on your mind, ' + userName.split(' ')[0] + '?'}
                                    value={form.data.content}
                                    onChange={(e) => form.setData('content', e.target.value)}
                                    error={form.errors.content}
                                    rows={3}
                                    maxLength={5000}
                                />
                                <div className="mt-2 flex flex-wrap items-center gap-3">
                                    <select
                                        value={form.data.visibility}
                                        onChange={(e) => form.setData('visibility', e.target.value)}
                                        aria-label="Post visibility"
                                        className="h-8 rounded-lg border border-line bg-card px-2 text-xs font-semibold text-ink-soft"
                                    >
                                        <option value="public">🌐 Public</option>
                                        <option value="friends">👥 Friends</option>
                                        <option value="private">🔒 Only me</option>
                                    </select>
                                    {fileError && <span className="text-xs font-medium text-red-600">{fileError}</span>}
                                </div>
                            </>
                        ) : (
                            <button
                                type="button"
                                onClick={() => setOpen(true)}
                                className="h-10 w-full rounded-full bg-surface px-4 text-left text-[15px] text-ink-soft transition hover:bg-accent-soft"
                            >
                                What&apos;s on your mind, {userName.split(' ')[0]}?
                            </button>
                        )}

                        {(photos.length > 0 || video) && (
                            <div className="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5">
                                {photos.map((p, i) => (
                                    <Preview key={i} file={p} onRemove={() => {
                                        const next = photos.filter((_, j) => j !== i);
                                        setPhotos(next);
                                        form.setData('photos', next);
                                    }} />
                                ))}
                                {video && (
                                    <div className="relative">
                                        <div className="flex h-20 items-center justify-center rounded-lg bg-surface text-xs font-semibold text-ink-soft">
                                            🎬 {(video.size / 1048576).toFixed(1)} MB
                                        </div>
                                        <RemoveBtn onClick={() => { setVideo(null); form.setData('video', null); }} />
                                    </div>
                                )}
                            </div>
                        )}

                        {open && (
                            <div className="mt-3 flex flex-wrap items-center gap-2 border-t border-line pt-3">
                                <button
                                    type="button"
                                    onClick={() => photoInput.current?.click()}
                                    className="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold text-primary transition hover:bg-accent-soft"
                                >
                                    <ImageIcon size={17} /> Photo
                                </button>
                                <button
                                    type="button"
                                    onClick={() => videoInput.current?.click()}
                                    className="flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-semibold text-primary transition hover:bg-accent-soft"
                                >
                                    <Video size={17} /> Video
                                </button>
                                <div className="ml-auto flex items-center gap-2">
                                    {form.progress?.percentage != null && form.progress.percentage < 100 && (
                                        <span className="text-xs font-semibold text-ink-soft">Uploading {form.progress.percentage}%</span>
                                    )}
                                    <Button type="button" variant="ghost" size="sm" onClick={() => setOpen(false)}>
                                        Cancel
                                    </Button>
                                    <Button type="submit" size="sm" loading={form.processing}>
                                        Post
                                    </Button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>

                <input ref={photoInput} type="file" accept="image/*" multiple className="hidden"
                    onChange={(e) => { addPhotos(e.target.files); e.target.value = ''; }} />
                <input ref={videoInput} type="file" accept="video/mp4,video/webm,video/quicktime" className="hidden"
                    onChange={(e) => { addVideo(e.target.files); e.target.value = ''; }} />
            </form>
        </Card>
    );
}

function Preview({ file, onRemove }: { file: File; onRemove: () => void }) {
    return (
        <div className="relative">
            <img src={URL.createObjectURL(file)} alt="" className="h-20 w-full rounded-lg object-cover" />
            <RemoveBtn onClick={onRemove} />
        </div>
    );
}

function RemoveBtn({ onClick }: { onClick: () => void }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="absolute -right-1.5 -top-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-slate-900/70 text-white transition hover:bg-slate-900"
            aria-label="Remove"
        >
            <X size={12} />
        </button>
    );
}
