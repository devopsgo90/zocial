/* Shared page/prop types — keep in sync with Laravel Resources (docs/route-map.md). */

export interface AuthUser {
    id: number;
    name: string;
    username: string;
    email: string;
    avatar_url?: string | null;
}

export interface FlashMessages {
    success: string | null;
    error: string | null;
    info: string | null;
}

export interface SharedProps {
    name: string;
    auth: { user: AuthUser | null };
    flash: FlashMessages;
    errors: Record<string, string>;
    [key: string]: unknown;
}

export interface Paginate<T> {
    data: T[];
    next: string | null;
    prev: string | null;
}

/* --- Domain types (mirror Laravel Resources; extended in later phases) --- */

export type FriendStatus = 'none' | 'friends' | 'pending_sent' | 'pending_received';

/** PersonResource (friends, connections, search, suggestions). */
export interface Person {
    id: number;
    name: string;
    username: string;
    bio?: string | null;
    avatar_url?: string | null;
    friend_status: FriendStatus;
    friendship_id: number | null;
    is_following: boolean;
    mutual_count: number;
    followers_count: number;
    online?: boolean;
    is_self: boolean;
}

/** Pending friend request row (FriendController@requests). */
export interface RequestPerson extends Person {
    friendship_id: number;
    requested_at: string;
}

export interface UsersPage {
    data: Person[];
    current_page: number;
    last_page: number;
    total: number;
}

export type PostVisibility = 'public' | 'friends' | 'private';
export type MediaType = 'photo' | 'video';

export interface MediaItem {
    id: number;
    url: string;
    thumb_url?: string | null;
    type: 'photo' | 'video';
    width?: number | null;
    height?: number | null;
    duration_seconds?: number | null;
    /** TASK-157: WebP width variants {width: url} for srcset/blur-up. */
    variants?: Record<string, string>;
}

/** TASK-230: author-only moderation verdict embedded by Post/CommentResource. */
export interface ModerationInfo {
    status: 'pending' | 'approved' | 'flagged' | 'rejected' | 'removed';
    categories: string[];
    risk_score: number;
}

export interface Post {
    id: number;
    author: AuthUser;
    type: 'text' | 'photo' | 'video';
    content: string | null;
    visibility: PostVisibility;
    likes_count: number;
    comments_count: number;
    shares_count: number;
    liked_by_me: boolean;
    /** TASK-271 (S1): bookmark state for this viewer. */
    saved_by_me?: boolean;
    /** TASK-273 (S1): view timestamp, only set on the /recent page. */
    viewed_at?: string | null;
    is_own: boolean;
    created_at: string;
    updated_at: string;
    edited_at: string | null;
    media: MediaItem[];
    group?: { id: number; name: string; slug: string } | null;
    shared_post?: Post | null;
    /** Author-only; null for every other viewer (TASK-230). */
    moderation?: ModerationInfo | null;
}

export interface PostsPage {
    data: Post[];
    next_cursor: string | null;
    per_page: number;
}

export interface Comment {
    id: number;
    post_id: number;
    author: AuthUser;
    parent_id: number | null;
    content: string;
    likes_count: number;
    liked_by_me: boolean;
    is_own: boolean;
    created_at: string;
    edited_at: string | null;
    replies?: Comment[];
    /** Author-only; null for every other viewer (TASK-230). */
    moderation?: ModerationInfo | null;
}

export interface CommentsPage {
    data: Comment[];
    current_page: number;
    last_page: number;
    total: number;
}

export interface ActivityPage<T> {
    data: T[];
    next_cursor: string | null;
}

export interface CommentPostContext {
    id: number;
    content: string | null;
    author: AuthUser;
    group: { id: number; name: string; slug: string } | null;
    media: MediaItem[];
    created_at: string;
    permalink: string;
}

export interface ProfileComment {
    id: number;
    content: string;
    author: AuthUser;
    parent_id: number | null;
    created_at: string;
    edited_at: string | null;
    likes_count: number;
    liked_by_me: boolean;
    is_own: boolean;
    post: CommentPostContext | null;
}

export interface ProfileActivity {
    posts: ActivityPage<Post>;
    comments: ActivityPage<ProfileComment>;
    shares: ActivityPage<Post>;
}

export interface FriendRequest {
    id: number;
    sender: AuthUser;
    receiver: AuthUser;
    status: 'pending' | 'accepted' | 'rejected';
    mutual_count: number;
    created_at: string;
}

export interface Conversation {
    id: number;
    other_user: AuthUser & { online?: boolean };
    last_message: string | null;
    last_message_sender: 'me' | 'them';
    last_message_at: string | null;
    unread_count: number;
}

export interface Message {
    id: number;
    conversation_id: number;
    sender: { id: number; name: string; username: string; avatar_url?: string | null };
    body: string;
    is_me: boolean;
    created_at: string;
    read_at: string | null;
}

export interface AppNotification {
    id: string;
    type:
        | 'friend_request'
        | 'friend_accepted'
        | 'post_liked'
        | 'post_commented'
        | 'comment_replied'
        | 'comment_liked'
        | 'new_follower'
        | 'post_shared'
        | 'message_received'
        | 'group_activity';
    actor: AuthUser;
    subject_type: string | null;
    subject_id: number | null;
    excerpt: string;
    url: string;
    read_at: string | null;
    created_at: string;
}

export interface GroupBrief {
    id: number;
    name: string;
    slug: string;
    privacy: 'public' | 'private';
    avatar_url?: string | null;
}

export interface Group extends GroupBrief {
    description: string | null;
    cover_url?: string | null;
    members_count: number;
    category?: string | null;
    creator: AuthUser;
    my_role: 'owner' | 'admin' | 'moderator' | 'member' | 'pending' | null;
    is_member: boolean;
    pending_count?: number;
    created_at: string;
}

export interface GroupsPage {
    data: Group[];
    current_page: number;
    last_page: number;
    total: number;
}
