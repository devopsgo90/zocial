import { router } from '@inertiajs/react';
import { useState } from 'react';
import { AlertTriangle, Settings } from 'lucide-react';
import AppLayout from '@/Components/Layout/AppLayout';
import GroupForm from '@/Components/Social/GroupForm';
import Button from '@/Components/UI/Button';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import type { Group } from '@/Types';

interface Props {
    group: Group;
    categories: string[];
}

/** TASK-138: group settings edit (admin-only) + disband. */
export default function GroupEdit({ group, categories }: Props) {
    const [confirmDelete, setConfirmDelete] = useState(false);

    function destroy() {
        router.delete(`/g/${group.slug}`, { preserveScroll: false });
    }

    return (
        <AppLayout showRight={false}>
            <div className="mx-auto max-w-2xl space-y-4">
                <h1 className="flex items-center gap-2 text-xl font-extrabold text-ink">
                    <Settings size={22} className="text-primary" /> Edit “{group.name}”
                </h1>
                <GroupForm
                    group={group}
                    categories={categories}
                    action={`/g/${group.slug}`}
                    method="patch"
                    submitLabel="Save changes"
                    onCancel={() => router.visit(`/g/${group.slug}`)}
                />

                {group.my_role === 'owner' && (
                    <Card className="border-red-200">
                        <CardHeader>
                            <CardTitle className="text-red-600">Danger zone</CardTitle>
                            <AlertTriangle size={16} className="text-red-500" />
                        </CardHeader>
                        {confirmDelete ? (
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-sm text-ink-soft">This deletes the group, its posts and memberships. It cannot be undone.</p>
                                <div className="flex gap-2">
                                    <Button variant="secondary" onClick={() => setConfirmDelete(false)}>
                                        Keep group
                                    </Button>
                                    <Button variant="danger" onClick={destroy}>
                                        Delete for good
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <Button variant="danger" onClick={() => setConfirmDelete(true)}>
                                Delete group
                            </Button>
                        )}
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
