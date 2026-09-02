# Spanhaul — Portal & Brand Reference for Design (2026-09-02)

Everything below is **extracted from the running code/live site**, not approximated. Screenshots in `screenshots/` were taken from a local demo tenant with **fake data** ("Golden Route Shipping").

## 1. Where the real things live today

| Surface | URL |
|---|---|
| Public site + importer login/portal | `https://track.techengysolutions.com` |
| Staff portal | `https://staff.techengysolutions.com` |
| Platform control (owner) | `https://control.techengysolutions.com` |
| `spanhaul.techengysolutions.com` | 302 → track (public) / staff (login) |
| `cargo.techengysolutions.com` | 301 → spanhaul |

No staging URL exists; use the live site + this screenshot pack.

## 2. Brand system (exact)

- **Fonts:** Space Grotesk (display/brand) + Inter (UI/body). Icons: `lucide-react`.
- **Palette:** ink `#0B1728` (+ scale to `#04090f`), gold `#F2B33D` (`#FFC761` bright, `#C98F14` deep, `#FFF4DC` soft), teal `#12B98C`, blue `#2F6FED`, canvas `#F2F4F8`. All 40 CSS variables: `design-tokens.json`.
- **Logo:** `spanhaul-mark.svg` (512 tile), `spanhaul-wordmark.svg`, `spanhaul-lockup.svg`. Geometry is source-of-truth in `resources/js/Components/SpanhaulLogo.jsx`.

## 3. Data formats (verbatim from code)

- **Shipping mark:** `PREFIX(FIRSTNAME-LOCATION-NNN)` — generated on customer creation (`Customer::generateShippingMark`), e.g. `GRS(ADJOA-GHANA-012)`. Prefix = company's warehouse receiver prefix.
- **Customer code:** `C-0001` (zero-padded 4).
- **Internal package ID:** `CGH-YYMMDD-NNN` (e.g. `CGH-260815-007`).
- **Courier tracking numbers:** come from the **supplier/platform**, not us. Format examples seen: `YT893472501CN`, `YT7939342259138`. Tracking page never implies we issue them.
- **Statuses (exact strings → UI labels):** `package_expected` → "Expected", `received_verified_china` → "Received & verified", `loaded_for_shipment` → "Loaded", `departed_china` → "Departed China", `in_transit` → "In transit / shipped", `arrived_ghana` → "Arrived Ghana", `customs_clearance` → "Customs clearance", `ready_for_collection` → "Ready for collection", `delivered` → "Delivered"; exceptions: `unidentified_package`, `discrepancy_reported`, `damaged_package`.
- **Warehouse address block:** Company record fields `warehouse_name / address / city / country / contact_person / phone` — displayed as multi-line block on staff Receive page (see `screenshots/staff-receive-china.jpg`). Demo: "Golden Route China Warehouse, Room 213, Building 8, Baiyun Logistics Park, Guangzhou, Guangdong, China".

## 4. Importer portal logic (from `CustomerPortalController@dashboard`)

- **Active shipments** (`metrics.active`) = every package of that importer whose `current_status` is NOT `delivered`, `collected`, or `cancelled` — so it includes `package_expected` and exception statuses too. Companion metrics: `ready` = `ready_for_collection`; `completed` = `delivered`/`collected`.
- **Register-expected cargo** form on the dashboard creates `package_expected` rows; importer enters courier tracking + description; staff verify physically in China.
- **Update flow:** staff status change → `PackageWorkflowService` writes history + sends WhatsApp with `rendered_message`. Real templates:
  - registered: `Hello {name}, your expected package {tracking} has been registered successfully. We will notify you after physical verification at our China warehouse.`
  - warehouse receipt: `Hello {name}, your package {tracking} was received and verified at our China warehouse on {d M Y}. Recorded weight: {kg} kg. Shipping method: {AIR/SEA}.`
  - generic: `Hello {name}, your package {tracking} status is now {status with spaces}.`
- **Auth:** phone → 6-digit code → 4-digit PIN; one importer can belong to multiple companies.

## 5. B2B content

`/for-shipping-companies`, `/about`, `/pricing` are **live and approved** (see screenshots). Source: `resources/js/Pages/Public/`. Do not rewrite without owner sign-off.

## 6. Tech & integrations

Laravel 12 + Inertia + React (Vite). **No GA4/GTM installed** (checked `app.blade.php`). Contact form posts to `sales_enquiries` table incl. UTM source/medium/campaign/content/term columns; enquiries mail to `info@techengysolutions.com`. Payments via Paystack; WhatsApp Cloud API server-side.

## 7. What is live today

Public marketing site, tracking page, importer portal (phone+PIN), staff portal (packages/shipments/consolidations/schedules/customers/notifications), owner control panel (companies/staff/billing/reports/search/monitoring), WhatsApp notifications, enquiry capture + email. No live shipping companies onboarded yet (demo tenant is fake).
