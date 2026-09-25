# Decision records

A decision record answers one question a year from now: **"why is it like this?"**

Not what the code does — the code says that. Why this shape and not the obvious alternative, who
asked for it, what it cost, and what would have to change for the decision to be wrong.

Write one when you:

- choose between two things that both work (send immediately vs. queue; one page vs. two);
- deliberately do **less** than asked (and the reason is not obvious in the code);
- say no to a request;
- accept a known limitation.

You do not need one for a bug fix, a copy change, or anything the workflow document already settles.

**Where they live:** `docs/decisions/YYYY-MM-DD-<short-slug>.md`, one file each. Never rewrite an old
one — supersede it, and link both ways. The value is in the history, not in the tidy current state.

---

## The template

```markdown
# <Decision, as a sentence>

- **Date:** YYYY-MM-DD
- **Decided by:** owner / developer / both
- **Status:** accepted | superseded by <file> | reversed
- **Affects:** files, portals, or workflows

## The problem

What was wrong, in the words of whoever experienced it, plus the measurement if there is one.

## What we chose

The decision, stated so plainly that someone can act on it without reading further.

## What we rejected, and why

| Option | Why not |
|---|---|
| | |

## What it costs

The honest downsides, limits, and the thing that will annoy someone later.

## How we will know if this was wrong

The observable signal that means "reopen this", not a feeling.

## Evidence

Commands run, files changed, tests added, probe output.
```

---

## Worked example — "the SMS sends instantly, without a queue worker"

Two real records follow from decisions that were actually made on this platform. They are here as
models, not as filler.

---

# Send the SMS immediately instead of waiting for the queue

- **Date:** 2026-09-25
- **Decided by:** owner (asked), developer (shaped)
- **Status:** accepted
- **Affects:** `app/Services/NotificationDelivery.php`, `app/Services/PackageWorkflowService.php`,
  `app/Services/CustomerNotificationService.php`, the `packages` status flow

## The problem

The owner, having watched a package move through the warehouse screen: *"When the status of a package
changes, the sms notification should be instant."*

The measurement agreed with him. Over the previous 30 days, 9 SMS: fastest 1 second, **median 17
seconds**, slowest 60, five of them slower than 5 seconds.

The cause was not the SMS provider. Notifications were dispatched onto Laravel's queue, and the
production `QUEUE_CONNECTION=database` queue has no worker process. Nothing was consuming it except
the monitor's periodic pass, so "send" meant "send within a minute, when something else runs".

## What we chose

After a package's status changes, the notification is queued **and** then sent inline, after the
response has been flushed to the user and after the transaction has committed. A hard cap —
`INSTANT_LIMIT = 20` per pass — is applied **after** queueing, so a packing list with 400 packages
cannot occupy a worker: the first 20 go now, the rest stay queued and go out on the next pass exactly
as before. A failed immediate send is left queued rather than marked failed, so it retries.

## What we rejected, and why

| Option | Why not |
|---|---|
| Run a queue worker (`queue:work` under supervisor) | The correct long-term answer, and a new always-on process to monitor on a server we keep deliberately simple. Bigger change than the problem justified that day; still available later. |
| Send inline for every notification, no cap | One packing list of 400 packages would hold a web request (and a worker) for minutes. Correctness of the cap matters more than uniformity. |
| Send only inline, never queue | Nothing would survive a crash mid-send. The queue is the safety net; the inline send is the speed. |
| Reduce the monitor interval to 1 second | Turns a content problem into a cron problem, and still leaves up to a second of lag with more load. |

## What it costs

- Every status change now does network I/O after the response. Bounded by `INSTANT_LIMIT`, but it is
  real work in a request that used to end immediately.
- The "did the SMS actually go" story has two paths (immediate, queued) instead of one. Anything that
  reports on notifications has to understand both.
- `INSTANT_LIMIT` is a number someone will eventually want to change. It is a constant at the top of
  one file, with a comment saying why.

## How we will know if this was wrong

- The probe `deploy/probes/notification-lag.php` reports a median lag over 5 seconds again.
- Arkesel rejects sends by the hundred (rate limiting) — errors `1007/1008` mean balance, anything
  else cluster-shaped means we are too fast for the account.
- The receiving desk reports the screen feeling slow when a packing list is confirmed.

## Evidence

- Baseline and after: 9 SMS in 30 days, median 17 s → immediate on the same probe.
- `tests/Feature/InstantNotificationTest.php` — including the cap being checked after dispatch, and
  the pilot gate reading `activated_at ?? created_at` (a trap found by the test failing).
- Deployed as `e374e23b` on 2026-09-25 15:24:49; `node deploy/verify-live.mjs` all green;
  `spanhaul:monitor` reporting every check OK.
- Full narrative: `docs/errors-we-corrected-20260925.md` entry 1.

---

# The importer may edit only the packages they registered, and only while unscanned

- **Date:** 2026-09-25 (confirmed; behaviour shipped earlier)
- **Decided by:** owner (asked whether it is right), developer (confirms it is deliberate)
- **Status:** accepted
- **Affects:** importer portal — `resources/js/Components/CustomerPackageRow.jsx`,
  `Pages/Customer/Dashboard.jsx`, the `package_expected` status

## The problem

The owner, reading the importer portal: *"one, I thought an importer was able to edit the package,
isn't it?"* A fair question — an editing control is either a feature or a hole, and the answer has to
be written down somewhere.

## What we chose

Keep it, narrowly. An importer may edit the packages **they** registered, and **only** while the
status is `package_expected` — registered, not yet scanned at the China warehouse. The card shows an
**Editable** chip. Once the carton is scanned, the row is no longer editable by the importer and the
control disappears on its own, because the status has changed.

## What we rejected, and why

| Option | Why not |
|---|---|
| No editing at all | A mistyped tracking number then becomes an "unidentified carton" that a warehouse clerk must match by hand — the exact cost the claim flow exists to avoid. |
| Full editing, always | The importer would be able to change the record after the warehouse has weighed and photographed the carton. The scan is the point where the physical object and the record must agree. |
| Editing by asking staff | Slower for a typo, and the warehouse desk is the busiest screen in the system. |

## What it costs

- Two controls for one action (phone chip, desktop pencil), which is one more thing to keep working.
- Support conversations of the shape "why can't I edit it any more?" — the answer is the status.

## How we will know if this was wrong

- Warehouse staff reporting that weights or quantities come back different from what was scanned.
- An audit trail in the package history showing edits long after a scan.

## Evidence

- The control is gated on `current_status === 'package_expected'` in `CustomerPackageRow.jsx`.
- History records who changed what, and the claim flow records "Claimed by :name — :source".
- `preview/package-density/` renders the editable row at 390px so the control is measured, not
  assumed.
