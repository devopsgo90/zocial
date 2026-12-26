import { Link, router, useForm } from '@inertiajs/react';
import Avatar from '@/Components/UI/Avatar';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import Dropdown, { DropdownDivider, DropdownItem } from '@/Components/UI/Dropdown';
import Modal from '@/Components/UI/Modal';
import { Textarea } from '@/Components/UI/Input';
import Select from '@/Components/UI/Select';
import MediaGallery from '@/Components/Feed/MediaGallery';
import ModerationBadge from '@/Components/Feed/ModerationBadge';
import timeAgo from '@/Utils/timeAgo';
import type { Post, PostVisibility, SharedProps } from '@/Types';
import {
    Bookmark,
    Globe2,
    Lock,
    MessageCircle,
    MoreHorizontal,
    Pencil,
    Share2,
    Sparkles,
    ThumbsUp,
    Trash2,
    Users,
} from 'lucide-react';
import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import LikersPanel from '@/Components/Feed/LikersPopover';

const visibilityIcon: Record<PostVisibility, typeof Globe2> = {
    public: Globe2,
    friends: Users,
    private: Lock,
};

export default function PostCard({ post, embedded = false }: { post: Post; embedded?: boolean }) {
    const [liked, setLiked] = useState(post.liked_by_me);
    const [likeCount, setLikeCount] = useState(post.likes_count);
    const [saved, setSaved] = useState(Boolean(post.saved_by_me)); // TASK-271 (S1)
    const [editing, setEditing] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [sharing, setSharing] = useState(false);
    const page = usePage() as unknown as SharedProps;

    const edit = useForm({ content: post.content ?? '', visibility: post.visibility as string });
    const share = useForm({ comment: '', visibility: 'friends' as string });
    const del = useForm({});

    function toggleLike() {
        const prevLiked = liked;
        const prevCount = likeCount;
        setLiked(!prevLiked);
        setLikeCount(prevLiked ? prevCount - 1 : prevCount + 1);

        const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') ?? '';

        fetch('/posts/' + post.id + '/like', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
        })
            .then((r) => {
                if (!r.ok) throw new Error('like failed');
                return r.json();
            })
            .then((d: { liked: boolean; likes_count: number }) => {
                setLiked(d.liked);
                setLikeCount(d.likes_count);
            })
            .catch(() => {
                setLiked(prevLiked);
                setLikeCount(prevCount);
            });
    }

    // TASK-271 (S1): optimistic bookmark toggle against POST /posts/{id}/save.
    function toggleSave() {
        const prev = saved;
        setSaved(!prev);

        const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') ?? '';

        fetch('/posts/' + post.id + '/save', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' },
        })
            .then((r) => {
                if (!r.ok) throw new Error('save failed');
                return r.json();
            })
            .then((d: { saved: boolean }) => setSaved(d.saved))
            .catch(() => setSaved(prev));
    }

    const VisIcon = visibilityIcon[post.visibility];

    return (
        <Card padded={!embedded} className={embedded ? 'border-line bg-surface/60 shadow-none' : ''}>
            <div className="flex items-start justify-between gap-2">
                <div className="flex min-w-0 items-center gap-2.5">
                    <Link href={'/u/' + post.author.username}>
                        <Avatar src={post.author.avatar_url} name={post.author.name} size="md" />
                    </Link>
                    <div className="min-w-0">
                        <Link
                            href={'/u/' + post.author.username}
                            className="block truncate text-sm font-bold text-ink hover:text-primary-dark"
                        >
                            {post.author.name}
                        </Link>
                        <p className="flex flex-wrap items-center gap-x-1.5 text-xs text-ink-soft">
                            <time dateTime={post.created_at}>{timeAgo(post.created_at)}</time>
                            <VisIcon size={11} aria-label={'Visibility: ' + post.visibility} />
                            {post.edited_at && <span className="italic">edited</span>}
                            {post.group && (
                                <Link href={'/g/' + post.group.slug} className="text-primary hover:underline">
                                    in {post.group.name}
                                </Link>
                            )}
                        </p>
                    </div>
                </div>

                {!embedded && (
                    <Dropdown
                        trigger={
                            <button
                                type="button"
                                className="rounded-full p-1.5 text-ink-soft transition hover:bg-accent-soft"
                                aria-label="Post options"
                            >
                                <MoreHorizontal size={18} />
                            </button>
                        }
                    >
                        <DropdownItem href={'/posts/' + post.id} icon={Sparkles}>
                            View post
                        </DropdownItem>
                        {post.is_own && (
                            <>
                                <DropdownItem icon={Pencil} onClick={() => setEditing(true)}>
                                    Edit
                                </DropdownItem>
                                <DropdownDivider />
                                <DropdownItem danger icon={Trash2} onClick={() => setDeleting(true)}>
                                    Delete
                                </DropdownItem>
                            </>
                        )}
                    </Dropdown>
                )}
            </div>

            {post.moderation && post.moderation.status !== 'approved' && (
                <div className="mt-2">
                    <ModerationBadge moderation={post.moderation} />
                </div>
            )}

            {post.content && (
                <p className="mt-3 whitespace-pre-wrap text-[15px] leading-relaxed text-ink">{post.content}</p>
            )}
            {post.media.length > 0 && <MediaGallery media={post.media} />}

            {post.shared_post && (
                <div className="mt-3">
                    <p className="mb-1 text-xs font-semibold text-ink-soft">
                        Reposting from{' '}
                        <Link href={'/u/' + post.shared_post.author.username} className="text-primary hover:underline">
                            {post.shared_post.author.name}
                        </Link>
                    </p>
                    <PostCard post={post.shared_post} embedded />
                </div>
            )}

            {(likeCount > 0 || post.comments_count > 0 || post.shares_count > 0) && !embedded && (
                <div className="mt-3 flex items-center gap-3 text-xs text-ink-soft">
                    {likeCount > 0 && (
                        <span className="flex items-center gap-1">
                            <span className="flex h-5 w-5 items-center justify-center rounded-full bg-primary text-[10px] text-white">
                                ♥
                            </span>
                            {likeCount}
                        </span>
                    )}
                    {post.comments_count > 0 && <span>{post.comments_count} comments</span>}
                    {post.shares_count > 0 && <span>{post.shares_count} shares</span>}
                </div>
            )}

            {!embedded && (
                <div className="mt-2 flex items-center border-t border-line pt-1.5">
                    <Dropdown
                        trigger={
                            <button
                                type="button"
                                aria-haspopup="dialog"
                                aria-label={liked ? 'Lihat siapa yang menyukai' : 'Siapa yang menyukai'}
                                aria-pressed={liked}
                        className={
                            'flex flex-1 items-center justify-center gap-1.5 rounded-lg py-2 text-sm font-semibold transition active:scale-[.97] ' +
                            (liked ? 'text-primary' : 'text-ink-soft hover:bg-accent-soft hover:text-primary-dark')
                        }
                    >
                                <ThumbsUp size={17} fill={liked ? 'currentColor' : 'none'} className={liked ? 'animate-pop' : ''} />
                                Like
                            </button>
                        }
                        widthClass="w-72"
                    >
                        <LikersPanel
                            url={'/posts/' + post.id + '/likes'}
                            liked={liked}
                            myId={page.auth?.user?.id ?? null}
                            onToggleLike={toggleLike}
                        />
                    </Dropdown>
                    <Link
                        href={'/posts/' + post.id}
                        className="flex flex-1 items-center justify-center gap-1.5 rounded-lg py-2 text-sm font-semibold text-ink-soft transition hover:bg-accent-soft hover:text-primary-dark"
                    >
                        <MessageCircle size={17} /> Comment
                    </Link>
                    <button
                        type="button"
                        onClick={() => setSharing(true)}
                        className="flex flex-1 items-center justify-center gap-1.5 rounded-lg py-2 text-sm font-semibold text-ink-soft transition hover:bg-accent-soft hover:text-primary-dark"
                    >
                        <Share2 size={17} /> Share
                    </button>
                    <button
                        type="button"
                        onClick={toggleSave}
                        aria-pressed={saved}
                        aria-label={saved ? 'Remove from saved' : 'Save post'}
                        className={
                            'flex flex-1 items-center justify-center gap-1.5 rounded-lg py-2 text-sm font-semibold transition active:scale-[.97] ' +
                            (saved ? 'text-primary' : 'text-ink-soft hover:bg-accent-soft hover:text-primary-dark')
                        }
                    >
                        <Bookmark size={17} fill={saved ? 'currentColor' : 'none'} />
                        {saved ? 'Saved' : 'Save'}
                    </button>
                </div>
            )}

            <Modal show={editing} onClose={() => setEditing(false)} title="Edit post">
                <form
                    className="space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        edit.patch('/posts/' + post.id, {
                            preserveScroll: true,
                            onSuccess: () => setEditing(false),
                        });
                    }}
                >
                    <Textarea
                        value={edit.data.content}
                        onChange={(e) => edit.setData('content', e.target.value)}
                        error={edit.errors.content}
                        maxLength={5000}
                        rows={5}
                    />
                    <Select
                        label="Visibility"
                        value={edit.data.visibility}
                        onChange={(e) => edit.setData('visibility', e.target.value)}
                        options={[
                            { value: 'public', label: 'Public' },
                            { value: 'friends', label: 'Friends only' },
                            { value: 'private', label: 'Only me' },
                        ]}
                    />
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="ghost" onClick={() => setEditing(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" loading={edit.processing}>
                            Save
                        </Button>
                    </div>
                </form>
            </Modal>

            <Modal show={sharing} onClose={() => setSharing(false)} title="Share this post">
                <form
                    className="space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        share.post('/posts/' + post.id + '/share', {
                            preserveScroll: true,
                            onSuccess: () => setSharing(false),
                        });
                    }}
                >
                    <Textarea
                        placeholder="Say something about this…"
                        value={share.data.comment}
                        onChange={(e) => share.setData('comment', e.target.value)}
                        error={share.errors.comment}
                        rows={3}
                    />
                    <Select
                        label="Share to"
                        value={share.data.visibility}
                        onChange={(e) => share.setData('visibility', e.target.value)}
                        options={[
                            { value: 'public', label: 'Public' },
                            { value: 'friends', label: 'Friends only' },
                            { value: 'private', label: 'Only me' },
                        ]}
                    />
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="ghost" onClick={() => setSharing(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" loading={share.processing}>
                            Share now
                        </Button>
                    </div>
                </form>
            </Modal>

            <Modal show={deleting} onClose={() => setDeleting(false)} title="Delete post?" maxWidth="sm">
                <p className="text-sm text-ink-soft">
                    This removes the post and its comments from your profile and the feed.
                </p>
                <div className="mt-5 flex justify-end gap-2">
                    <Button variant="ghost" onClick={() => setDeleting(false)}>
                        Keep it
                    </Button>
                    <Button
                        variant="danger"
                        loading={del.processing}
                        onClick={() =>
                            del.delete('/posts/' + post.id, {
                                preserveScroll: true,
                                onSuccess: () => setDeleting(false),
                            })
                        }
                    >
                        Delete
                    </Button>
                </div>
            </Modal>
        </Card>
    );
}
