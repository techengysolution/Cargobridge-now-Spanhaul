> ⚠️ **SUPERSEDED.** Public-site design record from 25 Aug 2026, written under the CargoBridge
> name. See `HANDOVER.md`.

---

# CargoBridge — Public Website Design Handover

**Taken over:** 25 August 2026
**Scope:** every customer-facing surface of the product
**Status:** built, verified, ready to deploy

---

## 1. What I found

The internal portals (staff + owner) already had a real, hand-built design system in
`resources/css/app.css` — navy sidebar, blue accents, dense data tables. It was competent
and consistent.

The public side did not. Three problems:

1. **`resources/js/Pages/Welcome.jsx` was the untouched Laravel starter-kit page.**
   Laravel logo, links to laravel.com/docs, "Vibrant Ecosystem", a `Laravel v12 (PHP v8.4)`
   footer. Worse, **no route rendered it** — every portal domain routes `/` to
   `TrackingController`, `PortalRedirectController` or the legacy redirect. It was dead code
   that would have been embarrassing if anyone had ever wired it up.
2. **The public tracking page *is* the product's front door** (`track.techengysolutions.com/`)
   but was styled as a thin internal utility screen — no brand story, no explanation, no
   reason to trust it.
3. **The customer OTP sign-in** used a plain text input for the six-digit code and had no
   visual link to the WhatsApp message the customer was waiting for.

## 2. Design direction

**Premium logistics brand.** Deep ink navy, the gold already carried by the CargoBridge
mark, teal as the "live/verified" signal. Manrope for display type, Inter for body. The
signature motif is the *route* — an arc from China to Ghana that recurs in the logo, the
hero, the journey rail and the tracking timeline.

Everything is namespaced `cb-` and lives in one new file so it can never collide with the
internal portal styles.

## 3. What changed

| File | Change |
|---|---|
| `resources/css/public-site.css` | **New.** The whole public design system — tokens, chrome, components, responsive rules, reduced-motion and print. |
| `resources/js/Components/PublicSite.jsx` | **New.** Shared header, footer, logo, trust bar, section heads, status/method badges, date formatter. |
| `resources/js/Pages/Welcome.jsx` | **Rewritten.** Stock Laravel scaffold → full marketing site. |
| `resources/js/Pages/Tracking/Show.jsx` | **Rewritten.** Branded tracking homepage + result + not-found. |
| `resources/js/Pages/Customer/Auth/Login.jsx` | **Rewritten.** Split brand panel + phone capture. |
| `resources/js/Pages/Customer/Auth/Verify.jsx` | **Rewritten.** Six-box OTP with paste, auto-advance, backspace. |
| `resources/css/app.css` | Pruned 34 superseded selectors (−12.6 KB, −12.1%). |
| `resources/js/app.jsx` | Imports the new stylesheet after `app.css`. |
| `resources/views/app.blade.php` | Manrope + Inter alongside Figtree, SEO meta, theme colour, CSRF meta. |
| `routes/web.php` | **New route** `GET /about` → `Welcome`, named `marketing.about`. |
| `preview/` + `vite.preview.config.js` | **New.** Browser preview + render check. Not part of any build. |

### Wire compatibility

Not one prop name, route name or field name changed. `Tracking/Show` still receives
`{ query, searched, package }` exactly as `TrackingController@show` sends it; the OTP screens
still `useForm({ phone })` → `customer.request-code` and `useForm({ code })` →
`customer.confirm-code`. **No PHP controller, model, migration or test needed changing.**

### The one behavioural addition

`marketing.about` is additive — it touches no existing route. The marketing page currently
lives at `track.techengysolutions.com/about`. Move it to the apex domain when
`techengysolutions.com` points at this app; the page itself needs no edits.

## 4. How to run it

```bash
npm ci
npm run build      # production bundle → public/build (already rebuilt in this workspace)
npm run check      # 44 render assertions against the real page components
npm run preview    # click through the public site at http://localhost:5173
```

`npm run preview` needs no PHP, no MySQL and no Laravel. It serves the **real** page
components from `resources/js/Pages` inside a genuine Inertia runtime, with mock payloads
shaped to match what the controllers return, and a dev middleware that answers Inertia XHRs
and returns 303s for form posts the way Laravel does. The floating bar at the bottom switches
between all six states (marketing, tracking empty/found/not-found, login, verify).

HMR is off in the preview because it is served through a proxy that does not upgrade the
Vite websocket — reload the page after an edit.

## 5. What was verified

| Check | Result |
|---|---|
| `npm run build` (Vite + Tailwind, all 30 pages) | clean, 5.8s, no warnings |
| `npm run check` — public pages | 36/36 |
| `npm run check` — internal portal regression guard | 8/8 |
| CSS prune safety net | 34 selectors removed, all on the target list; none of the 251 classes JSX still uses were touched |

`npm run check` imports the shipped components — it does not re-implement them. It renders
each page with controller-shaped props and drives the UI: types a phone number and asserts
the submission goes to `customer.request-code` carrying it; types six digits and asserts
`customer.confirm-code` receives `482916`; pastes `"  9-1-8 273  "` into the OTP group and
asserts it lands as `918273`; backspaces and asserts the last digit clears.

### Two things the checks caught

- `.route-city-icon.destination` — removing the dead compound selector would have taken the
  `destination` class with it. Confirmed unused as a className, then listed explicitly.
- `.login-status` — I had it on the removal list, but `resources/js/Pages/Auth/Login.jsx`
  (the staff login, which I did **not** redesign) still uses it. It was pulled off the list
  and a regression assertion was added to prove it still renders.

**Note on the dead-CSS scan:** a naive "is this class string in the JSX" sweep reports 147
unused selectors. That number is wrong — classes like `status-success`, `avatar-blue` and
`metric-green` are built by template literals (`status-${type}`). Only page-scoped selectors
that no interpolation could produce were removed. `preview/prune-public-css.py` re-checks
this on every run.

## 6. Deploying

Frontend-only, so the established pattern applies (HANDOVER.md §6):

1. `npm ci && npm run build`
2. Package `public/build` with `deploy/apply-frontend-update.php`
3. Upload the ZIP to `cargo.techengysolutions.com/public_html`, extract
4. Open `/update-frontend/apply.php` once
5. Hard-refresh (Ctrl+Shift+R) on each portal

`resources/views/app.blade.php` and `routes/web.php` also changed, so those two files must go
up with the build and the Laravel caches in `bootstrap/cache/` cleared.

The Blade shell now requests **Manrope and Inter** from `fonts.bunny.net` in addition to
Figtree. Internal portals keep Figtree; only the public site uses the new faces. If the
server has no outbound font access the pages fall back to the system UI stack and stay
readable.

## 7. Deliberately not done

- **Internal portals were not restyled.** They were already coherent and the request was the
  website. The regression guard exists so the shared-CSS prune can be proven safe.
- **`Customer/Dashboard.jsx` and `CustomerLayout.jsx` keep their existing styling.** They sit
  behind the OTP login and are the natural next step if you want the customer journey
  end-to-end consistent with the new marketing look.
- **No screenshots in this handover.** Use `npm run preview` — it is the real thing.

## 8. Suggested next steps

1. Push this commit to GitHub (the handover notes a deploy key is still needed).
2. Restyle `Customer/Dashboard.jsx` onto the `cb-` system so the post-login experience
   matches the marketing site.
3. Point `techengysolutions.com` at the app and move `marketing.about` to `/`.
4. Replace the placeholder copy in `Welcome.jsx` — the lane transit windows
   (`10–14 days`, `45–60 days`) and the hero stats are realistic placeholders, not measured
   figures. Confirm them with operations before launch.
