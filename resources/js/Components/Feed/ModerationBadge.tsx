// TASK-230: creator-visible moderation status badge.
//
// The server only includes the `moderation` payload on an author's own
// posts/comments (other viewers get null), so rendering this component at
// all means "you are the author of a non-approved item". Approved items
// render nothing — the author sees no badge on normal, published content.
import { ShieldAlert, ShieldQuestion, ShieldX, Eye } from 'lucide-react';
import type { ModerationInfo } from '@/Types';

const copy: Record<string, { label: string; icon: typeof Eye; className: string }> = {
    pending: { label: 'Under review', icon: Eye, className: 'bg-amber-100 text-amber-800' },
    flagged: { label: 'Needs review', icon: ShieldQuestion, className: 'bg-orange-100 text-orange-800' },
    rejected: { label: 'Rejected', icon: ShieldX, className: 'bg-red-100 text-red-700' },
    removed: { label: 'Removed', icon: ShieldAlert, className: 'bg-red-100 text-red-700' },
};

export default function ModerationBadge({ moderation }: { moderation: ModerationInfo | null | undefined }) {
    if (!moderation || moderation.status === 'approved') {
        return null;
    }

    const c = copy[moderation.status];
    if (!c) {
        return null;
    }

    const Icon = c.icon;

    return (
        <span
            role="status"
            title={
                moderation.categories.length > 0
                    ? `Flagged categories: ${moderation.categories.join(', ')}`
                    : undefined
            }
            className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold ${c.className}`}
        >
            <Icon size={11} aria-hidden="true" />
            {c.label}
        </span>
    );
}
