# Spanhaul

Multi-company shipment visibility platform for goods moving China → Ghana.

Built and operated by **Techengy Solutions**.

## Live addresses

| Address | Portal |
|---|---|
| `control.techengysolutions.com` | Platform owner control panel |
| `staff.techengysolutions.com` | Shipping-company staff |
| `track.techengysolutions.com` | Public tracking |
| `spanhaul.techengysolutions.com` | Customer app |

## Stack

- Laravel 12 / PHP `^8.2` (production runs 8.4)
- MySQL or MariaDB in production; SQLite for local development
- Inertia.js + React
- Compiled Vite assets — no Node.js runtime needed on the server
- Database-backed sessions, jobs, cache, status history and notifications

> `vite.config.js` targets **es2015**. This is deliberate: older Android phones in Ghana showed a
> blank white page on a modern build. Do not raise the target without a reason.

## Implemented

- Staff authentication; public staff registration disabled
- Company-level data isolation across all five portals
- Company self-service branding (logo + brand colour shown to that company's importers)
- Secure public importer invites (WhatsApp-shareable) with required city/location, personal PINs, company-prefixed shipping marks, and canonical personalized warehouse copy blocks
- Expected package registration by importers only — staff receive cargo against those registrations; there is no supplier field in the flow
- Warehouse receiving, bulk packing-list paste (tracking number + shipping mark), and the
  unidentified-package workflow
- Status history
- Air/sea shipment batches and bulk status transitions
- Notification simulation with idempotency keys
- WhatsApp Cloud API connector with signature-verified webhooks
- Public customer-safe tracking page
- Owner control panel: platform-wide staff, shipments, search, reports, activity log
- Company editing, subscriptions, payment records and billing state (USD)
- Consolidations: group one importer's packages into a single CBM-priced charge

## Local demo

```bash
composer install
npm install
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

Seeded demo login: `admin@techengysolutions.com` / `ChangeMe!2026`
Seeded demo tracking number: `YT893472501CN`

That password exists only for the local seeded dataset and must never be used in production.

## Verification

```bash
npm run build          # must run BEFORE the tests — they render Blade views
php artisan test                 # 163 passed (1070 assertions)
node preview/render-check.mjs    # 138/138 checks, 152 links, 0 dead
```

`npm i jsdom --no-save` is needed once before `render-check.mjs`.

## Documentation

| File | What it is |
|---|---|
| `TAKEOVER.md` | **Current source of truth** — access, keys, deploy automation, env switches, owner rules |
| `docs/AI-DEVELOPER-WORKFLOW.md` | **AI dev workflow** — how this workspace stays small (<128MB), safe, shippable; session start, size hygiene, build→test→push, camera/barcode pattern |
| `NEW-SESSION-PROMPT.md` | Paste verbatim into new AI session — includes workflow reference |
| `HANDOVER.md` | Historical background — superseded by TAKEOVER.md |
| `docs/CONTROL-PORTAL-AUDIT.md` | Owner control-portal audit and the work done in response |
| `DIRECTADMIN-DEPLOYMENT.md` | Deploying to the DirectAdmin server |
| `SUBDOMAIN-DEPLOYMENT.md` | The multi-subdomain portal architecture |
| `TEST-CHECKLIST.md` | Manual end-to-end workflow test |
| `docs/PRODUCT-AND-DEVELOPER-HANDOVER.md` | Deep product plan and data model (older, background only) |
