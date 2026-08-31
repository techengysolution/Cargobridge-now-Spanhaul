import LegalShell, { LegalSection } from '@/Components/LegalShell';

export default function Terms() {
    return (
        <LegalShell title="Terms of service" updated="31 August 2026">
            <p>
                These terms apply to everyone using Spanhaul — customers tracking a shipment, staff of
                a shipping company, and the shipping companies themselves. Spanhaul is operated by
                <strong> Techengy Solutions</strong>, Accra, Ghana.
            </p>

            <LegalSection heading="1. What Spanhaul is">
                <p>
                    Spanhaul is software that records the movement of cargo between China and Ghana and
                    communicates that status to the customers of the shipping companies using it. It is a
                    record-keeping and notification service.
                </p>
                <p>
                    <strong>Spanhaul does not carry goods, arrange carriage, clear customs, insure cargo
                    or set prices.</strong> Those are the responsibility of the shipping company you
                    contracted with. Any contract for the carriage of your goods is between you and that
                    company, not with Techengy Solutions.
                </p>
            </LegalSection>

            <LegalSection heading="2. Tracking information">
                <p>
                    Status information shown on Spanhaul is recorded by staff of the shipping company
                    handling your cargo, at the point they physically handle it. Physical verification at
                    the warehouse is the authoritative record.
                </p>
                <p>
                    Estimated arrival dates and loading dates are estimates. They change with carrier
                    schedules, weather, port congestion and customs processing. Spanhaul publishes the
                    most recent estimate recorded; it does not guarantee a delivery date.
                </p>
            </LegalSection>

            <LegalSection heading="3. Signing in">
                <ul>
                    <li>Sign-in uses your phone number or company-issued special ID together with your personal PIN.</li>
                    <li>A one-time setup or WhatsApp code may be used where that sign-in channel is active.</li>
                    <li>Codes are single-use, expire after ten minutes, and are invalidated after five failed attempts.</li>
                    <li>Do not share a PIN or code. Techengy Solutions and shipping-company staff will never ask you to reveal one.</li>
                    <li>You may only access shipments linked to your own verified account.</li>
                </ul>
            </LegalSection>

            <LegalSection heading="4. Using the service properly">
                <p>You agree not to:</p>
                <ul>
                    <li>Attempt to access another person's or another company's shipments or records</li>
                    <li>Probe, scan or test the security of the platform, or attempt to bypass access controls</li>
                    <li>Submit false package registrations or false problem reports</li>
                    <li>Use the notification system to send unsolicited or unlawful messages</li>
                    <li>Attempt to disrupt the service or interfere with another company's use of it</li>
                </ul>
                <p>
                    Access may be suspended where these terms are breached, or where required to protect
                    the platform or its users.
                </p>
            </LegalSection>

            <LegalSection heading="5. Responsibilities of shipping companies">
                <p>Shipping companies using Spanhaul are responsible for:</p>
                <ul>
                    <li>The accuracy of the cargo records their staff enter</li>
                    <li>Having a lawful basis to share their customers' contact details with the platform</li>
                    <li>Obtaining their customers' consent for enabled notification channels, including WhatsApp where used</li>
                    <li>Their own pricing, service commitments and customer agreements</li>
                    <li>Keeping their staff accounts current and removing access when staff leave</li>
                </ul>
            </LegalSection>

            <LegalSection heading="6. Availability">
                <p>
                    We aim to keep Spanhaul available at all times, but the service is provided on an
                    "as available" basis. Maintenance, hosting failures, carrier outages and failures of
                    third-party services — including the WhatsApp Business Platform — may interrupt access
                    or delay notifications. A delayed notification does not change the underlying status of
                    your cargo, which remains recorded on the platform.
                </p>
            </LegalSection>

            <LegalSection heading="7. Limitation of liability">
                <p>
                    To the maximum extent permitted by law, Techengy Solutions is not liable for loss
                    arising from the carriage, handling, delay, loss of or damage to goods, or from customs
                    decisions — those matters sit with the shipping company and the carriers involved.
                </p>
                <p>
                    Techengy Solutions' liability in respect of the platform itself is limited to the
                    subscription fees paid by the relevant shipping company in the three months preceding
                    the event giving rise to the claim. Nothing in these terms excludes liability that
                    cannot lawfully be excluded, including liability for fraud.
                </p>
            </LegalSection>

            <LegalSection heading="8. Subscriptions and billing">
                <p>
                    Spanhaul is licensed to shipping companies on a subscription basis. Customers of
                    those companies are not charged for tracking or for receiving notifications. Pricing,
                    plan limits and payment terms are set out in the agreement between Techengy Solutions
                    and the shipping company.
                </p>
            </LegalSection>

            <LegalSection heading="9. Changes to these terms">
                <p>
                    We may update these terms as the service develops. The "last updated" date above
                    reflects the current version. Continued use after a change indicates acceptance of it.
                </p>
            </LegalSection>

            <LegalSection heading="10. Governing law">
                <p>
                    These terms are governed by the laws of the Republic of Ghana, and the courts of Ghana
                    have jurisdiction over any dispute arising from them.
                </p>
            </LegalSection>

            <LegalSection heading="11. Contact">
                <p>
                    Techengy Solutions — Accra, Greater Accra Region, Ghana. Questions about a specific
                    shipment should go to the shipping company handling it; their contact details appear
                    on the tracking page for that package.
                </p>
            </LegalSection>
        </LegalShell>
    );
}
