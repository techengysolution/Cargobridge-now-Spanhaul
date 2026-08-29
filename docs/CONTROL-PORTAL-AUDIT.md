# Control Portal — what's wrong and what's missing

> ✅ **ADDRESSED — 29 August 2026.** Every item in Parts 1, 2 and 3 below has been fixed, and
> Batch 4 (test coverage) is in place. This document is kept as the record of what was wrong and
> why. Verification after the fixes: `php artisan test` → **163 passed (1070 assertions)**;
> `node preview/render-check.mjs` → **138/138 checks, 152 links, 0 dead** (the checker now covers
> the control portal, which is how the defects below escaped in the first place).
>
> One item was **removed rather than wired up**: the notification bell. There is no notification
> feed in the product, so a bell would have been a second dead control. The checker now asserts it
> stays gone.


**Portal:** `https://control.techengysolutions.com` — the owner (Techengy) control panel
**Audited:** 29 August 2026, against commit `4aa9160`
**Baseline:** `php artisan test` → 125 passed (631 assertions) · `node preview/render-check.mjs` → 73/73, 152 links, 0 dead

> **Important caveat about that green result:** the link checker only scans **public** pages
> (marketing, tracking, sign-in, privacy, terms). It does **not** scan the control portal, and it
> can only find broken `href` links — it cannot find a button that isn't wired to anything. Every
> problem in Part 1 below is invisible to that checker. That is why the portal can pass all tests
> and still feel broken.

---

## Part 1 — Things that are on screen but do nothing

These are the "dead links" you said you don't want. All confirmed by reading the code.

| # | What you see | Where | Why it's dead |
|---|---|---|---|
| 1 | Sidebar items **All staff**, **All shipments**, **Reports** | `resources/js/Layouts/OwnerLayout.jsx` line 15 | They are plain `<span>` elements with class `owner-nav-static` — not links at all. No pages exist for them. |
| 2 | Top search bar **"Search companies, staff, customers or packages"** with a ⌘K badge | `OwnerLayout.jsx` line 15 | The `<input>` has no submit handler and no keyboard shortcut listener. Typing does nothing. |
| 3 | Bell icon (notifications) | `OwnerLayout.jsx` line 15 | A `<button>` with no `onClick`. |
| 4 | **Filters** button on the Shipping companies page | `resources/js/Pages/Owner/Companies/Index.jsx` | A `<button>` with no `onClick`. There is no filter UI behind it. |
| 5 | Companies beyond the first 20 | `OwnerCompanyController::index` uses `paginate(20)`, but `Index.jsx` never renders `companies.links` | There are no page-2 controls. Company #21 is unreachable. |
| 6 | **"Operational — All core services available"** health panel | `Owner/Dashboard.jsx` line 7 | Hardcoded text. It says everything is fine even if WhatsApp is paused or the database is down. |

## Part 2 — Capabilities that are simply missing

### 2.1 You cannot edit a company after creating it
`OwnerCompanyController` has only four methods: `index`, `store`, `show`, `toggle`. Confirmed against
the route list in `routes/web.php` (lines 67–70). There is **no update route and no edit screen**.

So today you cannot change a company's: name, contact person, contact email, contact phone, support
email/phone, plan, or staff limit. The only thing you can do after creation is suspend or reactivate.
A typo in a company's email is permanent unless someone edits the database by hand.

### 2.2 There is no billing or subscription tracking at all
I searched the whole codebase for billing, subscription, invoice, renewal and currency — **zero hits**.
The `companies` table stores a `plan` name (`pilot`, `starter`, `growth`, `enterprise`) and nothing else.

Your business plan prices these at GH₵300–450 / GH₵800–1,200 / GH₵2,000+. Right now the control portal
has no way to record an amount, a billing date, a renewal date, a payment received, or an overdue
account. You would be running subscription billing from memory or a spreadsheet.

### 2.3 The owner can't see company branding
Companies can upload a logo and brand colour (`brand_color`, `logo_data`, added in migration
`2026_08_27_000100_add_company_branding.php`). Those are used on the customer-facing pages. I checked
`resources/js/Pages/Owner/` and `app/Http/Controllers/Owner/` — **neither field appears anywhere**.
The control portal shows every company as the same generic two-letter coloured square, so you can't
see at a glance which logo each company actually published to its importers.

### 2.4 Staff and customer lists are silently truncated
`OwnerCompanyController::show` loads `users` with `limit(20)` and `customers` with `limit(12)`, and
`recentPackages` with `limit(10)`. There is no "show all" and no page 2. A company with 25 staff will
look like it has 20, with no indication anything is hidden.

### 2.5 Password rules are inconsistent
- Creating a staff account requires **12** characters (`OwnerStaffController::store`)
- Resetting a password requires only **8** (`OwnerStaffController::resetPassword`)

So the owner can reset someone to a password that would have been rejected at creation. The reset
modal even labels it "New password (min 8)".

### 2.6 No activity record
Nothing records who created a company, who suspended it, who reset a password, or who previewed a
customer's account. Preview-as-customer is a powerful support feature (`SupportAccessController`),
but it leaves no trace. For a system you'll be giving paying companies access to, you'll want this.

### 2.7 No platform search
Related to item 2 in Part 1: when a company phones you with a tracking number, there's currently no
way to find it across all companies from the control portal. You'd have to guess the company first.

## Part 3 — Branding left over from CargoBridge

| Where | What it says | Visible to whom |
|---|---|---|
| `resources/js/Layouts/OwnerLayout.jsx` line 15 | Sidebar heading **"CARGOBRIDGE CONTROL"** | You, every time you open the control portal |
| `app/Http/Requests/Auth/LoginRequest.php` line 57 | "Contact your **CargoBridge** administrator." | A staff member whose account was disabled |
| `app/Http/Controllers/CustomerPortalController.php` line 108 | "Your **CargoBridge** login code is…" | The customer-facing preview of the OTP message |
| `app/Console/Commands/*.php` | Commands named `cargobridge:apply-update`, `cargobridge:create-admin`, `cargobridge:loading-reminders` | Internal only — but **note:** renaming these breaks any cron job already configured with the old name, so rename carefully |
| `resources/js/Components/PublicSite.jsx` | Component named `CargobridgeLogo` | Internal only, invisible to users |
| `WHATSAPP_TEMPLATE_LOGIN_CODE = cargobridge_login_code` | Meta template name | **Do not rename** — the template is registered with Meta under this exact name |

## Part 4 — Documentation problems found while auditing

- `README.md` links to `DEPLOYMENT-INTERSERVER.md`, which **does not exist** in the repo.
- `HANDOVER.md` links to `PRODUCT-AND-DEVELOPER-HANDOVER.md` with the wrong path — the real file is
  `docs/PRODUCT-AND-DEVELOPER-HANDOVER.md`.
- Every handover document was still titled **CargoBridge** and said the app was live at
  `cargo.techengysolutions.com`. Those are now wrong.

## Suggested order of work

**Batch 1 — remove the dead things (small, safe, no database changes)**
1. Build the three missing pages: All staff, All shipments, Reports — or remove the three sidebar
   items until they exist. *(Removing is honest; building is better.)*
2. Make the global search work: type a tracking number, customer name or company → results.
3. Wire up or remove the Filters button, the bell, and the hardcoded health panel.
4. Add pagination controls to the companies list.
5. Fix the CargoBridge strings in Parts 3 (excluding the Meta template name and, for now, the cron
   command names).
6. Make the password rule 12 everywhere.

**Batch 2 — make company management actually usable**
7. Company edit screen (name, contacts, plan, staff limit).
8. Show each company's real logo and brand colour.
9. Full staff/customer/package lists instead of truncated ones.

**Batch 3 — the business side**
10. Subscription and billing: amount, billing date, renewal date, paid/overdue, simple invoice history.
11. Activity log (who did what, when).

**Batch 4 — extend the test safety net**
12. Add control-portal pages to the link checker so dead controls get caught automatically next time.
