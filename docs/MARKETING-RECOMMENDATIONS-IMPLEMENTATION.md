# Marketing recommendations — implementation record

**Reviewed:** 2 September 2026  
**Source handoff:** `site-audit-recommendations.md` and `developer-ready-snippets.html`

## Approach

The handoff was reconciled against the current React/Inertia/Laravel application rather than copied as standalone HTML. Recommendations that were already present were retained. Genuine gaps were implemented without weakening importer privacy, shipping-company isolation, launch controls, or the existing database-backed sales workflow.

## Implemented or strengthened

### Audience split and conversion path

- Added a prominent shipping-company banner above the public tracking search, with a measured link to the focused operations page.
- Refined shared navigation around four clear routes: Track package, For importers, Shipping companies, and Pricing.
- Reframed the sales conversion as a 30-minute China–Ghana freight workflow review.
- Added explicit three-step next actions on the contact page and a clear post-submission expectation.
- Added a mobile sticky workflow-review CTA to buyer pages, but not over the contact form.
- Added first-time importer guidance without exposing a staff-portal path on the customer tracking page.

### First-touch attribution

- Preserves `utm_source`, `utm_medium`, `utm_campaign`, and `utm_content` for the current browser tab.
- Records a privacy-minimised first landing path and an external referrer when present.
- Prevents later internal CTA tags from overwriting an earlier campaign source.
- Stores all six values with the database-backed sales enquiry.
- Makes source and detailed attribution available in the authorised platform-owner sales inbox.
- Discloses the browser-session and form-submission behaviour in the privacy notice.

### Buyer proof and trust presentation

- Added a five-stage expected-package-to-Ghana-handover workflow.
- Retained four role-specific views and added a practical five-item pre-arrival checklist.
- Replaced the two-column rollout summary with three distinct states: Available now, Controlled activation, and Coming soon.
- Added public/importer/company privacy-layer visuals on the About page.
- Kept tailored pricing with no unsupported headline fee or consumer freight quote.
- Made Techengy Solutions and Accra, Ghana more explicit in the shared footer.

### Mobile, accessibility, and search foundations

- Added a keyboard skip link and stable `main` targets on public pages.
- Added desktop-only tracking-field focus; mobile browsers do not receive forced keyboard focus.
- Retained labelled form controls and added invalid-state cues, first-error focus, success focus, and a status announcement.
- Increased resilience of the shared mobile header breakpoint and maintained large CTA targets.
- Added a branded 1200×630 Open Graph image, favicon, 32px icon, and Apple touch icon.
- Added route-aware, server-rendered titles, descriptions, canonical URLs, large-image social metadata and structured data so crawlers do not depend on client-side JavaScript.
- Added `noindex` treatment to non-public portal pages and expanded `robots.txt` exclusions for private paths.

## Already present and retained

- Shared public header/footer and responsive mobile navigation.
- Focused shipping-company, pricing, contact, privacy, and terms pages.
- Database-backed demo/quote requests, rate limiting, honeypot, consent, retention, and owner inbox.
- Role-based buyer content, company isolation wording, public tracking error states, sitemap, canonical links, descriptions, structured data, and tailored quote language.
- Truthful Paystack and WhatsApp rollout guardrails.

## Deliberately not activated

- **Analytics, GTM, Meta Pixel, and retargeting:** no external tracking was added. Activation requires separate Techengy privacy approval, a named owner, data minimisation, consent decisions where applicable, and production validation.
- **Resource hub / ten SEO articles:** not fabricated without keyword-demand validation and editorial ownership. The proposed titles remain a content backlog, not a technical launch blocker.
- **Live chat or always-on WhatsApp sales promises:** not added without a monitored response process.
- **Public prices, transit guarantees, testimonials, customer logos/data, or unsupported integration claims:** not added.
- **Physical-device acceptance:** remains a real-device task and is not represented as complete by automated responsive checks.

## Verification

- Production frontend build: passed.
- Public/interface render audit: **220/220 checks passed; 290 links audited; 0 dead**.
- PHP application suite: **259 tests passed; 1,949 assertions**.
- Pint on all changed PHP files: passed.
- Final deployment and production verification are recorded in the release history/commit associated with this document.
