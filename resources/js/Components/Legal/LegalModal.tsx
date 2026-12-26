import { useState } from 'react';
import Modal from '@/Components/UI/Modal';
import PrivacyPolicy from '@/Components/Legal/PrivacyPolicy';
import TermsOfService from '@/Components/Legal/TermsOfService';

export type LegalTab = 'terms' | 'privacy';

export default function LegalModal({
    show,
    onClose,
    tab,
    onTabChange,
}: {
    show: boolean;
    onClose: () => void;
    tab: LegalTab;
    onTabChange: (tab: LegalTab) => void;
}) {
    return (
        <Modal
            show={show}
            onClose={onClose}
            title={tab === 'terms' ? 'Terms of Service' : 'Privacy Policy'}
            maxWidth="lg"
        >
            <div className="mb-3 flex gap-1 border-b border-line">
                <button
                    type="button"
                    onClick={() => onTabChange('terms')}
                    className={`-mb-px border-b-2 px-3 py-2 text-sm font-semibold transition ${
                        tab === 'terms'
                            ? 'border-primary text-primary'
                            : 'border-transparent text-ink-soft hover:text-ink'
                    }`}
                >
                    Terms of Service
                </button>
                <button
                    type="button"
                    onClick={() => onTabChange('privacy')}
                    className={`-mb-px border-b-2 px-3 py-2 text-sm font-semibold transition ${
                        tab === 'privacy'
                            ? 'border-primary text-primary'
                            : 'border-transparent text-ink-soft hover:text-ink'
                    }`}
                >
                    Privacy Policy
                </button>
            </div>

            <div className="max-h-[60vh] overflow-y-auto pr-1">
                {tab === 'terms' ? <TermsOfService /> : <PrivacyPolicy />}
            </div>
        </Modal>
    );
}