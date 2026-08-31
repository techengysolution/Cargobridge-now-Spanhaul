import LegalShell, { LegalSection } from '@/Components/LegalShell';

export default function Privacy() {
    return (
        <LegalShell title="Privacy notice" updated="31 August 2026">
            <p>
                Spanhaul is operated by <strong>Techengy Solutions</strong>, Accra, Ghana. This notice
                explains what personal information the platform holds about you, why it is held, who can
                see it, and what you can ask us to do with it.
            </p>

            <LegalSection heading="1. Which role we play">
                <p>
                    Spanhaul is used by independent shipping companies to manage their own customers.
                    For the cargo records described below, <strong>your shipping company decides why your
                    data is processed and is responsible for it</strong>. Techengy Solutions operates the
                    platform on their behalf and processes that data only to provide the service.
                </p>
                <p>
                    Techengy Solutions is directly responsible for platform account records, sign-in
                    security and the operation of the service itself.
                </p>
            </LegalSection>

            <LegalSection heading="2. What we collect">
                <p><strong>About you as a customer of a shipping company:</strong></p>
                <ul>
                    <li>Your name and the customer reference your shipping company assigns to you</li>
                    <li>Your phone number, and your WhatsApp number where different</li>
                    <li>Your email address, where your shipping company holds one</li>
                    <li>Which contact channels you have agreed to receive updates on</li>
                </ul>
                <p><strong>About your shipments:</strong></p>
                <ul>
                    <li>Package descriptions, quantities and courier tracking numbers</li>
                    <li>Recorded weight, dimensions and condition when received at the warehouse</li>
                    <li>Photographs taken as evidence of receipt where your shipping company uses that feature</li>
                    <li>Each status change, with its location and timestamp</li>
                    <li>Any problem report you choose to raise</li>
                </ul>
                <p><strong>Security records:</strong></p>
                <ul>
                    <li>
                        Your personal PIN, stored only as a cryptographic hash. The PIN itself cannot be
                        read back by Techengy Solutions or your shipping company.
                    </li>
                    <li>
                        One-time setup or WhatsApp sign-in codes, also stored only as cryptographic hashes
                        and limited by expiry and failed-attempt controls.
                    </li>
                    <li>An encrypted remembered-device cookie, if you choose to stay signed in</li>
                    <li>Message delivery outcomes, so a failed notification can be retried</li>
                </ul>
                <p>
                    <strong>Customers do not create a conventional password on Spanhaul.</strong> Access uses
                    a phone number or company-issued special ID together with a personal PIN. A one-time
                    code may be used during first-time setup or when WhatsApp sign-in is enabled.
                </p>
            </LegalSection>

            <LegalSection heading="3. Why we process it">
                <ul>
                    <li>To identify you and show you only your own shipments</li>
                    <li>To record and verify cargo physically received at the warehouse</li>
                    <li>To send you status updates and loading-date notices you have agreed to receive</li>
                    <li>To answer problem reports about your cargo</li>
                    <li>To keep the platform secure and prevent unauthorised access</li>
                </ul>
            </LegalSection>

            <LegalSection heading="4. Updates and optional WhatsApp messages">
                <p>
                    Shipment updates are available inside your private Spanhaul account. A shipping
                    company may also enable WhatsApp delivery for sign-in codes and cargo updates. When
                    WhatsApp is enabled, sending a message necessarily discloses your phone number and the
                    message content to the WhatsApp Business Platform.
                </p>
                <p>
                    Messages contain shipment status information; they do not contain payment details.
                    Spanhaul records one update per event, so a batch change produces one consolidated
                    update listing only your own affected packages.
                </p>
            </LegalSection>

            <LegalSection heading="5. Who can see your information">
                <ul>
                    <li>
                        <strong>Your shipping company</strong> — the staff who handle your cargo, limited
                        by their role within that company.
                    </li>
                    <li>
                        <strong>Techengy Solutions</strong> — to operate, secure and support the platform.
                        Support staff can view a portal view when diagnosing a reported problem.
                    </li>
                </ul>
                <p>
                    <strong>Your data is separated from every other company on the platform.</strong> Staff
                    of one shipping company cannot see the customers, packages or records of another.
                </p>
                <p>We do not sell personal information, and we do not use it for advertising.</p>
            </LegalSection>

            <LegalSection heading="6. Public tracking">
                <p>
                    Anyone holding a package ID can look up that package. A public tracking result shows
                    shipment stages, recorded weight and the shipping company's name. It does not show
                    your name, phone number, email address or the commercial terms of your shipment.
                </p>
            </LegalSection>

            <LegalSection heading="7. How long we keep it">
                <p>
                    Shipment records are kept for as long as your shipping company needs them for
                    operations, dispute resolution and statutory record-keeping. One-time sign-in codes
                    expire within ten minutes and cannot be reused.
                </p>
                <p>
                    Where your shipping company stops using the platform, the handling of its retained
                    records is governed by its agreement with Techengy Solutions.
                </p>
            </LegalSection>

            <LegalSection heading="8. How we protect it">
                <ul>
                    <li>PINs and sign-in codes stored only as hashes</li>
                    <li>One-time codes are single-use, short-lived and attempt-limited</li>
                    <li>Remembered-device access is encrypted and expires automatically</li>
                    <li>Company-level isolation enforced on every query, not only in the interface</li>
                    <li>Encrypted connections (HTTPS) on every portal</li>
                    <li>Rate limiting on sign-in and code requests to slow automated guessing</li>
                    <li>Webhook requests from the messaging provider are signature-verified</li>
                </ul>
            </LegalSection>

            <LegalSection heading="9. Your rights">
                <p>
                    Under the Data Protection Act, 2012 (Act 843) of Ghana you may request access to the
                    personal information held about you, ask for inaccurate information to be corrected,
                    object to processing, and withdraw a consent you have given.
                </p>
                <p>
                    Because your shipping company is responsible for your cargo records, the fastest route
                    is to contact that company directly. You may also contact Techengy Solutions and we
                    will pass the request on or handle it where we are the responsible party.
                </p>
            </LegalSection>

            <LegalSection heading="10. Contact">
                <p>
                    Techengy Solutions — Accra, Greater Accra Region, Ghana.
                    Contact details for your specific shipment are shown on its tracking page, under
                    package details.
                </p>
            </LegalSection>
        </LegalShell>
    );
}
