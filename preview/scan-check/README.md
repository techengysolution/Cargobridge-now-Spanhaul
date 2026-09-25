# Scan-panel phone check

The receiving desk is used on a phone at the rack. On 2026-09-25 the owner
photographed a courier label there and everything after the photo — the
tracking field and the **Use this number** button — was below the screen,
with no way to scroll to it.

The panel is `position: fixed` with `place-items: center`; a panel taller than
the viewport is unreachable at both ends when it does not scroll itself. The
photo preview was a fixed 360px.

## Run it

```bash
cd preview/scan-check
npm i puppeteer          # once per machine; Chrome libs: see check.mjs header
node check.mjs           # the stylesheet in public/build
node check.mjs --legacy --css <old stylesheet>   # must FAIL
```

It renders the component's real markup with the real stylesheet at three phone
sizes, with a portrait label photo, and reports for each:

* is the photo preview inside the viewport
* is the tracking field on screen
* is **Use this number** on screen, or reachable by scrolling the panel
* is the close button on screen
* does the panel exceed the viewport height

Exit code 1 means a reader cannot reach an action. `--legacy` reproduces the
old behaviour and is expected to fail — that is what proves the check bites.

Screenshots land in `shots/` (`phone-scan.png`; `phone-scan-before.png` is the
before/after record of this fix).
