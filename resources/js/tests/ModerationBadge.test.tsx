// TASK-230: the author-only status badge. The server sends `moderation`
// exclusively on the author's own items, so "no payload" and "approved" must
// render nothing — other users and normal published content show no badge.
import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import ModerationBadge from '@/Components/Feed/ModerationBadge';
import type { ModerationInfo } from '@/Types';

function mod(status: ModerationInfo['status'], categories: string[] = []): ModerationInfo {
    return { status, categories, risk_score: 0.5 };
}

describe('ModerationBadge', () => {
    it.each([
        ['pending', 'Under review'],
        ['flagged', 'Needs review'],
        ['rejected', 'Rejected'],
        ['removed', 'Removed'],
    ] as const)('renders %s items as "%s"', (status, label) => {
        render(<ModerationBadge moderation={mod(status)} />);
        expect(screen.getByRole('status')).toHaveTextContent(label);
    });

    it('renders nothing for approved content', () => {
        const { container } = render(<ModerationBadge moderation={mod('approved')} />);
        expect(container).toBeEmptyDOMElement();
    });

    it('renders nothing when the payload is absent (non-author viewers)', () => {
        const { container } = render(<ModerationBadge moderation={null} />);
        expect(container).toBeEmptyDOMElement();
        const empty = render(<ModerationBadge moderation={undefined} />);
        expect(empty.container).toBeEmptyDOMElement();
    });

    it('exposes flagged categories as a tooltip', () => {
        render(<ModerationBadge moderation={mod('flagged', ['hate_speech', 'spam_link'])} />);
        expect(screen.getByRole('status')).toHaveAttribute(
            'title',
            'Flagged categories: hate_speech, spam_link',
        );
    });
});
