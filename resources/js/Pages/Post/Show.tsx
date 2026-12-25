import AppLayout from '@/Components/Layout/AppLayout';
import CommentSection from '@/Components/Feed/CommentSection';
import PostCard from '@/Components/Feed/PostCard';
import type { CommentsPage, Post } from '@/Types';

export default function PostShow({ post, comments }: { post: Post; comments: CommentsPage }) {
    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <PostCard post={post} />
                <CommentSection post={post} comments={comments} />
            </div>
        </AppLayout>
    );
}
