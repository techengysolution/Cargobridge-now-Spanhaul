# Becoming a Meta Tech Provider — what Techengy Solutions needs

**What "Tech Provider" gets you:** shipping companies can plug in **their own WhatsApp numbers** and send
through their own account, instead of everything going out through one Spanhaul number. That lifts the
"2 numbers / 20 numbers" ceiling you saw on Step 2.

Source of the steps below: Meta's own page, updated 20 Aug 2026 —
https://developers.facebook.com/documentation/business-messaging/whatsapp/solution-providers/get-started-for-tech-providers

---

## The three gates you must pass

| # | Gate | What it proves | Typical wait |
|---|------|----------------|--------------|
| 1 | **Business Verification** | Techengy Solutions is a real registered company | a few days, up to 14 business days |
| 2 | **App Review** | Your app really sends messages and creates templates | varies, often 1–3 weeks |
| 3 | **Access Verification** | You qualify to act as a Tech Provider | about 5 business days |

Gate 1 must finish before you can even start Gate 2.

---

## Gate 1 — Business Verification: paperwork to gather

Meta will ask for: legal business name, business address, phone number, email, website — and then it
contacts you (call, SMS or email) to confirm you're connected to the business.

**Have these ready before you start:**

- [ ] **Certificate of Incorporation** (from the Registrar General / ORC). The company name on it is the
      name you must type into Meta — character for character. If your certificate says
      "Techengy Solutions Limited", typing "Techengy Solutions" gets you rejected.
- [ ] **Tax registration document** (TIN / VAT certificate issued by GRA). ⚠️ Self-filed tax returns are
      **not** accepted — it must be a document GRA issued to you.
- [ ] **Proof of address or phone** — a utility bill or business bank statement in the company's name.
      A utility bill can prove address/phone but **cannot** prove the company name, so you still need one
      of the two above.
- [ ] **Company email** on your own domain (e.g. name@techengysolutions.com) — not Gmail.
- [ ] **A business phone number you can answer**, because Meta sends a code to it.
- [ ] **Two-factor authentication turned ON** for the admin(s) of the Meta Business Portfolio.
- [ ] **A working website that shows your legal company name.**

**File rules:** PDF, PNG or JPG · under 10 MB · clear, un-cropped, not expired, in English · name and
address on the document must match what you typed.

---

## Gate 2 — App Review: what Meta checks

- [ ] **App icon** — square image, 512×512 up to 1024×1024 px, JPG/GIF/PNG, under 5 MB.
- [ ] **Privacy policy URL** — must be a live, public page. ⚠️ **Currently broken — see blockers below.**
- [ ] **App category** filled in.
- [ ] **Two screen recordings:**
      1. A message created and sent **from your app** and received in WhatsApp (phone or web).
      2. Your app **creating a message template**.
      - *Shortcut Meta allows:* instead of showing your app, record yourself using the **API Setup**
        cURL to send a test message, and record **WhatsApp Manager** creating a template.
- [ ] **Advanced access to two permissions** (this is the whole point of App Review):
      - `whatsapp_business_messaging` — send messages on behalf of your clients
      - `whatsapp_business_management` — reach your clients' WhatsApp Business Accounts.
        Without it, calls on accounts you don't own silently fail with error 200.
- [ ] A written explanation of **how you use client data** and why you need each permission.

---

## Gate 3 — Access Verification

A short form about your company. Meta takes about 5 business days. This is the step that actually
labels you a Tech Provider.

---

## What has to be technically ready

- [ ] **App in Live mode** (yours is still "In development" — finish Step 2 first).
- [ ] **Valid HTTPS certificate** on every domain that shows the sign-up button. Yours have this already.
- [ ] **Embedded Signup button** added inside Spanhaul, with your domain listed in
      **Allowed domains** and **Valid OAuth redirect URIs** in App Settings. *(I build this part.)*
- [ ] **Webhooks configured** and subscribed to `messages` **and** `account_update` — `account_update`
      fires the moment a company finishes signing up, and carries the account IDs Spanhaul needs.
- [ ] **Billing:** each company you onboard **adds its own credit card** to your WhatsApp Business
      Platform Account. Note this is the *opposite* of your current plan of paying Meta yourself and
      re-billing monthly — as a Tech Provider Meta bills the company directly.

---

## Ghana-specific things to sort out first

1. **Exact legal name.** I need the name exactly as it appears on your Certificate of Incorporation.
2. **Your main website describes a different business.** I checked techengysolutions.com — it presents
   Techengy as building materials, smart home and solar. There is nothing on it about software or
   shipment tracking. Meta's reviewers compare your website against your app. This needs a line or a
   page that explains the software side.
3. **Your Meta app is still named "CargoBridge".** Clients see the app name during sign-up. It should be
   renamed to match Spanhaul / Techengy, and it must not contain the word "WhatsApp".

---

## Order of operations (don't skip ahead)

1. Finish what you're doing now: webhook on spanhaul → Add payment → send test message → **Live mode**.
2. Gather the Gate 1 paperwork above.
3. Fix the three Ghana-specific items.
4. Start Business Verification.
5. While it reviews, I record the two demo videos and wire up Embedded Signup.
6. App Review → Access Verification.

---

## The easier alternative

Instead of doing all this alone, you can **onboard through a Solution Partner** (Twilio, Infobip,
360dialog and similar). You still do Business Verification and App Review, but they carry the billing
line of credit and the registration plumbing. It costs a margin per message. Worth pricing before you
commit to going independent.
