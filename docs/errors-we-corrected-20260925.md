# Runbook for a new developer — the mistakes this platform has already made

**Read this with `docs/AI-DEVELOPER-WORKFLOW.md`.** That file tells you how work gets done here. This
one is the evidence file behind it: every entry is something that actually went wrong on Spanhaul,
what it looked like from the outside, what was really happening, what we changed, and what now stops
it coming back.

The owner asked for exactly this: *"be documenting things, even things we've done in the past, the
errors we had to correct, so that any other developer can take it up from anywhere."*

Last updated: 2026-09-25.

---

## How to use this file

- **Before you change anything**, skim the headings. Two entries are about work you are about to do
  (styling an existing class; extracting a component out of a page).
- **When something is wrong and nobody knows why**, search here first. Most of what has gone wrong
  on this platform was not a logic bug. It was a stale build, a leftover file, an old CSS block, or
  a value that was rendered but never substituted.
- **When you fix something new**, add an entry. Format below, at the bottom.

Each entry: what a person saw → what was actually happening → the change → the proof → the guard.

---

## 1. "The SMS takes about 17 seconds"

**Seen:** the owner tapped through statuses on a package and the importer's phone sat quiet, then
buzzed long after he had moved on. His words: *"when the status of a package changes, the sms
notification should be instant."*

**Actually happening:** notifications were queued and nothing sent them promptly. Production has
`QUEUE_CONNECTION=database` and **no queue worker running**, so a queued SMS waited for the next
`spanhaul:monitor` pass — that is the 17 seconds. The test suite could never have caught it: tests
run with `QUEUE_CONNECTION=sync`, which sends inline and hides the delay completely.

**Change:** `NotificationDelivery` now sends immediately after the response is flushed and after the
transaction commits, with `INSTANT_LIMIT = 20` checked *after* queueing and failures left queued for
the monitor.

**Proof:** the same measurement the owner made, run as a probe — 9 SMS in 30 days before: fastest
1 s, **median 17 s**, slowest 60 s, 5 over 5 s.

**Guard:** `tests/Feature/InstantNotificationTest.php`, plus
`deploy/probes/notification-lag.php` which re-measures the real table whenever anyone doubts it.

**Trap worth remembering:** *a green suite with `sync` queues proves nothing about production.*

---

## 2. English viewers saw `:value1` instead of the number

**Seen:** not by the owner — found while building search. The importer portal rendered sentences like
"Register :query" and ":charge_breakdown_cbm" on screen.

**Actually happening:** `tu(text, params)` — the translate-or-fallback helper — looked up the Chinese
dictionary, and when there was no entry it returned the English text **immediately, before
substituting parameters**. English has no `ui.*` dictionary entries by design (the English copy *is*
the key, written inline in the component), so a miss is the *normal* path for an English viewer. 142
call sites pass parameters. Every one of them was showing placeholders.

**Change:** substitution now runs on whichever string wins, dictionary value or inline English, in
both `tu()` and `t()`. `resources/js/Hooks/useI18n.js`.

**Proof:** `node preview/render-check.mjs` renders the public pages in `en` and `zh` and now asserts
that a parameterised string contains the value — 290 checks, in both locales.

**Guard:** that assertion, in the render harness, for both locales.

---

## 3. A crash only a customer with five photos would ever see

**Seen:** nothing, for days. Then a code guard flagged it.

**Actually happening:** `CustomerPackageRow.jsx` had been lifted out of
`Pages/Customer/Dashboard.jsx` into a component. The extraction left `onClick={() =>
setPhotoView(...)}` in the "+2 more photos" branch — `setPhotoView` is the *page's* state setter and
does not exist inside the component. It fires only when a carton has **more than four** warehouse
photos, which is why the two-photo test row never touched it and why it would have appeared first in
production, as a dead button, on a customer with a big carton.

This was the second time: the first extraction left an undefined `setOpenPhotos` and every row
crashed on load. That one was caught immediately, by luck.

**Change:** the row asks the parent instead — `onOpenPhoto(pkg.photos[4], pkg)` — and owns no state.

**Guard:** `tools/guards/extracted-components.mjs`, run by `deploy/guardrails/`. It fails if any file
under `resources/js/Components/` calls a `setXxx()` it does not declare or import. It caught the
second half of this bug within a minute of being written.

**Trap worth remembering:** *measurement harnesses only cover the cases they contain. A branch that
only runs for five photos needs a five-photo row.* The density harness now has one (six photos).

---

## 4. "The card is big, so you can't see many tracking numbers on one screen"

**Seen:** the owner: *"the card that carries each package and it details on the importer portal is
big and so more package tracking numbers cannot be seen on a single screen."*

**Actually happening:** three separate things, all found by measurement rather than opinion:

1. CSS from an earlier era restyled the same class names. `@media (max-width: 440px)` set
   `.customer-package-row > div:last-child { width: 100% }`, written when the action buttons were the
   row's last child. After the row was compacted, the last child was the actions cluster, so the rule
   squeezed the tracking-number column to **zero width** — one row measured **707px** because every
   character wrapped onto its own line.
2. The **status badge could never share a line with a 13-digit number** on a phone. A 390px screen
   gives the row 226px of usable width; the number takes about 120 and "RECEIVED & VERIFIED" about
   140. So the badge wrapped, and every row paid a second line for it.
3. The warehouse photo strip was printed into every card.

**Change:** the number gets the first line to itself; the status badge and the shipment sit on their
own lines; photos move behind a tap; the legacy rules were rewritten to match the class they are
about (`.customer-package-actions`, not `div:last-child`).

**Proof:** `preview/package-density/` renders the real component with the real stylesheet at 390×720
and measures. Same rows, same content: **278px → 85px**, and **2 packages visible → 7 of 7**.

**Guard:** that harness, and its assertion on median row height and on how many packages fit.

**Trap worth remembering:** *before inserting anything into a long-standing stylesheet, grep it for
the class.* `customer-package-row` was being styled by three different blocks written in three
different eras.

---

## 5. The test bed was quietly lying about the test count

**Seen:** every "suite is green" number we quoted to the owner for weeks read
"570 passed / 7,891 assertions".

**Actually happening:** `tests/Feature/ProbeClaimAuthTest.php` — a debugging probe written on the
server during the claim-flow work, which printed to STDERR and asserted almost nothing. The bed is
updated by **extracting a tarball over it and never deleting anything**, so a file removed from the
repo lives on there for ever. The real number is **569 passed / 7,889 assertions**.

**Change:** the probe was deleted from the bed.

**Guard:** `deploy/guardrails/05-stale-test-bed.sh` lists every test file on the bed that is not in
this repo; `03-debug-residue.sh` refuses probe files, `fwrite(STDERR`, `var_dump`, `dd(` and
`console.log(` in the app. (It found a live `console.log` in the receiving page's label-photo upload
the first time it ran.)

**Trap worth remembering:** *a test bed that only adds files will eventually report on code that no
longer exists.*

---

## 6. Traps that bit us and are still worth knowing

Short list; details in the workflow document's §8.

| Trap | What it looks like | What to do |
|---|---|---|
| **Stale build** | The repo has your change; the browser does not | Assets are committed in `public/build`. `npm run build` before every commit. `deploy/guardrails/01-build-freshness.sh` fails if you forget. |
| **`git add -A`** | 300–400 `D public/build/...` entries appear after a workspace snapshot | An artefact, not a decision. Stage explicit paths. `06-no-absolute-staging.sh` refuses a commit that deletes built assets. |
| **Inertia `<Link>` in a headless harness** | The page renders nothing and the only clue is a console error | Serve the harness over real HTTP; `setContent`/`about:blank` has no base URL. `preview/package-density/check.mjs` does it correctly. |
| **A missing global in a harness** | `route is not defined`, `showCompany is not defined` | The app provides Ziggy's `route()` and passes props; a harness must stub the one and pass the other. The density harness now reports the page's own error instead of a 10-second timeout. |
| **Snapshot resets** | Keys, git identity, remote, `node_modules`, Chrome's system libraries | `tools/session-start.sh`, then `npm ci`, then reinstall the Chrome libraries if you are running a browser harness. |
| **`QUEUE_CONNECTION=sync` in tests** | Green locally, 60-second lag in production | Measure the real thing (entry 1). |
| **ICUMS has no API** | You will look for one; there is none | Declaration tracking is a form POST returning HTML. See `docs/icums-integration-20260925.md`. |

---

## 7. Two questions a new developer will be asked

**"Can an importer edit a package?"** Yes, but only the ones they registered themselves, and only
while the package is still `package_expected` (they registered it, the China warehouse has not
scanned it yet). On a phone the control is the small **Editable** chip in the row; on a wide screen it
is the pencil button. It exists so a mistyped tracking number can be corrected by the person who
typed it, instead of becoming an "unidentified carton" that a warehouse clerk has to match by hand.
It is deliberate behaviour with a test, not a leak. Once the carton is scanned, the row is no longer
editable by the importer.

**"What am I allowed to change?"** See `docs/authority-matrix.md` — who can do what in each portal
(owner, office, warehouse, importer) and the short list of things nobody may do without the owner.

---

## 8. Adding an entry

Copy this shape; keep it honest and keep the numbers:

```markdown
## N. <What a person saw, in their words if possible>

**Seen:** who noticed, and what it looked like.
**Actually happening:** the mechanism, not the symptom. What would have to be true for this to happen?
**Change:** the smallest change that fixed it; file names.
**Proof:** the command and its output.
**Guard:** whatever now fails if this comes back.
**Trap worth remembering:** one line, for someone who reads only this line.
```

A fix without a guard is a fix that will be undone by someone in a hurry. If you cannot write a
guard, say so here in plain words — an honest "this can only be caught by looking" beats a check that
pretends to cover it.
