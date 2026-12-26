import { describe, expect, it } from 'vitest';
import { useState } from 'react';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import LegalModal, { type LegalTab } from '@/Components/Legal/LegalModal';

function Harness() {
    const [tab, setTab] = useState<LegalTab>('terms');
    return <LegalModal show onClose={() => {}} tab={tab} onTabChange={setTab} />;
}

describe('LegalModal', () => {
    it('shows the Terms of Service and switches to the Privacy Policy', async () => {
        const user = userEvent.setup();
        render(<Harness />);

        expect(screen.getByRole('dialog')).toBeInTheDocument();
        expect(screen.getByText(/acceptance and scope/i)).toBeInTheDocument();

        await user.click(screen.getByRole('button', { name: 'Privacy Policy' }));

        expect(screen.getByText(/information we collect/i)).toBeInTheDocument();
        expect(screen.queryByText(/acceptance and scope/i)).not.toBeInTheDocument();
    });
});