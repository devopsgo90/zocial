import { LegalList, LegalSection } from '@/Components/Legal/LegalParts';

export default function TermsOfService() {
    return (
        <div className="space-y-5">
            <p className="text-xs font-semibold uppercase tracking-wide text-ink-soft">Last updated: 25 December 2026</p>

            <p className="text-sm leading-relaxed text-ink-soft">
                These Terms of Service (“Terms”) govern your use of Zocial. By creating an account or using Zocial, you agree
                to these Terms. If you do not agree, do not use Zocial.
            </p>

            <LegalSection title="1. Acceptance and scope">
                <p>
                    These Terms apply to your use of the Zocial website, application, and related features. Together with our
                    Privacy Policy, they form the agreement between you and Zocial for using the service.
                </p>
            </LegalSection>

            <LegalSection title="2. Eligibility and accounts">
                <p>
                    You must be at least 13 years old, or the minimum age required in your country, whichever is higher, and
                    legally able to enter into these Terms. Please provide accurate account information and keep your
                    credentials confidential. You are responsible for activity under your account and should tell us promptly
                    if you suspect unauthorized access. You may create one account for yourself.
                </p>
            </LegalSection>

            <LegalSection title="3. Acceptable use">
                <p>Do not use Zocial for illegal or unauthorized purposes. Do not post, share, or encourage content that:</p>
                <LegalList
                    items={[
                        'infringes the rights of another person or violates any law',
                        'harasses, bullies, threatens, or discriminates against others',
                        'contains malware, spam, or deceptive content',
                        'impersonates another person or misrepresents your affiliation',
                        'involves scraping, automating, or accessing Zocial without permission',
                        'involves attempting to gain unauthorized access to accounts, content, or systems',
                    ]}
                />
                <p>
                    We may investigate, remove content, suspend or terminate access, and report illegal activity where
                    appropriate.
                </p>
            </LegalSection>

            <LegalSection title="4. Your content and license">
                <p>
                    You keep ownership of the content you post, including posts, photos, videos, comments, and profile
                    information. By posting, you give Zocial a worldwide, non-exclusive, royalty-free, transferable,
                    sublicensable license to host, store, reproduce, modify for technical or format reasons, display,
                    distribute, and process your content to operate, provide, improve, moderate, and secure Zocial.
                </p>
                <p>
                    This license ends when you delete the content or close your account, except for copies in backups,
                    content shared with others, and items we must keep for legal or security reasons. You represent that
                    you have the rights and permissions needed for your content.
                </p>
            </LegalSection>

            <LegalSection title="5. Privacy">
                <p>
                    Our Privacy Policy explains how we collect, use, share, and retain personal information. By using
                    Zocial, you agree to our processing of personal information as described there. Please do not upload
                    sensitive information you do not want handled as described in the Privacy Policy.
                </p>
            </LegalSection>

            <LegalSection title="6. Suspension and termination">
                <p>
                    We may suspend or terminate access if you violate these Terms, pose a risk to others or the service, or
                    as required by law. You may delete your account at any time from settings. Sections that by their
                    nature should survive, such as ownership, disclaimers, liability, and governing law, survive.
                </p>
            </LegalSection>

            <LegalSection title="7. Changes to Zocial and these Terms">
                <p>
                    We may update Zocial or these Terms. We may post changes and update the Last updated date. If changes
                    are material, we will provide a notice where appropriate. Continuing to use Zocial after the effective
                    date means you accept the updated Terms, unless the law says otherwise.
                </p>
            </LegalSection>

            <LegalSection title="8. Disclaimers and liability">
                <p>
                    The service is provided as is and as available. We do not guarantee uninterrupted, error-free, or
                    secure service, or that content is accurate or complete. To the maximum extent permitted by law,
                    Zocial and its affiliates are not liable for indirect, incidental, special, consequential, or punitive
                    damages, or lost data or profits, arising from your use of the service.
                </p>
                <p>
                    Our total liability for claims is limited to the maximum extent permitted by law. If a liability cap
                    is not permitted by law, it is limited to the amount you paid us in the 12 months before the claim, or
                    the minimum amount required by law if you have not paid. Nothing limits liability that cannot be
                    limited by law.
                </p>
            </LegalSection>

            <LegalSection title="9. Indemnification">
                <p>
                    You agree to indemnify and hold harmless Zocial and its affiliates from claims, damages, losses, and
                    expenses arising from your content, your use of the service, or your breach of these Terms, to the
                    extent permitted by law.
                </p>
            </LegalSection>

            <LegalSection title="10. Governing law and contact">
                <p>
                    These Terms are governed by the laws of the country or region where Zocial is operated, without regard
                    to conflict-of-law rules. Disputes will be resolved in the courts of that jurisdiction, unless
                    applicable law gives you another option. If you are a consumer, you may have additional rights.
                    Contact us at legal@zocial.live.
                </p>
            </LegalSection>
        </div>
    );
}