import LegalShell, { LegalSection } from '@/Components/LegalShell';
import { publicRoute } from '@/Components/PublicSite';
import { Link } from '@inertiajs/react';
import { tu } from '@/Hooks/useI18n';

export default function Privacy() {
    return (
        <LegalShell title={tu("Privacy notice")} updated="1 September 2026">
            <p> {tu("Spanhaul is operated by")} <strong>{tu("Techengy Solutions")}</strong>{tu(", Accra, Ghana. This notice explains what personal information the platform holds about you, why it is held, who can see it, and what you can ask us to do with it.")}{' '}</p>

            <LegalSection heading={tu("1. Which role we play")}>
                <p> {tu("Spanhaul is used by independent shipping companies to manage their own customers. For the cargo records described below,")} <strong>{tu("your shipping company decides why your data is processed and is responsible for it")}</strong>{tu(". Techengy Solutions operates the platform on their behalf and processes that data only to provide the service.")}{' '}</p>
                <p>{tu("Techengy Solutions is directly responsible for platform account records, sign-in security, sales enquiries submitted on this website and the operation of the service itself.")}{' '}</p>
            </LegalSection>

            <LegalSection heading={tu("2. What we collect")}>
                <p><strong>{tu("About you as a customer of a shipping company:")}</strong></p>
                <ul>
                    <li>{tu("Your name and the customer reference your shipping company assigns to you")}</li>
                    <li>{tu("Your phone number, and your WhatsApp number where different")}</li>
                    <li>{tu("Your email address, where your shipping company holds one")}</li>
                    <li>{tu("Which contact channels you have agreed to receive updates on")}</li>
                </ul>
                <p><strong>{tu("About your shipments:")}</strong></p>
                <ul>
                    <li>{tu("Package descriptions, quantities and courier tracking numbers")}</li>
                    <li>{tu("Recorded weight, dimensions and condition when received at the warehouse")}</li>
                    <li>{tu("Photographs taken as evidence of receipt where your shipping company uses that feature")}</li>
                    <li>{tu("Each status change, with its location and timestamp")}</li>
                    <li>{tu("Any problem report you choose to raise")}</li>
                </ul>
                <p><strong>{tu("When you request a product demo or quote:")}</strong></p>
                <ul>
                    <li>{tu("Your company and contact name, work email, phone number and role")}</li>
                    <li>{tu("Your approximate monthly package volume, current process and any message you submit")}</li>
                    <li>{tu("The time you consented to sales contact plus first-touch campaign tags, landing page and external referring page, where present")}</li>
                    <li>{tu("A one-way hash of the submitting IP address for abuse prevention; the raw address is not stored in the sales enquiry record")}</li>
                    <li>{tu("Follow-up notes and the status of the sales conversation")}</li>
                </ul>
                <p><strong>{tu("Security records:")}</strong></p>
                <ul>
                    <li>{tu("Your personal PIN, stored only as a cryptographic hash. The PIN itself cannot be read back by Techengy Solutions or your shipping company.")}{' '}</li>
                    <li>{tu("One-time setup or WhatsApp sign-in codes, also stored only as cryptographic hashes and limited by expiry and failed-attempt controls.")}{' '}</li>
                    <li>{tu("An encrypted remembered-device cookie, if you choose to stay signed in")}</li>
                    <li>{tu("Message delivery outcomes, so a failed notification can be retried")}</li>
                </ul>
                <p>
                    <strong>{tu("Customers do not create a conventional password on Spanhaul.")}</strong>{' '}{tu("Access uses a phone number or company-issued special ID together with a personal PIN. A one-time code may be used during first-time setup or when WhatsApp sign-in is enabled.")}{' '}</p>
            </LegalSection>

            <LegalSection heading={tu("3. Why we process it")}>
                <ul>
                    <li>{tu("To identify you and show you only your own shipments")}</li>
                    <li>{tu("To record and verify cargo physically received at the warehouse")}</li>
                    <li>{tu("To send you status updates and loading-date notices you have agreed to receive")}</li>
                    <li>{tu("To answer problem reports about your cargo")}</li>
                    <li>{tu("To keep the platform secure and prevent unauthorised access")}</li>
                    <li>{tu("To review and respond to a demo or quote request you have explicitly submitted")}</li>
                    <li>{tu("To prevent basic form abuse and maintain a useful record of that sales conversation")}</li>
                </ul>
                <p>{tu("First-touch sales attribution is held in browser session storage for the current tab and is submitted only when you choose to send the sales form. This does not activate an advertising pixel, cross-site retargeting or third-party analytics service.")}{' '}</p>
            </LegalSection>

            <LegalSection heading={tu("4. Updates and optional WhatsApp messages")}>
                <p>{tu("Shipment updates are available inside your private Spanhaul account. A shipping company may also enable WhatsApp delivery for sign-in codes and cargo updates. When WhatsApp is enabled, sending a message necessarily discloses your phone number and the message content to the WhatsApp Business Platform.")}{' '}</p>
                <p>{tu("Messages contain shipment status information; they do not contain payment details. Spanhaul records one update per event, so a batch change produces one consolidated update listing only your own affected packages.")}{' '}</p>
            </LegalSection>

            <LegalSection heading={tu("5. Who can see your information")}>
                <ul>
                    <li>
                        <strong>{tu("Your shipping company")}</strong>{' '}{tu("— the staff who handle your cargo, limited by their role within that company.")}{' '}</li>
                    <li>
                        <strong>{tu("Techengy Solutions")}</strong>{' '}{tu("— to operate, secure and support the platform. Support staff can view a portal view when diagnosing a reported problem.")}{' '}</li>
                </ul>
                <p>
                    <strong>{tu("Your data is separated from every other company on the platform.")}</strong>{' '}{tu("Staff of one shipping company cannot see the customers, packages or records of another.")}{' '}</p>
                <p>{tu("Public sales enquiries are available only to authorised Techengy Solutions platform-owner accounts. Shipping-company staff cannot browse that inbox.")}{' '}</p>
                <p>{tu("We do not sell personal information, and we do not use it for advertising.")}</p>
            </LegalSection>

            <LegalSection heading={tu("6. Public tracking")}>
                <p>{tu("Anyone holding a tracking number or package ID can look up that package. A public tracking result shows shipment stages, recorded weight and the shipping company's name. It does not show your name, phone number, email address or the commercial terms of your shipment.")}{' '}</p>
            </LegalSection>

            <LegalSection heading={tu("7. How long we keep it")}>
                <p>{tu("Shipment records are kept for as long as your shipping company needs them for operations, dispute resolution and statutory record-keeping. One-time sign-in codes expire within ten minutes and cannot be reused. Sales enquiry records are removed after two years without activity.")}{' '}</p>
                <p>{tu("Where your shipping company stops using the platform, the handling of its retained records is governed by its agreement with Techengy Solutions.")}{' '}</p>
            </LegalSection>

            <LegalSection heading={tu("8. How we protect it")}>
                <ul>
                    <li>{tu("PINs and sign-in codes stored only as hashes")}</li>
                    <li>{tu("One-time codes are single-use, short-lived and attempt-limited")}</li>
                    <li>{tu("Remembered-device access is encrypted and expires automatically")}</li>
                    <li>{tu("Company-level isolation enforced on every query, not only in the interface")}</li>
                    <li>{tu("Encrypted connections (HTTPS) on every portal")}</li>
                    <li>{tu("Rate limiting on sign-in and code requests to slow automated guessing")}</li>
                    <li>{tu("Webhook requests from the messaging provider are signature-verified")}</li>
                </ul>
            </LegalSection>

            <LegalSection heading={tu("9. Your rights")}>
                <p>{tu("Under the Data Protection Act, 2012 (Act 843) of Ghana you may request access to the personal information held about you, ask for inaccurate information to be corrected, object to processing, and withdraw a consent you have given.")}{' '}</p>
                <p>{tu("Because your shipping company is responsible for your cargo records, the fastest route is to contact that company directly. You may also contact Techengy Solutions and we will pass the request on or handle it where we are the responsible party.")}{' '}</p>
            </LegalSection>

            <LegalSection heading={tu("10. Contact")}>
                <p>{tu("Techengy Solutions — Accra, Greater Accra Region, Ghana. For a request concerning a sales enquiry, use the")}{' '}<Link href={publicRoute('marketing.contact')}>{tu("Spanhaul contact page")}</Link>{tu(". Contact details for your specific shipment are shown on its tracking page, under package details.")}{' '}</p>
            </LegalSection>
        </LegalShell>
    );
}
