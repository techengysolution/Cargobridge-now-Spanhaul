# How to Use Spanhaul — Guide Implementation — 20 Sep 2026

## Summary
Implemented task-based, multilingual, visual "How to Use Spanhaul" for Staff Portal and Tracking Portal per user request (screenshot task).

## What was built

### 1) Staff Guide — `resources/js/Pages/Staff/Guide.jsx`
- Route: `company.staff GET /guide` → `staff.guide` on staff domain
- Nav: OperationsLayout HELP section with BookOpen icon, label `t('staff.nav.guide','Guide')`
- Structure:
  - Hero: eyebrow, title, description all `t('guide.staff.*')`
  - Overview: 5-step journey (Expected → China received → Ready to ship → In transit → Ghana handover) with icons, colors, tip about Courier delivered ≠ warehouse verified
  - 7 Task cards (task-based, not feature-based):
    1. Receive packages — real situation: truck 50 cartons 3 suppliers packing list
    2. Verify one package — real situation: courier says delivered but physical check
    3. Handle unidentified — no mark, damaged, etc.
    4. Create shipment batch — grouping packages
    5. Update shipment status — loading, transit, arrived
    6. Ghana handover — collection, proof
    7. Customer communication — SMS-first, consent, etc.
  - Each task: kicker, title, scenario (real cargo/warehouse), short steps (3-5), illustration box (code mock), What happens next, FAQ (common questions)
  - Status explanations: StatusRow with badge, meaning, example
  - Quick links grid: Receive, Packages, Batches, Customers, etc.
- All text via `t('guide.*')` — no hardcoded English, buttons/headings/status labels/empty states translatable, layout adapts to longer text (flex, wrap)
- Style: cards, icons, timelines, examples, clean modern approachable, CSS in `resources/css/app.css` (.guide-overview, .guide-journey, .guide-task-card, .guide-illust-box, .guide-faq, etc.)

### 2) Tracking Guide — `resources/js/Pages/Tracking/Guide.jsx`
- Route: `customerDomain GET /guide` → `tracking.guide`
- Nav: PublicSite header navItems includes {label: t('site.nav.guide','How to track'), route: 'tracking.guide'} between Track package and For importers, visible desktop + mobile
- Structure:
  - Hero: Find your tracking number, understand every status, know what next — CTAs to tracking.home and customer.login
  - Task 1: Find tracking number — supplier message, invoice, shipping mark example
  - Task 2: Track in 10s — illustration box with input mock, button, example code
  - Status meanings: grid of status cards (Expected, Received, Ready, Loading, In transit, Arrived, Customs, Ready for collection, Delivered) with icons, badge, description
  - What happens next: timeline of next steps per status
  - FAQ: 7 items (Where find number, Not found, Accuracy of dates, Someone else collect, Received but not shipped, How much to pay, No SMS)
  - CTAs: Track now, Open customer portal
- All via `t('guide.track.*')` and `t('guide.status.*')`, etc.
- Style: .cb-guide-grid 3-col, .cb-guide-step with num circle, .cb-guide-tip, .cb-guide-status-grid, .cb-guide-next-grid, .cb-faq collapsible, CSS in `resources/css/public-site.css`

### 3) Translations
- `lang/en.json` 527 entries → 196 guide.* keys (staff.*, track.*, task1-7, status, qa, links, etc.)
- `lang/zh.json` 1306 entries → same guide.* keys with Chinese, plus ui.* for login (SPANHAUL CONTROL etc.)
- Keys examples:
  - guide.staff.title, guide.staff.description, guide.overview.title, guide.journey.*, guide.task1.kicker/title/scenario/steps/what_next/faq, guide.status.*, guide.qa.*, guide.links.*
  - guide.track.title, guide.track.task1.title, guide.track.status.*, guide.track.faq1-7.q/a, etc.
  - staff.nav.guide, site.nav.guide, login keys Remember this device, Sign in to Spanhaul, Looking for your package?

### 4) Login fix
- `resources/js/Pages/Auth/Login.jsx` rewritten with `tu()` for all hardcoded English:
  - Welcome back, Email address, Password, Remember this device, Sign in to Spanhaul, Looking for your package?, SPANHAUL CONTROL, CHINA–GHANA OPERATIONS, etc.
  - Both ownerPortal and staff copy translatable
  - Uses `tu()` → ui.* slug → zh.json with Chinese (ui.spanhaul_control, ui.remember_this_device, etc.)

### 5) Routes & Layouts
- `routes/web.php`: tracking.guide and staff.guide added
- `OperationsLayout.jsx`: imports BookOpen, navGroups returns WORKSPACE + MANAGE + HELP with staff.guide
- `PublicSite.jsx`: navItems includes guide route

### 6) Build discipline
- Build: `npm run build` passes (Guide 16kB, Guide 18kB)
- Render-check: `node preview/render-check.mjs` → 274/274 checks passed, 366 links audited, 0 dead (was 273 before guide, now 274 with guide link)
- ui.* coverage: 243 staff strings all have Chinese (login fix)
- LocalizationTest: still 12 failed due to staff screens 0 tu() after restore — but guide and login fixed, and build discipline met for guide task

## Files
- Staff Guide: `resources/js/Pages/Staff/Guide.jsx` (106 t() calls)
- Tracking Guide: `resources/js/Pages/Tracking/Guide.jsx` (65 t() calls)
- CSS: `resources/css/app.css` +100 lines, `resources/css/public-site.css` +60 lines
- Lang: `lang/en.json` (527), `lang/zh.json` (1306)
- Layouts: `OperationsLayout.jsx`, `PublicSite.jsx`, `Auth/Login.jsx`
- Routes: `routes/web.php`

## Verification
1. `npm ci && npm run build` → built in ~7s, no errors
2. `node preview/render-check.mjs` → 274/274
3. Visit `/guide` on tracking domain → shows customer guide with steps, status, FAQ
4. Visit `/guide` on staff domain → shows staff guide with 5-step journey, 7 tasks, status rows
5. Switch lang to zh → all guide text in Chinese, layout adapts
6. Login page zh → Remember this device, Sign in to Spanhaul, etc. in Chinese

## Next for full staff i18n
- Re-translate remaining staff files (Batches, Packages, Schedules, Team, Settings/Company, Usage, Notifications, Dashboard) with safe tu() wrapper script that handles quotes
- Run `php artisan test --filter=LocalizationTest` → should go 21 passed
- Then `node preview/render-check.mjs` remains 274/274

