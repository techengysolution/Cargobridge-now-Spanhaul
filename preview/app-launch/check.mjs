/* ════════════════════════════════════════════════════════════════════
   The installed app, tested twice over.

     node check.mjs

   1. `sw-semantics.mjs` puts the service worker itself on trial, offline and
      in a scratch browser: the version that shipped on 26 September is
      required to fail (it stored a redirect destination's page under the
      app's own address), the version we ship is required to pass, and an
      installed app still running the old worker must heal itself without a
      reinstall.
   2. `live.mjs` then asks the real hosts the questions only they can answer:
      does each portal's manifest open on its own address, does the worker's
      cache hold only that portal's own pages, and does it open as itself with
      the network cut.

   Part 2 is deploy verification: it asks questions about what is ACTUALLY
   served right now, so it only runs when asked (`--live`, or SPANHAUL_LIVE=1)
   — before a deploy it would fail for the honest reason that the fix has not
   arrived yet, which teaches nobody anything. Part 1 runs always and is the
   part that guards the owner's complaint.
   ════════════════════════════════════════════════════════════════════ */

import { spawnSync } from 'node:child_process';

const here = new URL('.', import.meta.url).pathname;

const trial = spawnSync('node', ['sw-semantics.mjs'], { cwd: here, encoding: 'utf8' });
process.stdout.write(trial.stdout || '');
process.stderr.write(trial.stderr || '');
const trialOk = trial.status === 0;

if (!trialOk) {
    console.log('\nFAIL — the service worker trial did not pass.');
    process.exit(1);
}

const wantsLive = process.argv.includes('--live') || process.env.SPANHAUL_LIVE === '1';

if (!wantsLive) {
    console.log('PASS — the worker trial. (The live half asks what the real hosts serve; '
        + 'run `node preview/app-launch/check.mjs --live` after a deploy.)');
    process.exit(0);
}

const live = spawnSync('node', ['live.mjs'], { cwd: here, encoding: 'utf8' });
process.stdout.write(live.stdout || '');
process.stderr.write(live.stderr || '');

if (live.status === 2) {
    console.log('\nPASS (partly skipped) — the worker trial passed; the live hosts were not reachable '
        + 'from here, so part 2 must run where they are.');
    process.exit(0);
}
process.exit(live.status === 0 ? 0 : 1);
