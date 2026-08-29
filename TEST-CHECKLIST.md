> ℹ️ Still useful as a manual end-to-end test, but it predates the rebrand and the bulk
> packing-list/receive features. `HANDOVER.md` §15 explains how to work with the owner.

---

# Spanhaul — Full Test Checklist (Test Mode)

Everything below runs in **simulation mode**: notifications are logged inside the app, no real WhatsApp messages are sent, nothing can break. Work top to bottom. If any step shows an error, stop and paste it to the assistant.

## Part A — Owner portal (control.techengysolutions.com)

1. Log in at **https://control.techengysolutions.com/login** with your owner account.
2. Go to **Companies** → click **Add company** and fill in:
   - Company name: `SpeedGh Logistics (Test)`
   - Contact name / phone / email (yours is fine)
   - Plan: `Pilot` · Staff limit: `10`
   - First administrator: name, email, temporary password (**at least 12 characters** — write it down, you need it in Part B)
3. Click **Create company**.
4. Open the new company from the list → click **Add staff** twice:
   - China warehouse staff: name, email, interface = `China warehouse staff`, temp password (12+ chars)
   - Ghana operations staff: name, email, interface = `Ghana operations staff`, temp password (12+ chars)
5. Write down all 3 emails + passwords (admin, China, Ghana).

## Part B — Company admin (staff.techengysolutions.com)

6. Log out of the owner portal, then log in at **https://staff.techengysolutions.com/login** with the **company administrator** email + password.
7. **Customers** → **Add customer**:
   - Full name: `Kofi Testman`
   - Phone: your real WhatsApp number in international format (e.g. `+233549253380`)
   - Tick **WhatsApp** channel and the **communication consent** box
   - Click **Create customer**
8. **Packages** → **New package**:
   - Chinese courier tracking number: `YT2200812743126` (make one up)
   - Customer: `Kofi Testman`
   - Goods description: `Test cartons`
   - Quantity: `2` cartons · Shipping method: **Sea freight**
   - Save.

## Part C — China warehouse staff

9. Log out, log back in at staff portal as the **China warehouse** account.
10. Go to **Receive**, paste the tracking number from step 8 into the search box.
11. Fill: actual weight `12`, length/width/height `50/40/30`, condition `Good`, storage location `A-01`, then complete the receiving checklist.
12. The package status should change to **received_in_china**.

## Part D — Company admin again (batches + loading schedule)

13. Log back in as the **company administrator**.
14. **Batches** → **Create shipment batch**:
    - Reference: `SEA-TEST-001` · Origin: `Guangzhou` · Destination: `Tema`
    - Pick dates (any near-future dates) and select the received package
    - Save.
15. On the batch, click **Advance** a few times (loaded → departed → arrived…). Each advance = **one** notification per customer, even with many tracking numbers.
16. **Loading dates** → **Create first schedule**:
    - Reference: `LOAD-TEST-001` · Origin `Guangzhou` · Destination `Tema`
    - Cargo cutoff: ~5 days ahead · Loading date: ~7 days ahead · Departure/arrival after that
    - Customer note: `Test schedule, please prepare your goods.`
    - Click **Publish & notify**.
17. Go to **Notifications** (company admin menu). You should see:
    - batch status updates (`SEA-TEST-001`)
    - loading schedule published (`LOAD-TEST-001`)
    - No duplicates (advancing twice does not send twice).

## Part E — One-time switch for customer login (DirectAdmin)

18. In DirectAdmin → **File Manager** → go to `domains/cargo.techengysolutions.com/public_html`
19. **Upload** `Spanhaul-Otp-Preview.zip` there, then right-click → **Extract**.
20. Open `https://spanhaul.techengysolutions.com/enable-otp-preview.php` in your browser.
21. You should see **"Test mode is on"** plus a PHP path and a cron command.
    **Copy the cron command somewhere** — we need it in the next step. The page deletes itself.
22. Back in File Manager, delete the uploaded ZIP file.

## Part F — Customer portal (track.techengysolutions.com)

23. Go to **https://track.techengysolutions.com/login**
24. Enter Kofi Testman's phone (the number from step 7) → request code.
25. The 6-digit code appears **on the verification screen** (test mode). Enter it.
26. On the customer dashboard check:
    - **Your packages** shows the package from step 8
    - **Upcoming loading dates** shows `LOAD-TEST-001`
    - **Register a package**: form has tracking number, description, quantity, shipping method — **no supplier field**
27. Register one expected package from here (e.g. tracking `YT9900112233445`).
28. Optional: send a **Report a problem** test.
29. Log out. On the tracking home page, search the tracking number `YT2200812743126` — the public status timeline should appear.

## Pass criteria

- [ ] Company + 3 staff accounts created (A)
- [ ] Customer + expected package created (B)
- [ ] Package received in China warehouse (C)
- [ ] Batch advanced with consolidated notifications, schedule published, no duplicates (D)
- [ ] OTP switch done + cron command copied (E)
- [ ] Customer logged in with on-screen code, saw packages + loading date, registered package without supplier field (F)
- [ ] Public tracking works (F)
