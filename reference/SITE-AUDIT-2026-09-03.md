# Spanhaul full-site audit — 2026-09-03

Method: 21 headless probes (7 public URLs × 1920/768/390) against live `track.techengysolutions.com` + HTTP/SEO probes + source review. Evidence screenshots in `reference/audit/`. Items marked **FIXED** were implemented and shipped with this audit; **RECOMMEND** = needs a decision or external input.

## What's already strong (verified, no action)
- No horizontal overflow at any viewport; single `h1` per page; no missing `alt`; zero console errors; no 4xx/5xx on public pages.
- Full SEO layer: per-page titles/descriptions, canonical, OG + Twitter cards with real 1200×630 `spanhaul-og.png` (200), JSON-LD SoftwareApplication, robots.txt, 7-URL sitemap.xml, `noindex` fallback on non-marketing routes.
- Hashed assets cached 7 days; HTML `no-cache`; theme-color, favicons incl. apple-touch-icon.
- Skip-link present; focus-visible styles on public site; 44px burger; `prefers-reduced-motion`… was missing (now FIXED).

## FIXED in this push
1. **Security headers (was: none).** New `AddSecurityHeaders` middleware (global): HSTS 1y inclSubDomains on HTTPS, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), geolocation=(), microphone=(), payment=()`. No CSP on purpose — Vite/Inertia inline boot scripts would break; add later with nonces if desired.
2. **Branded 404.** Old response was bare Laravel "Not Found". New `resources/views/errors/404.blade.php` with brand mark, copy and CTA back to the public site; self-contained (works if assets fail).
3. **Self-hosted fonts.** Removed render-blocking Google Fonts request (2 extra origins + blocking CSS); now `/fonts/Inter-var.woff2` (48 KB) + `/fonts/SpaceGrotesk-var.woff2` (22 KB), variable weights, `font-display: swap`, served from our own cache-controlled origin.
4. **Keyboard focus in portals.** `app.css` had no focus-visible styles (dead `portals.css` did). Added visible 3px focus rings across `.app-shell`, `.customer-portal`, `.customer-auth-page`.
5. **Reduced motion.** `prefers-reduced-motion: reduce` now disables animations/transitions on public site and portals.
6. **Mobile tap targets.** Inline text links in public copy get ≥44px touch height ≤680px (negative-margin trick, no layout shift); skip link ≥44px on focus.
7. **Dead CSS deleted.** `portals.css`, `product.css`, `production.css` were imported nowhere (all their selectors duplicated in `app.css`); removed to prevent future "fixes" to dead files.
8. **GA4-ready analytics (dormant).** `GA_MEASUREMENT_ID` env now switches on gtag.js; `window.dataLayer` + `spanhaulTrack()` always exist and four events are pushed from real handlers: `track_search`, `contact_enquiry_submitted`, `register_expected_package`, `bill_pay_clicked`. Nothing loads third-party code until the owner supplies an ID.
9. **Per-page OG images.** `/pricing` and `/for-shipping-companies` now ship dedicated 1200×630 brand cards (`og-pricing.png`, `og-companies.png`); OG base URL is config-driven instead of hardcoded.

## RECOMMEND (needs owner decision / external input)
1. **Analytics.** Scaffolding is in (see FIXED #8) — activating only needs `GA_MEASUREMENT_ID=G-xxxx` in `.env` + `config:cache`. No code change left.
2. **cargo → spanhaul → track double hop.** `cargo.` 301s to `spanhaul.` which 302s public paths to `track.`. Point the cargo 301 straight at `track.` (DirectAdmin or redirect map) to drop one hop.
3. **Testimonials / social proof.** No customer quotes, logos or case numbers on marketing pages. B2B buyers expect proof; collect 2–3 shipping-company quotes at onboarding.
4. **Blog / SEO articles.** None. Designer's planned SEO articles need a `/insights` route + sitemap entries + article JSON-LD.
5. **Staging tenant.** None exists; interactive QA happens against local demo only. Offer a `staging.` subdomain with seeded fake company when ready ("create staging").
6. **Pricing page** has no self-serve numbers (by design — "tailored pricing"); consider an anchor range ("typical rollouts start from…") to reduce enquiry friction. Decision item.
7. **OG image per page type** — single generic OG image everywhere; consider per-page variants for /pricing and /for-shipping-companies later. Low priority.
8. **WhatsApp go-live + Paystack per-company rollouts** are product-side, tracked elsewhere; banners already set expectations honestly.

## Not problems (checked, dismissed)
- Login/verify/set-pin correctly `noindex`; robots.txt blocks them too.
- 404 status code correct on unknown paths (page now branded).
- Portal session cookies HttpOnly+SameSite; CSRF except only the two webhook routes.
