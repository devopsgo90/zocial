import { Link, router, useForm } from '@inertiajs/react';
import Avatar from '@/Components/UI/Avatar';
import Button from '@/Components/UI/Button';
import Modal from '@/Components/UI/Modal';
import ModerationBadge from '@/Components/Feed/ModerationBadge';
import { Textarea } from '@/Components/UI/Input';
import { useToast } from '@/Components/UI/Toast';
import { jsonRequest } from '@/Utils/api';
import timeAgo from '@/Utils/timeAgo';
import { usePage } from '@inertiajs/react';
import { MessageCircleOff, Pencil, ThumbsUp, Trash2, X } from 'lucide-react';
import Dropdown from '@/Components/UI/Dropdown';
import LikersPanel from '@/Components/Feed/LikersPopover';
import type { SharedProps } from '@/Types';
import { useState } from 'react';
import type { Comment, Post } from '@/Types';

interface CommentsPage {
    data: Comment[];
    current_page: number;
    last_page: number;
    total: number;
}

interface Props {
    post: Post;
    comments: CommentsPage;
}

/** TASK-116 + 117 + 115: comment thread with nested replies + comment likes. */
export default function CommentSection({ post, comments }: Props) {
    const composer = useForm({ body: '' });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        composer.post(`/posts/${post.id}/comments`, {
            preserveScroll: true,
            onSuccess: () => composer.reset(),
        });
    }

    return (
        <section aria-label="Comments" className="rounded-card border border-line/70 bg-card shadow-card">
            <header className="border-b border-line px-4 py-3">
                <h2 className="font-bold text-ink">
                    {comments.total} comment{comments.total === 1 ? '' : 's'}
                </h2>
            </header>

            <ul className="divide-y divide-line/60">
                {comments.data.map((c) => (
                    <CommentItem key={c.id} comment={c} postId={post.id} isRoot />
                ))}
            </ul>

            {comments.current_page < comments.last_page && (
                <button
                    type="button"
                    onClick={() =>
                        router.get(window.location.pathname, { page: comments.current_page + 1 }, { preserveState: true, only: ['comments'] })
                    }
                    className="w-full border-t border-line py-2.5 text-sm font-semibold text-primary hover:bg-accent-soft/40"
                >
                    View more comments
                </button>
            )}

            {comments.data.length === 0 && (
                <p className="flex items-center justify-center gap-2 px-4 py-6 text-sm text-ink-soft">
                    <MessageCircleOff size={16} /> No comments yet — be the first.
                </p>
            )}

            <form onSubmit={submit} className="flex items-start gap-2.5 border-t border-line p-4">
                <textarea
                    value={composer.data.body}
                    onChange={(e) => composer.setData('body', e.target.value)}
                    onKeyDown={(e) => e.key === 'Enter' && !e.shiftKey && (e.preventDefault(), submit(e))}
                    placeholder="Write a comment…"
                    rows={2}
                    maxLength={1000}
                    aria-label="Write a comment"
                    className="min-h-11 w-full resize-y rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-ink-soft/70 transition focus:border-primary focus:bg-card focus:outline-none focus:ring-2 focus:ring-accent/30"
                />
                <Button type="submit" size="sm" loading={composer.processing} disabled={!composer.data.body.trim()} className="mt-1.5">
                    Post
                </Button>
            </form>
            {composer.errors.body && <p className="px-4 pb-3 text-sm text-red-600">{composer.errors.body}</p>}
        </section>
    );
}

function CommentItem({ comment, postId, isRoot = false, depth = 0 }: { comment: Comment; postId: number; isRoot?: boolean; depth?: number }) {
    const toast = useToast();
    const [liked, setLiked] = useState(comment.liked_by_me);
    const [likeCount, setLikeCount] = useState(comment.likes_count);
    const [replying, setReplying] = useState(false);
    const [editing, setEditing] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [showReplies, setShowReplies] = useState(false);

    const page = usePage() as unknown as SharedProps;

    const reply = useForm({ body: '', parent_id: String(comment.id) });
    const edit = useForm({ body: comment.content });

    const replies = comment.replies ?? [];

    function toggleLike() {
        const prevLiked = liked;
        const prevCount = likeCount;
        setLiked(!prevLiked);
        setLikeCount(prevLiked ? prevCount - 1 : prevCount + 1);
        jsonRequest<{ liked: boolean; likes_count: number }>(`/comments/${comment.id}/like`)
            .then((d) => {
                setLiked(d.liked);
                setLikeCount(d.likes_count);
            })
            .catch(() => {
                setLiked(prevLiked);
                setLikeCount(prevCount);
                toast.push('error', 'Could not update like.');
            });
    }

    function remove() {
        reply.delete(`/comments/${comment.id}`, {
            preserveScroll: true,
            onSuccess: () => setConfirmDelete(false),
        });
    }

    return (
        <li id={`comment-${comment.id}`} className={`px-4 py-3 ${isRoot ? '' : 'pl-0'} ${depth > 0 ? 'bg-surface/50' : ''}`}>
            <div className="flex gap-2.5">
                <Link href={`/u/${comment.author.username}`}>
                    <Avatar src={comment.author.avatar_url} name={comment.author.name} size="sm" />
                </Link>
                <div className="min-w-0 flex-1">
                    <p className="flex flex-wrap items-center gap-x-1.5 text-sm">
                        <Link href={`/u/${comment.author.username}`} className="font-bold text-ink hover:text-primary-dark">
                            {comment.author.name}
                        </Link>
                        <time className="text-xs text-ink-soft" dateTime={comment.created_at}>
                            {timeAgo(comment.created_at)}
                        </time>
                        {comment.edited_at && <span className="text-xs italic text-ink-soft">edited</span>}
                        <ModerationBadge moderation={comment.moderation} />
                    </p>

                    {editing ? (
                        <form
                            className="mt-1.5 space-y-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                edit.patch(`/comments/${comment.id}`, {
                                    preserveScroll: true,
                                    onSuccess: () => setEditing(false),
                                });
                            }}
                        >
                            <Textarea value={edit.data.body} onChange={(e) => edit.setData('body', e.target.value)} rows={2} maxLength={1000} error={edit.errors.body} />
                            <div className="flex gap-2">
                                <Button type="submit" size="sm" loading={edit.processing}>Save</Button>
                                <Button type="button" size="sm" variant="ghost" onClick={() => setEditing(false)}>
                                    <X size={14} /> Cancel
                                </Button>
                            </div>
                        </form>
                    ) : (
                        <p className="mt-0.5 whitespace-pre-wrap break-words text-sm text-ink">{comment.content}</p>
                    )}

                    <div className="mt-1 flex items-center gap-3 text-xs font-semibold text-ink-soft">
                        <Dropdown
                            trigger={
                                <button
                                    type="button"
                                    aria-haspopup="dialog"
                                    aria-label={liked ? 'Lihat siapa yang menyukai' : 'Siapa yang menyukai'}
                                    aria-pressed={liked}
                                    className={`flex items-center gap-1 transition active:scale-95 ${liked ? 'text-primary' : 'hover:text-primary-dark'}`}
                                >
                                    <ThumbsUp size={13} fill={liked ? 'currentColor' : 'none'} className={liked ? 'animate-pop' : ''} />
                                    {likeCount > 0 ? likeCount : 'Like'}
                                </button>
                            }
                            widthClass="w-72"
                        >
                            <LikersPanel
                                url={`/comments/${comment.id}/likes`}
                                liked={liked}
                                myId={page.auth?.user?.id ?? null}
                                onToggleLike={toggleLike}
                            />
                        </Dropdown>
                        {isRoot && depth < 2 && (
                            <button type="button" onClick={() => setReplying((v) => !v)} className="hover:text-primary-dark">
                                Reply
                            </button>
                        )}
                        {comment.is_own && (
                            <>
                                <button type="button" onClick={() => setEditing(true)} className="flex items-center gap-0.5 hover:text-primary-dark">
                                    <Pencil size={11} /> Edit
                                </button>
                                <button type="button" onClick={() => setConfirmDelete(true)} className="flex items-center gap-0.5 hover:text-red-600">
                                    <Trash2 size={11} /> Delete
                                </button>
                            </>
                        )}
                    </div>

                    {replying && (
                        <form
                            className="mt-2 flex items-start gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                reply.post(`/posts/${postId}/comments`, {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        setReplying(false);
                                        reply.reset();
                                        setShowReplies(true);
                                    },
                                });
                            }}
                        >
                            <input
                                autoFocus
                                value={reply.data.body}
                                onChange={(e) => reply.setData('body', e.target.value)}
                                placeholder={`Reply to ${comment.author.name}…`}
                                maxLength={1000}
                                className="h-9 flex-1 rounded-full border border-line bg-surface px-3.5 text-sm focus:border-primary focus:bg-card focus:outline-none"
                            />
                            <Button type="submit" size="sm" loading={reply.processing} disabled={!reply.data.body.trim()}>
                                Reply
                            </Button>
                        </form>
                    )}
                </div>
            </div>

            {/* nested replies — flattened by the server to max 2 displayed levels */}
            {isRoot && replies.length > 0 && (
                <div className="mt-2">
                    {!showReplies ? (
                        <button
                            type="button"
                            onClick={() => setShowReplies(true)}
                            className="text-xs font-bold text-primary hover:text-primary-dark"
                        >
                            View {replies.length} {replies.length === 1 ? 'reply' : 'replies'}
                        </button>
                    ) : (
                        <button type="button" onClick={() => setShowReplies(false)} className="text-xs font-bold text-ink-soft hover:text-ink">
                            Hide replies
                        </button>
                    )}
                    {showReplies && (
                        <ul className="mt-1.5 space-y-3 border-l-2 border-line pl-4">
                            {replies.map((r) => (
                                <CommentItem key={r.id} comment={r} postId={postId} depth={1} />
                            ))}
                        </ul>
                    )}
                </div>
            )}

            <Modal show={confirmDelete} onClose={() => setConfirmDelete(false)} title="Delete comment?" maxWidth="sm">
                <p className="text-sm text-ink-soft">This permanently removes the comment and its replies.</p>
                <div className="mt-5 flex justify-end gap-2">
                    <Button variant="ghost" onClick={() => setConfirmDelete(false)}>
                        Keep
                    </Button>
                    <Button variant="danger" loading={reply.processing} onClick={remove}>
                        Delete
                    </Button>
                </div>
            </Modal>
        </li>
    );
}
