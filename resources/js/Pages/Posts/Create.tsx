import AppLayout from '@/Components/Layout/AppLayout';
import Composer from '@/Components/Feed/Composer';
import { usePage } from '@inertiajs/react';
import type { AuthUser, SharedProps } from '@/Types';

export default function PostsCreate() {
    const { auth } = usePage<SharedProps>().props;
    const user = auth.user as AuthUser;

    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <h1 className="px-1 text-xl font-bold text-ink">Create post</h1>
                <Composer
                    userName={user.name}
                    userAvatar={user.avatar_url ?? null}
                    defaultVisibility="friends"
                    autoOpen
                />
            </div>
        </AppLayout>
    );
}