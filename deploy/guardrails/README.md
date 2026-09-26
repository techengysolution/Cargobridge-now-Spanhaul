# Guardrails

Small checks that exist because of specific mistakes that already happened on
this project. The owner asked for "safety measures that are going to avoid some
petty errors to happen again even when a new developer takes over" — this
directory is that, with the incident written next to each rule.

Run them all before you commit:

```bash
bash deploy/guardrails/run-all.sh
```

| Check | Catches | The incident it comes from |
|---|---|---|
| `01-build-freshness.sh` | You edited `resources/` or `lang/` and did not run `npm run build`. | Assets ship pre-built in `public/build`. A commit with stale assets deploys new PHP and old JavaScript, and the live site shows the old behaviour while the repo shows the new one. |
| `02-secrets-and-keys.sh` | `.env`, `keys/`, key files, PEM blocks, or a token-ish string about to be committed. | The push key and the server login key live in the workspace so a new session can work without the owner. They must never reach GitHub. |
| `03-debug-residue.sh` | `fwrite(STDERR`, `var_dump`, `dd(`, `->dump()`, `console.log(`, `Probe*Test.php` in the app or the test suite. | `ProbeClaimAuthTest.php` sat on the test bed for weeks and inflated every test count we quoted to the owner (570/7,891 instead of the real 569/7,889). A probe that prints is not a test. |
| `04-extracted-components.mjs` | A component under `resources/js/Components/` calling a `setXxx()` it does not declare or import. | `CustomerPackageRow.jsx` was extracted from the dashboard and kept calling the page's `setOpenPhotos` — and later `setPhotoView`, on a branch only a customer with five warehouse photos would reach. |
| `05-stale-test-bed.sh` | Files on the test bed that are not in the repo (needs SSH; skipped offline). | The bed is updated by extracting a tarball and never deletes anything, so leftovers accumulate and make its results quietly wrong. |
| `06-no-absolute-staging.sh` | `git add -A` / `git add .` in the working tree's shell history or a staged `.env`. | 300–400 `D public/build/...` entries appear after every snapshot; `git add -A` would commit those deletions and break the live site's assets. |
| `07-no-vendor-names.sh` | A payment, SMS or AI provider's name in a string a customer can read. | The owner found "Paystack" on the importer's bill page: *"Nothing about the name of any integrated service should be mentioned … it can be said in a general way, like an instant online payment process."* |
| `08-phone-layout.sh` | A screen that scrolls sideways, pushes content past the edge, overlaps two controls, clips a field, or buries a control under the bottom bar at 390×844. | The consolidation screen reached the owner's phone with half its form fields zero pixels wide: the form grid collapses to one column on a phone, but `span-2` still asked for two, so the browser invented a phantom column. No PHP test could see it. |

Everything here is read-only. Nothing edits the repo, the server, or the live
site; the only one that touches the network is `05`, and `run-all.sh` skips it
unless you ask for it with `--with-bed`.

Working rule: a check that has never failed is theatre. Each file here names the
real failure it was written after.

- **09 — the stylesheets must parse.** Added after a merge left `app.css` with
  an unclosed block: the build failed, but the built assets were already
  committed, so the broken stylesheet reached GitHub while the live site kept
  serving the last good bundle. Catches it in under a second.
