import { router } from '@inertiajs/react';
import { UsersRound } from 'lucide-react';
import AppLayout from '@/Components/Layout/AppLayout';
import GroupForm from '@/Components/Social/GroupForm';

interface Props {
    categories: string[];
}

/** TASK-134: create group form. */
export default function GroupCreate({ categories }: Props) {
    return (
        <AppLayout showRight={false}>
            <div className="mx-auto max-w-2xl space-y-4">
                <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                    <UsersRound size={22} className="text-primary" /> Create a group
                </h1>
                <GroupForm
                    categories={categories}
                    action="/groups"
                    method="post"
                    submitLabel="Create group"
                    onCancel={() => router.get('/groups')}
                />
            </div>
        </AppLayout>
    );
}
