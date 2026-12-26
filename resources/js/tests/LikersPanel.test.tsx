import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/Utils/api', () => ({ jsonRequest: vi.fn() }));

import { jsonRequest } from '@/Utils/api';
import LikersPanel from '@/Components/Feed/LikersPopover';

const mockJson = vi.mocked(jsonRequest);

const users = [
    { id: 1, name: 'Budi Santoso', username: 'budi', avatar_url: null },
    { id: 2, name: 'Ani Wijaya', username: 'ani', avatar_url: null },
];

describe('LikersPanel (TASK-283)', () => {
    beforeEach(() => {
        mockJson.mockReset();
    });

    it('lists likers and marks the viewer', async () => {
        mockJson.mockResolvedValue({ total: 2, you_liked: false, users });

        render(
            <LikersPanel url="/posts/7/likes" liked={false} myId={2} onToggleLike={() => {}} />,
        );

        expect(await screen.findByText('Budi Santoso')).toBeInTheDocument();
        expect(screen.getByText('@budi')).toBeInTheDocument();
        expect(screen.getByText('Ani Wijaya')).toBeInTheDocument();
        expect(screen.getByText('(kamu)')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Suka' })).toBeInTheDocument();
        expect(mockJson).toHaveBeenCalledWith('/posts/7/likes', 'GET');
    });

    it('footer reads Hapus like saya when liked and still calls the toggle', async () => {
        mockJson.mockResolvedValue({ total: 1, you_liked: true, users });
        const onToggleLike = vi.fn();

        render(<LikersPanel url="/comments/3/likes" liked myId={9} onToggleLike={onToggleLike} />);

        const btn = await screen.findByRole('button', { name: 'Hapus like saya' });
        fireEvent.click(btn);
        expect(onToggleLike).toHaveBeenCalledTimes(1);
    });

    it('shows the empty state when nobody liked', async () => {
        mockJson.mockResolvedValue({ total: 0, you_liked: false, users: [] });

        render(<LikersPanel url="/posts/9/likes" liked={false} myId={1} onToggleLike={() => {}} />);

        expect(await screen.findByText('Belum ada yang menyukai.')).toBeInTheDocument();
        await waitFor(() => expect(mockJson).toHaveBeenCalledTimes(1));
    });

    it('shows an error when the request fails', async () => {
        mockJson.mockRejectedValue(new Error('boom'));

        render(<LikersPanel url="/posts/10/likes" liked={false} myId={1} onToggleLike={() => {}} />);

        expect(await screen.findByText('Gagal memuat daftar like.')).toBeInTheDocument();
    });
});
