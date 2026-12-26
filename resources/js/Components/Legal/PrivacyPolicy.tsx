import { LegalList, LegalSection } from '@/Components/Legal/LegalParts';

export default function PrivacyPolicy() {
    return (
        <div className="space-y-5">
            <p className="text-xs font-semibold uppercase tracking-wide text-ink-soft">Last updated: 25 December 2026</p>

            <p className="text-sm leading-relaxed text-ink-soft">
                This Privacy Policy explains how Zocial collects, uses, shares, and protects information when you use the
                Zocial website or application.
            </p>

            <LegalSection title="1. Information we collect">
                <LegalList
                    items={[
                        'Account information: the name, username, email address, and password (stored hashed) you provide when registering and any profile details you update.',
                        'Content: posts, comments, messages, reactions, shares, group memberships, photos, videos, audio, and related metadata that you create or upload.',
                        'Usage information: the pages and features you use, posts and accounts you view, device and browser information, IP address, and technical data needed to operate and secure the service.',
                        'Communications: information you provide when contact support or respond to a notice.',
                    ]}
                />
            </LegalSection>

            <LegalSection title="2. How we use information">
                <p>
                    We use information to create and manage accounts; provide the feed, profiles, messaging, groups, and
                    notifications; display content according to your settings; moderate, secure, and improve Zocial;
                    communicate about service, security, and policy updates; and respond to requests or enforce these
                    Terms. We do not use your content for advertising targeting.
                </p>
            </LegalSection>

            <LegalSection title="3. Legal bases">
                <p>
                    Where applicable, we process personal information based on contract, legitimate interests such as
                    security, moderation, and service improvement, consent for optional features, or legal obligation.
                </p>
            </LegalSection>

            <LegalSection title="4. Cookies and local storage">
                <p>
                    We use essential session cookies and local storage to keep you signed in, protect the service, and
                    remember preferences such as theme and sound. We do not currently use advertising or profiling
                    cookies. You can clear cookies or local storage, but some features may not work correctly.
                </p>
            </LegalSection>

            <LegalSection title="5. How we share information">
                <LegalList
                    items={[
                        'Other users, based on your settings and the visibility of your content, including recipients of your messages and members of groups you join.',
                        'Service providers that help us operate the service, such as hosting, database, email delivery, security, and error providers, under appropriate obligations.',
                        'Authorities or other parties when required by law, to protect safety or rights, or with your consent.',
                        'A successor in a merger, acquisition, or business transfer, with appropriate protections.',
                    ]}
                />
                <p>We do not sell your personal information.</p>
            </LegalSection>

            <LegalSection title="6. Data retention">
                <p>
                    We keep information while your account is active and as needed for the purposes described, legal or
                    security requirements, and dispute resolution. We then delete or de-identify it, although copies in
                    backups may persist for a limited period. Messages and content may also be retained as required by
                    law or as part of a report or investigation.
                </p>
            </LegalSection>

            <LegalSection title="7. Your rights and choices">
                <p>
                    Depending on where you live, you may have rights to access, correct, delete, restrict, or object to
                    the processing of your personal information, request a copy, withdraw consent, or lodge a complaint
                    with a supervisory authority. To exercise these rights, contact privacy@zocial.live. We may need to
                    verify your identity and will respond as required by law.
                </p>
                <p>
                    You can delete your account in settings. Deletion may remove or anonymize your content, subject to
                    backups and legal retention.
                </p>
            </LegalSection>

            <LegalSection title="8. Security">
                <p>
                    We use technical and organizational measures, including HTTPS, access controls, password hashing, and
                    monitoring, to protect information. No method of transmission or storage is completely secure, so we
                    cannot guarantee absolute security.
                </p>
            </LegalSection>

            <LegalSection title="9. International transfers, children, and changes">
                <p>
                    Information may be processed in countries other than yours, and we apply appropriate safeguards for
                    those transfers. We do not intend to target children under 13; if we learn we collected data from a
                    child, we will delete it where possible. We may update this Privacy Policy; the Last updated date
                    shows the current version. Contact us at privacy@zocial.live.
                </p>
            </LegalSection>
        </div>
    );
}