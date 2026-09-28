/**
 * Reading the numbers PRINTED on a carton label, on the device.
 *
 * The barcode reader (`labelDecode.js`) stops where a carton gets written on:
 * a marker pen across the barcode leaves nothing to decode, and that is a
 * routine occurrence at a receiving desk, not an edge case. In the owner's own
 * photographs the number 8141301097411 is printed crisply directly under the
 * ruined barcode, and a person reads it instantly.
 *
 * So this reads it, on the phone. Nothing is sent anywhere: the alphabet model,
 * the WebAssembly core and the worker were fetched once, from our own origin,
 * and the frame is processed on the device. The server read remains what it
 * always was — a visible choice the receiver makes, which says that it sends
 * the photo.
 *
 * TWO THINGS THE REAL PHOTOGRAPHS TAUGHT US (28 September 2026)
 *
 *   1. Confidence alone cannot be the gate. On the pen-marked label the right
 *      number scored 96%; on another label the RIGHT number scored 0% while a
 *      wrong 11-digit number scored 84%. So a read is trusted when the SAME
 *      number survives more than one pass — two different frame sizes, which
 *      are different pixels of the same print — not when the engine feels sure.
 *
 *   2. A near-miss is the dangerous case, not a blank. Read sideways, one label
 *      came back as 79026892296094 — the printed 79026892298094 with a single 8
 *      turned into a 6. A reader that fills that in silently is worse than one
 *      that says nothing, which is why a single-pass read is only ever offered
 *      as a suggestion for the receiver to confirm.
 *
 * Cost: a pass is roughly 0.5–2 seconds on a desktop and a few seconds on a
 * warehouse phone. The ladder is therefore ordered so the common case is two
 * passes, and the turned views are only tried when what is on screen is
 * nothing or worse than nothing.
 */

const OCR_BASE = '/build/ocr/v1';

/** Characters these labels actually use: digits, letters, and the brackets,
 *  hyphens and slashes our own marks are written with. A tighter alphabet is a
 *  more accurate read — the Chinese text, handwriting and logos on a courier
 *  label cannot be mistaken for a number if they are not spellable. */
export const PRINTED_ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ-()/';

/**
 * Would a receiving clerk accept this as a tracking number?
 *
 * Deliberately stricter than the barcode rule, because printed text is full of
 * numbers that are not tracking numbers: dates, phone numbers, routing codes.
 */
export function looksLikePrintedTracking(raw) {
    const token = String(raw || '').trim().replace(/[^A-Z0-9]/gi, '').toUpperCase();
    if (token.length < 10 || token.length > 24) return false;
    if (!/\d/.test(token)) return false;

    const digits = token.replace(/\D/g, '');

    // A mobile number, not a waybill.
    if (/^1\d{10}$/.test(digits)) return false;
    // A date, printed on every one of these labels.
    if (/^(19|20)\d{6}$/.test(digits)) return false;
    // A date with a time stuck to it.
    if (/^(19|20)\d{6}\d{4,6}$/.test(digits)) return false;

    // Long pure-digit runs are the courier's own number (ZTO, Yunda, STO).
    if (/^\d+$/.test(token)) return digits.length >= 12;

    // Letter-prefixed ones (SF, YT, JT, ZTO) carry 9 or more digits. Two
    // letters at least: a single letter in front of a run of digits is what a
    // misread looks like, not a courier (F13074849923182 came off a real label
    // and is one of ours misreading 73722750131996's neighbour).
    if (/^[A-Z]{2,}\d{9,}$/.test(token)) return true;

    // Mixed internal codes: a dozen digits with real letters around them.
    return digits.length >= 12 && (token.match(/[A-Z]/g) || []).length >= 3;
}

/** Split an OCR page into words worth considering, with each word's own
 *  confidence, so the vote below can weigh them. */
function candidatesFrom(blocks, scale) {
    const out = [];
    for (const block of blocks || []) {
        for (const para of block.paragraphs || []) {
            for (const line of para.lines || []) {
                for (const word of line.words || []) {
                    const text = (word.text || '').trim();
                    if (!text) continue;
                    const tracking = text.replace(/[^A-Z0-9]/gi, '').toUpperCase();
                    if (!looksLikePrintedTracking(tracking)) continue;
                    out.push({ tracking, confidence: Math.round(word.confidence || 0), scale });
                }
            }
        }
    }
    return out;
}

/**
 * The printed-digit reader.
 *
 * @param {object} options
 * @param {function} options.loadTesseract  dynamic import of tesseract.js, so
 *        the library is fetched only when a printed read is actually asked for.
 * @param {function} [options.onStage]      short status text for the screen.
 * @param {string}   [options.base]          where the worker and model live.
 */
export function createPrintedReader({ loadTesseract, onStage = null, base = OCR_BASE } = {}) {
    let workerPromise = null;

    /** One worker for the whole session, and one retry with the core that every
     *  device can run if this one cannot use the fast core. */
    async function worker() {
        if (!workerPromise) {
            workerPromise = (async () => {
                const tesseract = await loadTesseract();

                const start = async (coreFile) => {
                    const instance = await tesseract.createWorker('eng', 1, {
                        workerPath: `${base}/worker.min.js`,
                        corePath: `${base}/${coreFile}`,
                        langPath: base,
                        gzip: true,
                        logger: () => {},
                    });
                    await instance.setParameters({
                        tessedit_pageseg_mode: '11',            // sparse text: a label is not prose
                        tessedit_char_whitelist: PRINTED_ALPHABET,
                    });
                    return instance;
                };

                try {
                    return await start('tesseract-core-relaxedsimd-lstm.wasm.js');
                } catch {
                    // An older phone without relaxed SIMD. This core runs
                    // everywhere, so the read still happens — just slower.
                    return await start('tesseract-core-lstm.wasm.js');
                }
            })();
        }
        return workerPromise;
    }

    /** Draw the frame for one attempt: turned, and scaled to a longest edge. */
    function frameFor(source, rotation, maxEdge) {
        const sw = source.naturalWidth || source.width;
        const sh = source.naturalHeight || source.height;
        const turned = rotation % 180 !== 0;
        const scale = Math.min(1, maxEdge / Math.max(sw, sh));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round((turned ? sh : sw) * scale);
        canvas.height = Math.round((turned ? sw : sh) * scale);
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingEnabled = true;
        ctx.translate(canvas.width / 2, canvas.height / 2);
        ctx.rotate((rotation * Math.PI) / 180);
        ctx.drawImage(source, -(sw * scale) / 2, -(sh * scale) / 2, sw * scale, sh * scale);
        return canvas;
    }

    return {
        /**
         * @param {HTMLImageElement|HTMLCanvasElement} source the label photo
         * @returns {Promise<null|{
         *   confident: string|null,       the number to fill in, if two passes agreed
         *   candidates: Array,            every plausible number, most-supported first
         *   passes: number, elapsedMs: number
         * }>}
         */
        async read(source) {
            const started = Date.now();
            const engine = await worker();

            const votes = new Map();     // number → how many passes produced it
            const detail = new Map();    // number → best confidence seen, on which scale

            const pass = async (rotation, maxEdge) => {
                const canvas = frameFor(source, rotation, maxEdge);
                const { data } = await engine.recognize(canvas, {}, { text: true, blocks: true });

                /* One pass, one vote per number — however many times that number
                   is printed on the label. A number appearing twice in a frame
                   is the same pixels read twice, not two independent readings. */
                const seen = new Map();
                for (const hit of candidatesFrom(data.blocks, maxEdge)) {
                    const best = seen.get(hit.tracking);
                    if (!best || hit.confidence > best.confidence) seen.set(hit.tracking, hit);
                }

                for (const [tracking, hit] of seen) {
                    votes.set(tracking, (votes.get(tracking) || 0) + 1);
                    const known = detail.get(tracking);
                    if (!known || hit.confidence > known.confidence) detail.set(tracking, { confidence: hit.confidence, rotation, maxEdge });
                }
                return [...seen.values()];
            };

            /**
             * What the reader is willing to fill in, and what it merely offers.
             *
             * Filling in takes TWO kinds of evidence, because one is not enough:
             *
             *   agreement — the same number surviving two passes of different
             *   sizes, which is what rules out a one-off hallucination; and
             *
             *   clarity — the cleanest read of it scoring 80 or better on the
             *   engine's own scale.
             *
             * Agreement alone is not enough, and this is measured, not assumed:
             * on the sideways photograph the misread 79026892296094 — the
             * printed 79026892298094 with one digit wrong — agreed across both
             * sizes at 60%, because a systematic misreading is systematic at
             * every scale. Filling that in files a package under someone else's
             * number. Clarity alone is not enough either: the right number on
             * another label scored 0% while a wrong 11-digit number scored 84%.
             *
             * Everything else is offered to the receiver instead, who can read
             * the label in the photo far better than any of this can.
             */
            const FILL_CONFIDENCE = 80;

            const quality = (tracking) => {
                const count = votes.get(tracking) || 0;
                const confidence = (detail.get(tracking) || {}).confidence ?? 0;
                return { count, confidence, fillable: count >= 2 && confidence >= FILL_CONFIDENCE };
            };

            /** The best candidate so far: one that can be filled in first, then
             *  the best supported, then the clearest. */
            const best = () => {
                const ranked = [...votes.keys()].map(t => ({ tracking: t, ...quality(t) }))
                    .sort((a, b) => (b.fillable - a.fillable) || (b.count - a.count) || (b.confidence - a.confidence));
                return ranked[0] || null;
            };

            const summary = (confident, passes) => {
                const candidates = [...votes.entries()]
                    .map(([tracking, count]) => ({
                        tracking,
                        votes: count,
                        confidence: (detail.get(tracking) || {}).confidence ?? 0,
                        rotation: (detail.get(tracking) || {}).rotation ?? 0,
                    }))
                    .sort((a, b) => (b.votes - a.votes) || (b.confidence - a.confidence));

                return { confident, candidates, passes, elapsedMs: Date.now() - started };
            };

            // ── The common case: the label is the right way up. Two sizes.
            onStage?.('printed-1');
            await pass(0, 1400);
            onStage?.('printed-2');
            await pass(0, 2200);

            let passes = 2;
            let standing = best();
            if (standing?.fillable) return summary(standing.tracking, passes);

            /* The label is not readable the right way up — or what came back is
               too weak to act on — so the turned views are tried. One pass each
               (the cheap size) and a second only for a view that looks worth
               confirming, so a hopeless label costs three passes, not six. */
            for (const rotation of [90, 270, 180]) {
                onStage?.('printed-turned');
                await pass(rotation, 1400);
                passes += 1;

                standing = best();
                if (!standing?.fillable) continue;

                await pass(rotation, 2200);
                passes += 1;
                standing = best();
                if (standing?.fillable) return summary(standing.tracking, passes);
            }

            /* Nothing earned a fill. What was found is still offered, most
               supported first, for the receiver to choose — but nothing is put
               in their hands on the reader's own authority. */
            return summary(null, passes);
        },

        /** Release the worker and its memory. Not required — a warehouse phone
         *  keeps one worker for the session — but the harness uses it. */
        async done() {
            if (!workerPromise) return;
            const instance = await workerPromise.catch(() => null);
            workerPromise = null;
            if (instance?.terminate) await instance.terminate().catch(() => {});
        },
    };
}
