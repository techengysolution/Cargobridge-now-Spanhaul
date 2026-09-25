# Phone-width table check

A real browser, the real stylesheet, the width the owner actually uses.

On 2026-09-25 the control portal looked empty on the owner's phone while the data was in the payload all
along: the 680px block hid every `.data-table`, and only four staff pages ship the card list meant to
replace them. `check.mjs` renders the three structures that matter and measures them.

```bash
cd preview/table-check
npm i puppeteer              # once per session — node_modules is not snapshotted
node check.mjs               # the stylesheet built into public/build
node check.mjs --css live    # the stylesheet control.techengysolutions.com actually serves
```

* Exit code 0: table pages paint their rows, do not overflow the page, and the card pages still hide
  their tables. Exit code 1: a table page is blank or the page overflows sideways.
* `--css live` proves the deployed asset and gets past the host's bot challenge, which blocks plain curl.
* Screenshot of the rendered structures: `shots/phone.png`.

The same method works for any visual claim: render the structure twice — old artefact, new artefact — at
the width that was reported, and compare measured numbers, not impressions.

The repository's own `npm run check` carries the same rule as a guard: no mobile rule may hide a
`.data-table` unless a `.mobile-card-list` replaces it, and the sideways-scroll rules must be present.
