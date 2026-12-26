import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import MediaGallery from '@/Components/Feed/MediaGallery';
import type { MediaItem } from '@/Types';

const photo = (id: number, url: string): MediaItem => ({ id, url, type: 'photo' });

describe('MediaGallery lightbox', () => {
    it('opens a closeable, horizontally scrollable strip with every photo', () => {
        render(<MediaGallery media={[photo(1, '/1.jpg'), photo(2, '/2.jpg'), photo(3, '/3.jpg')]} />);

        fireEvent.click(screen.getByRole('button', { name: 'Open photo 2' }));

        const dialog = screen.getByRole('dialog');
        expect(within(dialog).getAllByTestId('lightbox-image')).toHaveLength(3);
        expect(within(dialog).getByTestId('lightbox-strip')).toHaveClass('overflow-x-auto');
        expect(within(dialog).getByText('2 / 3')).toBeInTheDocument();
        expect(within(dialog).getByLabelText('Close image')).toBeInTheDocument();
        expect(within(dialog).getByLabelText('Previous image')).toBeEnabled();
        expect(within(dialog).getByLabelText('Next image')).toBeEnabled();

        fireEvent.click(within(dialog).getByLabelText('Next image'));
        expect(within(dialog).getByText('3 / 3')).toBeInTheDocument();
        expect(within(dialog).getByLabelText('Next image')).toBeDisabled();

        fireEvent.click(within(dialog).getByLabelText('Close image'));
        expect(screen.queryByRole('dialog')).not.toBeInTheDocument();
    });

    it('opens hidden photos behind the more tile and includes them in the strip', () => {
        const many = Array.from({ length: 8 }, (_, i) => photo(i + 1, `/photo-${i + 1}.jpg`));
        render(<MediaGallery media={many} />);

        fireEvent.click(screen.getByRole('button', { name: 'Show 2 more photos' }));

        const dialog = screen.getByRole('dialog');
        expect(within(dialog).getAllByTestId('lightbox-image')).toHaveLength(8);
        expect(within(dialog).getByText('7 / 8')).toBeInTheDocument();
    });
});