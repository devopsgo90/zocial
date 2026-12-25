import AppLayout from '@/Components/Layout/AppLayout';
import Button from '@/Components/UI/Button';
import Card from '@/Components/UI/Card';
import { Image as ImageIcon, Smile, Video } from 'lucide-react';
import Avatar from '@/Components/UI/Avatar';
import type { AuthUser } from '@/Types';

interface Props {
    user: AuthUser;
    contacts: { id: number; name: string; username: string; online: boolean }[];
    suggestions: { id: number; name: string; username: string; mutual_count: number }[];
    trends: { tag: string; posts: number }[];
}

/** Development preview of the Zocial design system (removed in Phase 6). */
export default function Preview({ user, contacts, suggestions, trends }: Props) {
    return (
        <AppLayout>
            <div className="mx-auto max-w-2xl space-y-4">
                <Card>
                    <div className="flex items-center gap-3">
                        <Avatar src={user.avatar_url} name={user.name} size="md" />
                        <button className="h-10 flex-1 rounded-full bg-surface px-4 text-left text-[15px] text-ink-soft transition hover:bg-accent-soft">
                            What&apos;s on your mind, {user.name.split(' ')[0]}?
                        </button>
                    </div>
                    <div className="mt-3 flex items-center gap-2 border-t border-line pt-3 text-ink-soft">
                        <Button variant="ghost" size="sm">
                            <ImageIcon size={18} className="text-primary" /> Photo
                        </Button>
                        <Button variant="ghost" size="sm">
                            <Video size={18} className="text-primary" /> Video
                        </Button>
                        <Button variant="ghost" size="sm">
                            <Smile size={18} className="text-primary" /> Feeling
                        </Button>
                    </div>
                </Card>

                <Card>
                    <div className="flex items-center gap-3">
                        <Avatar name="Mia Chen" size="md" online />
                        <div>
                            <p className="text-sm font-bold text-ink">Mia Chen</p>
                            <p className="text-xs text-ink-soft">2 hours ago · Public</p>
                        </div>
                    </div>
                    <p className="mt-3 text-[15px] leading-relaxed text-ink">
                        Just joined the Zocial beta — loving the clean purple design. 🟣
                        Welcome to my first post on this platform!
                    </p>
                    <div className="mt-4 flex items-center gap-6 border-t border-line pt-3 text-sm font-semibold text-ink-soft">
                        <button className="flex items-center gap-1.5 text-primary transition hover:text-primary-dark">
                            ♥ 12
                        </button>
                        <span>💬 4</span>
                        <span>↗ 2</span>
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
