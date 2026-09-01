# Spanhaul operations, go-live, and device acceptance

## WhatsApp launch policy

Live WhatsApp delivery must remain in simulation mode until the owner portal shows every go-live gate as passed:

1. Meta credentials are saved.
2. Meta accepts the basic `hello_world` test.
3. The `cargobridge_login_code` authentication template is approved.
4. The `shipment_update` utility template is approved.
5. The `payment_update` utility template for bills, receipts, and reminders is approved.
6. Named owners are recorded for token rotation, webhook monitoring, and template changes.
7. The next token-rotation date is in the future.
8. Meta accepts a launch test using all three production templates.
9. Spanhaul receives a correctly signed `delivered` or `read` webhook for one of those launch-test messages.

Changing Meta credentials resets the API and end-to-end test evidence. Production activation is rejected server-side until every gate passes; hiding or bypassing the button does not bypass the policy.

### Operational responsibilities

- **Token owner:** rotates the access token before the recorded date, saves the new credentials, and repeats the launch tests.
- **Webhook owner:** investigates missing/stale webhooks and failed deliveries.
- **Template owner:** controls wording changes and confirms Meta approval before recording a template as approved.

Never paste Meta credentials into documentation, source control, chat, or monitoring notes.

## Automated monitoring

The Laravel scheduler runs `php artisan spanhaul:monitor` every five minutes. It records:

- database connectivity;
- public HTTPS health for owner, staff, and customer portals;
- stale or failed queue jobs;
- failed notification delivery during the last 24 hours;
- the age of the newest DirectAdmin backup archive; and
- TLS certificate expiry for all three portal hosts.

The owner configures the accountable alert email, backup folder, and alert cooldown at **Control portal → Monitoring**. A real SMTP/mail transport must be configured before alert emails can leave the server. Failures are always retained in the monitoring history and activity log even if mail delivery is not configured.

### Independent outage alerts

The server cannot send its own alert if the entire machine is offline. Add all three `/health` URLs shown on the Monitoring page to an independent uptime provider such as UptimeRobot or Better Stack. Configure the same accountable operator as the alert recipient.

Health endpoints reveal only `status` and `service`; they expose no database, queue, customer, path, or credential details.

## Physical-device acceptance

Automated responsive testing does not replace a short check on the phones staff and customers actually use. Complete this list on at least one staff phone and one customer phone:

1. Sign in using the normal staff credentials, PIN, or OTP.
2. Open and close mobile navigation.
3. Search for or register a package.
4. Open a dialog, use its fields, and close it.
5. Confirm there is no page-level sideways scrolling.
6. Confirm text and buttons are readable and easy to tap.
7. Complete one normal staff action or view one customer update.
8. Record the device, browser, tester, result, and notes on the owner Monitoring page.

A failed result is not an acceptance. Record the problem, repair it, and repeat the same device test until it passes.

## Schedule cancellations

Cancelling a schedule that was published automatically notifies exactly the active, consenting importers who received the original publication. A customer created after publication does not receive the cancellation. Cancelling a draft sends no customer message.

## Shipment corrections

A backward exact-status change requires a written reason of at least ten characters. The shipment audit trail records:

- previous and new stage;
- operator;
- date and time;
- whether it was a normal advance, exact change, or backward correction; and
- the correction reason.

## Customer finance visibility

Customers see confirmed consolidation charges only. Their portal displays the final charge, amount paid, outstanding balance, and settlement state. Draft pricing, CBM rates, internal calculations, payment notes, and staff notes remain private.

## Importer invite and sign-in

A company administrator first opens **Staff portal → Company settings → Personalized China warehouse address** and records the receiver prefix (for example `DCL`), China warehouse contact number, and physical China address. Existing importer marks remain unchanged when these details change; new marks use the current prefix.

The administrator then opens **Your branding & importer invite**, copies the customer-host URL or uses **Share on WhatsApp**, and shares it in a WhatsApp chat/channel, by SMS, or by email. The URL is generated server-side for the customer portal; it must never point to the staff host.

- A new importer opens the link, enters their name, phone/WhatsApp number, and required city/location, and chooses a 4–8 digit PIN.
- Spanhaul creates one stable company-specific mark in the form `DCL(KOFI-ACCRA-042)`. The customer portal displays and copies one canonical `Mark / Contact / Address / mark` block; no placeholder replacement is required.
- A returning importer opens the tracking portal, chooses **Customer sign in**, and enters either their phone number or their company shipping mark followed by their PIN.
- The same phone/PIN opens every active shipping-company relationship linked to that phone. The company switcher keeps each tenant's packages and bills scoped correctly.

## Paystack importer billing

The approved settlement model is one Spanhaul Paystack platform account with one verified Paystack subaccount per shipping company. The platform fee is zero at launch. Paystack's own processing fee is borne by the shipping-company subaccount unless policy is changed later.

### Bill workflow and permissions

1. China warehouse staff or a company administrator finish CBM pricing and confirm the consolidation. Confirmation freezes the customer amount, creates the bill state, and defaults the due date to seven days.
2. China and Ghana teams can both view the confirmed charge, paid amount, outstanding balance, due date, reminders, and Paystack attempts.
3. Only a company administrator or Ghana operations may send the bill, send a reminder, or record/correct a manual settlement.
4. A reminder cannot be sent before the bill, after full payment, or more than once on the same day.
5. Manual settlement changes require a receipt/correction note and can never reduce the total below Paystack-confirmed payments.
6. The customer sees no draft, CBM rate, calculation, staff note, or private receipt note.

### Company subaccount onboarding

Do not enable onboarding until the platform's Paystack test integration and signed webhook are verified. Then a company administrator uses **Company settings → Importer payments through Paystack** to choose a Ghana bank and enter the settlement account. Spanhaul:

- asks Paystack to resolve the account name before creating the subaccount;
- creates the subaccount with a zero-percent platform charge;
- stores only the Paystack subaccount code, bank/account names, mode, and last four account digits;
- never persists the full bank account number; and
- requires a separate subaccount for test and live modes so a test code cannot be used for live settlement.

### Platform activation checklist

1. Create and verify the Ghana Paystack business account.
2. Set the signed webhook URL to `https://track.techengysolutions.com/webhooks/paystack` in Paystack test mode.
3. Set `PAYSTACK_SECRET_KEY` and `PAYSTACK_PUBLIC_KEY` privately on the server, then set `PAYSTACK_ENABLED=true` in test mode only.
4. Connect a test company subaccount and complete an end-to-end GHS payment.
5. Confirm the HMAC-SHA512 webhook updates the correct bill exactly once, both teams see it, and the importer receives a receipt in the app.
6. Test wrong signatures, wrong amounts/currencies/subaccounts, duplicate webhooks, duplicate checkout attempts, callbacks, refunds, and a failed checkout.
7. Complete finance/compliance approval and repeat subaccount onboarding with live credentials.
8. Only then replace test keys with live keys, set `PAYSTACK_LIVE_APPROVED=true`, and reconnect each company under live mode.

Paystack remains disabled when keys or approval are absent. No deployment or UI checkbox should be described as a successful live payment until the external test above has actually succeeded.
