# Working workflow (agreed with the owner, 6 October 2026)

Three standing rules:

1. **The server is the workbench.** Code lives at
   `/home/techengy/domains/spanhaul.techengysolutions.com/app` — a git checkout
   of this repository's `main`. Edits happen there, over SSH.
2. **Everything is pushed at all times.** No change exists that is not on
   GitHub `main`. The workspace (the agent's sandbox) holds **no working copy
   of the code** — no `vendor/`, no `node_modules/`, no build output.
3. **The workspace stays clean.** It holds notes, keys and
   `tools/spanhaul-push.sh` (the push helper), and nothing heavier.

## The loop

```
edit on the server  →  test on the server  →  commit on the server
      →  push (workspace helper)  →  auto-deploy (≤ 3 min)  →  verify
```

- **Edit** — over `ssh techengy-server`, in the webroot path above.
- **Test** — on the server: `~/deploy/spanhaul-test.sh [path or --filter=...]`.
  The production webroot keeps a lean `--no-dev` vendor (deployer policy), so
  `artisan test` is not available there; the suite runs in a sibling **test
  rig** at `/home/techengy/domains/spanhaul.techengysolutions.com/app-test`:
  a full clone with the dev vendor and its own sqlite `.env`, into which the
  webroot's **working tree** is mirrored on every run (uncommitted edits are
  included; the dev vendor refreshes itself if `composer.lock` changes).
  `phpunit.xml` pins tests to SQLite `:memory:`, so the suite never touches
  the production MySQL database (`techengy_cargo`). This is also why the
  workspace no longer needs PHP, composer, node or a vendor tree at all.
- **Commit** — on the server, author `Spanhaul Engineer
  <engineering@techengysolutions.com>` (the repo's convention).
- **Push** — from the workspace: `tools/spanhaul-push.sh <expected-sha>`.
  The server holds only a *read-only* GitHub key (the deployer's), so the
  push path deliberately runs through the workspace: the helper fetches the
  server's tip over the ops key, pushes it to GitHub with the push key, and
  verifies the remote sha. It refuses if the server is not at the expected
  commit, so a stale or foreign state can never be pushed.
- **Auto-deploy** — `~/deploy/auto-deploy.sh` runs every 3 minutes:
  `git fetch` → `reset --hard origin/main` → `composer install --no-dev` →
  `artisan migrate --force` → HTTP smoke test → **rollback to the last good
  commit** if any step fails. Check `~/deploy/auto-deploy.log`.

## Guardrails

- **Commit and push are one action, inside one minute.** The deployer does
  `git reset --hard origin/main` every 3 minutes; an unpushed commit that
  outlives the cycle is **erased from the webroot** (it happened once on
  6 Oct 2026 — the workflow doc commit itself). Write, commit, and run
  `tools/spanhaul-push.sh <sha>` in a single working burst.
- **If the deployer eats a commit, recover from the reflog, fast:**
  `git reflog -5` on the webroot still shows the commit object;
  `git reset --hard <sha>` and push it before the next cycle. Objects stay
  in the store until gc, so a minute or two of grace exists — but do not
  rely on it.
- (Untracked files survive the reset, but they are not deployed.)
- **After a push, verify `migrate:status` shows no `Pending` on the server.**
  The deployer only runs migrations on the cycle where the commit changes;
  if a cycle resets while your push is still in transit, forward migrations
  can be skipped silently (happened 6 Oct, slice 4 — the code deployed but the
  two new tables never ran until caught by hand). Completing them with a
  forward-only `artisan migrate --force` is always safe.
- **After a push, also verify the webroot HEAD equals GitHub main.** The
  deployer's `git fetch` can race the push itself: if it reads origin/main
  before the push lands, its `reset --hard origin/main` rewinds the webroot
  to the PREVIOUS commit (happened 7 Oct, slice 6 — the webroot silently ran
  slice 5 for one cycle after slice 6 was already on GitHub). Convergence is
  a forward-only `git fetch origin main && git reset --hard origin/main` on
  the server (untracked build assets are untouched); the next deployer cycle
  converges on its own once it sees the new origin/main.
- **`/home/techengy/spanhaul-dev` is the developer's own working copy —
  never touch it.** The `app-test` rig is the agent's: mirror, test, ignore.
- **Never `migrate:refresh`, `db:wipe`, or `--seed` the production MySQL.**
  Migrations only, forward only, and they run themselves via the deployer.
- **Tests are the gate, the smoke test is the backstop.** A commit that has
  not been tested on the server is not a commit.
- **Secrets never enter the repo.** Tokens, keys and customer data stay out
  of commits, the deploy log, and the workspace.

## Why the workspace is clean

The sandbox resets periodically and its snapshots have a size budget; a full
working copy (vendor + node_modules + builds, 60 MB+ of generated files)
bought nothing — the server already has the code, the toolchain and a
production-equivalent test setup. Keeping the code on the server means a
reset can no longer lose work: what is pushed is on GitHub, and the server
re-converges to it within 3 minutes.
