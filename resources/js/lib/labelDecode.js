/**
 * Reading a barcode off a carton, on the device.
 *
 * This is the part that has to work on a warehouse phone, so it is written once
 * here and used twice: by the scanner in the app, and by the harness that tests
 * it against real receiving photographs (`preview/carton-reader/`).
 *
 * What the real photographs taught us (28 September 2026, the owner's own
 * samples from the China warehouse):
 *
 *   1. The label is photographed ANY WAY UP. A straight decode fails on a
 *      sideways label, and half the photographs are sideways. Turning the frame
 *      is not a nicety, it is most of the work.
 *   2. One pass with one threshold is not enough. The two that read at all read
 *      best with different binarizers (hybrid for one, global histogram for the
 *      other), so both are tried.
 *   3. Barcodes are SMALL inside a wide phone photo. A second pass at 2x finds
 *      what the first pass cannot.
 *   4. Tiling (cutting the frame into overlapping pieces) was tested against
 *      these photographs and did not rescue a single one the rotation ladder
 *      missed — so it is deliberately NOT here. It cost seconds per photo and
 *      bought nothing.
 *
 * The ladder stops at the first plausible read, cheapest attempt first, so the
 * common case (an upright, clean label) is fast and the hard case still lands.
 * Attempts are yielded between passes so a phone's screen keeps up.
 */

/**
 * What one look at a live frame does.
 *
 * The owner, 29 September 2026: *"Barcode reading by itself doesn't read
 * faster."* He was right. The first live reader took one pass per frame and
 * walked the full photo ladder across frames, which meant every look carried
 * the whole cost of a thorough search — and a thorough search is slow.
 *
 * Measuring the parts (`preview/carton-reader/speed-probe.mjs`; one decode of
 * one real warehouse photograph, draw included, in the harness's own browser)
 * shows what actually costs the time. It is not the frame, and it is not the
 * size:
 *
 *   CODE 128 only, 640 px, upright      29 ms   reads the two-label frame
 *   CODE 128 only, full, turned         54 ms   reads the sideways label
 *   ...plus Code 39                     92 ms   the same pass, one more format
 *   ...plus ITF and EAN-13             153 ms
 *   ...plus QR, Data Matrix             159 ms
 *   all eleven formats that can appear 323 ms   — of which full-resolution,
 *                                               failing, is 258–389 ms
 *
 * The format list is the cost. Every format a decoder is asked to look for is
 * another reader running a full pass over the bitmap, and the 2D ones are the
 * most expensive of all. Drawn into a canvas at 640 px, a whole pass is a few
 * milliseconds; decoding it as "any of eleven symbologies, try hard" is a
 * quarter of a second.
 *
 * So the ladder below is ordered the way the warehouse actually works: the
 * common case first — a courier waybill is Code 128, and the desk holds it
 * upright and fills the frame — and each step down adds exactly one thing, so
 * the time is only spent when the cheap answer failed. One pass per look, no
 * pause between looks: a look is now tens of milliseconds, not a quarter of a
 * second, so the label is read before a hand has finished moving.
 *
 * The frames are two sizes and both ways up. Two ways up covers all four: a 1D
 * decoder reads the bars in either direction, and a 2D code is found whatever
 * way it faces. Two sizes matter because the size that reads is not always the
 * biggest — the two-label frame in the sample set reads at 640 px and *not* at
 * 800–1200 px, where downscaling has smoothed the bars into something the
 * decoder can chew.
 */

/** The sweep sizes: a phone frame downscaled, and the frame as it came. */
export const LIVE_SMALL_EDGE = 640;

/** What the phone's own detector is given to look at on the first looks. The
 *  camera frame is 1080p; the detector does not need 1080p to find a label that
 *  fills the view, and on a phone the smaller bitmap is most of the saving. */
export const LIVE_DETECT_EDGE = 1000;

/** Code 128, and nothing else. A courier waybill is nearly always this. */
export const LIVE_TIER_128 = ['code_128'];

/** The other 1D symbologies a carrier or our own label can print. */
export const LIVE_TIER_1D = ['code_128', 'code_39', 'code_93', 'itf', 'ean_13', 'upc_a'];

/** Everything a carton can carry, 2D included — the last resort. */
export const LIVE_TIER_ALL = [
    'code_128', 'code_39', 'code_93', 'itf', 'ean_13', 'ean_8',
    'upc_a', 'upc_e', 'codabar', 'data_matrix', 'qr_code',
];

const FRAMES = [
    { rotation: 0, edge: LIVE_SMALL_EDGE },
    { rotation: 90, edge: LIVE_SMALL_EDGE },
    /* The full frame starts SIDEWAYS, because that is what the samples from the
       China warehouse show: a waybill is printed across the carton, so the
       number runs the other way far more often than not. Measured, this is the
       difference between the sideways label being read on look three and on
       look four — a third of a second on a phone. */
    { rotation: 90, edge: null },
    { rotation: 0, edge: null },
];

/**
 * The live ladder, in order, one pass per look.
 *
 * Read it as a table of what the receiver's phone will have spent by the time
 * the number appears (measured, desktop harness — a phone is a small multiple
 * of these):
 *
 *   look 1   Code 128, upright, small      29 ms   ← the everyday carton
 *   look 2   Code 128, sideways, small     40 ms
 *   look 3   Code 128, upright, full       64 ms
 *   look 4   Code 128, sideways, full      54 ms   ← the sideways waybill
 *   looks 5–8   the same four frames, + Code 39, Code 93, ITF, EAN, UPC
 *   looks 9–12  the same four frames, everything including 2D
 *   looks 13–14 the two full frames again, with the histogram binarizer
 *
 * Fourteen passes is a cycle of roughly two seconds on a desktop and a few
 * seconds on a phone — and a person who has not read a label by then is looking
 * at a carton whose barcode is covered, which is the printed-digit reader's
 * job, not this one's.
 */
export const LIVE_PASSES = [
    ...FRAMES.map(framePass => ({ ...framePass, formats: LIVE_TIER_128 })),
    ...FRAMES.map(framePass => ({ ...framePass, formats: LIVE_TIER_1D })),
    ...FRAMES.map(framePass => ({ ...framePass, formats: LIVE_TIER_ALL })),
    { rotation: 0, edge: null, formats: LIVE_TIER_ALL, binarizer: 'histogram' },
    { rotation: 90, edge: null, formats: LIVE_TIER_ALL, binarizer: 'histogram' },
];

/** A number a person would accept as a tracking number: 8+ characters, at least
 *  one digit, not a bare phone number. */
export function looksLikeTracking(digits) {
    if (!/^[A-Z0-9]{8,}$/.test(digits)) return false;
    if (!/\d/.test(digits)) return false;
    if (/^1\d{10}$/.test(digits)) return false;   // a mobile number, not a waybill
    return true;
}

/** Clean a decoder's raw text the way the receiving desk would write it. */
export function cleanTracking(raw) {
    return String(raw || '').replace(/[^A-Z0-9]/gi, '').toUpperCase();
}

/**
 * The reading ladder.
 *
 * @param {object} options
 * @param {function} options.loadZxing  returns the @zxing/library namespace (a
 *        dynamic import in the app, so the library is only fetched when a photo
 *        actually has to be decoded).
 * @param {number}   [options.maxEdge]  the frame is scaled so its longest edge is
 *        at most this, before decoding — phone photos are far bigger than a
 *        decoder needs, and every extra pixel costs time on the shop floor.
 * @param {function} [options.onStage]  called with a short human label as each
 *        stage starts, for the screen to say what it is doing.
 */
const PROBE_LADDER_9C = 'PROBE_LADDER_9C';
void PROBE_LADDER_9C;

export function createLabelReader({ loadZxing, maxEdge = 1600, onStage = null, onDecoderProblem = null } = {}) {

    /**
     * Not the whole screen can be held hostage by one promise.
     *
     * Two things this reader waits on are not ours: the decoder download
     * (somebody's network) and, on Android, the device's own barcode detector —
     * and a detector that never answers is a real thing on real phones. The look
     * loop is single-flight, so ONE promise that never settles freezes the
     * scanner permanently: the camera stays live, the frame stays on screen, and
     * nothing ever reads — the owner's exact report, arriving by another road.
     * So each of those waits has a deadline, and a deadline is not an error: the
     * look simply ends and the next one begins.
     *
     * Measured against the warehouse photographs: a look costs tens to a few
     * hundred milliseconds, and a detector answers in single-digit milliseconds
     * when it answers at all. These limits are far above the honest cost of
     * either and far below a person's patience.
     */
    const DECODER_WAIT_MS = 10000;
    /* After a failed download, wait this long before asking again. */
    const DECODER_RETRY_MS = 3000;
    /* A look with nothing to read with (no detector, decoder still arriving)
       rests this long instead of spinning: the camera keeps running, and the
       next look is a moment away. */
    const IDLE_LOOK_MS = 30;
    /**
     * How many looks the phone's own detector gets on its own before the ZXing
     * ladder starts taking turns.
     *
     * Fixed alternation sounded fair and measured badly: on a phone the detector
     * answers in milliseconds while a ladder look costs tens to hundreds, so
     * giving the ladder half the looks HALVED the speed of the common case — and
     * the owner noticed within the hour ("it doesn't respond fast when you open
     * the scanner"). Measured here: a warm scan that needed four detector looks
     * took 266 ms detector-first and 705 ms alternating.
     *
     * So the instant path gets the opening — about a fifth of a second of looks —
     * and the ladder takes over after that for the labels the detector cannot
     * read (pen-marked, sideways, small, low-contrast), which are exactly the
     * ones that take a person a second or two to hold still anyway.
     */
    const DETECTOR_FIRST_LOOKS = 10;
    const DETECT_WAIT_MS = 1500;
    /* A detector that has timed out repeatedly is not coming back this session.
       Stop asking it, and let the ladder have every look: a phone with a broken
       detector must still read labels, just without the shortcut. */
    const DETECTOR_GIVE_UP_AFTER = 3;
    const TIMED_OUT = { timedOut: true };
    /* The timeout is cleared when the work answers, so a loop that runs twenty
       times a second does not leave a trail of pending timers behind it. */
    const withDeadline = (promise, ms) => {
        let timer = null;
        const limit = new Promise(resolve => {
            timer = setTimeout(() => resolve(TIMED_OUT), ms);
        });
        return Promise.race([
            Promise.resolve(promise).finally(() => { if (timer) clearTimeout(timer); }),
            limit,
        ]);
    };
    /* Which live pass comes next. One reader, one camera: this is per look, not
       per reader, so it is deliberately not reset between scans. */
    let liveTurn = 0;
    /* Hint maps, built once per format list: the walk covers three lists and
       building the map on every look was pure overhead. */
    const liveHints = new Map();
    /* The device detector, built once. `undefined` = not looked for yet, `null` =
       absent or given up on. */
    let deviceDetector;
    let detectorTimeouts = 0;
    /* The decoder module, cached here rather than trusted to the caller's memo:
       a caller whose promise hung and was cleared must not slow every look. */
    let zxingModule = null;
    let decoderAttempt = null;
    let decoderStartedAt = 0;
    let decoderFailedAt = 0;
    let decoderProblemAt = 0;
    /* One canvas for every live look — see liveFrame(). */
    let liveCanvas = null;

    /**
     * How big the thing being read actually is.
     *
     * This one line is why the live scanner never read anything until
     * 29 September 2026. The live loop hands this function a `<video>` element
     * — the live camera view — and asks it how wide that is. A video has NO
     * `naturalWidth` (it is undefined) and its `width` is the HTML ATTRIBUTE,
     * which is 0 whenever the element is sized by CSS, as it always is in this
     * app. So the arithmetic below produced an 0×0 canvas: every look drew
     * nothing, decoded nothing, and reported nothing, for ever. On the owner's
     * phone that is precisely what he described: *"the scanning box just stays
     * there and nothing happens."*
     *
     * The harnesses could not see it because a photograph and a canvas both DO
     * answer `naturalWidth`/`width` — so they measured a reader that was handed
     * a source it understood, while the phone handed it the one source it did
     * not. `preview/carton-reader` now feeds it a real MediaStream-backed
     * `<video>` for exactly this reason: the device's own dimensions are
     * `videoWidth`/`videoHeight`, and they only exist once there is a picture.
     */
    const sourceWidth = (s) => s.naturalWidth || s.videoWidth || s.width || 0;
    const sourceHeight = (s) => s.naturalHeight || s.videoHeight || s.height || 0;

    /** Draw the frame to a canvas: optionally turned, optionally scaled. */
    function frame(source, rotation, scale, cap = maxEdge, into = null) {
        const sw = sourceWidth(source);
        const sh = sourceHeight(source);
        const turned = rotation % 180 !== 0;
        const fit = Math.min(1, cap / Math.max(sw, sh));
        const scaleBoth = fit * scale;
        const canvas = into || document.createElement('canvas');
        canvas.width = Math.round((turned ? sh : sw) * scaleBoth);
        canvas.height = Math.round((turned ? sw : sh) * scaleBoth);
        const ctx = canvas.getContext('2d');
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.imageSmoothingEnabled = true;
        ctx.translate(canvas.width / 2, canvas.height / 2);
        ctx.rotate((rotation * Math.PI) / 180);
        ctx.drawImage(source, -(sw * scaleBoth) / 2, -(sh * scaleBoth) / 2, sw * scaleBoth, sh * scaleBoth);
        return canvas;
    }

    /**
     * The canvas the live loop draws into, made once and reused.
     *
     * A fresh canvas per look is a fresh GPU allocation and a fresh readback of
     * its pixels: cheap on a desktop, not free on a phone, and the live loop
     * does it twenty times a second. `willReadFrequently` tells the browser this
     * canvas is going to be read back (which is exactly what a decoder does), so
     * it keeps it on the CPU side instead of the graphics chip.
     */
    function liveFrame(source, rotation, edge) {
        if (!liveCanvas) {
            liveCanvas = document.createElement('canvas');
            liveCanvas.getContext('2d', { willReadFrequently: true });
        }
        return frame(source, rotation, 1, edge, liveCanvas);
    }

    /**
     * The decoder: ask for it if nobody has, and NEVER wait for it here.
     * ─────────────────────────────────────────────────────────────────────────
     * The owner, 29 September 2026, on the round-3 scanner: *"it doesn't respond
     * fast when you open the scanner. It is slow. It has to be instant when you
     * open the scanner and scan fast."*
     *
     * He was describing this function. The look loop is SINGLE-FLIGHT — one look
     * at a time — and round 3 sent half the looks down the ladder, which used to
     * begin by awaiting the decoder download. So the first look of a session
     * parked on the network (measured: 1532 ms on a slowed download), and while it
     * parked, the phone's own detector — the instant path, the one that needs no
     * download at all — got no turn. Camera up, box on screen, nothing read.
     *
     * Now a look asks a synchronous question: is the decoder here? If it is, the
     * ladder runs. If it is not, the look ends immediately and the loop takes
     * another one — on the detector, which is what the phone is fastest at. The
     * download still starts at the same moment and is still caught when it
     * arrives; it just never stands in the way of a frame.
     */
    /**
     * The phone's own detector, built once.
     *
     * It used to be built inside the first look, which spent that look's whole
     * budget on construction. `warmUp()` builds it while the camera is still
     * opening instead.
     */
    function ensureDetector() {
        if (deviceDetector !== undefined) return deviceDetector;
        try { deviceDetector = new window.BarcodeDetector({ formats: LIVE_TIER_ALL }); }
        catch { try { deviceDetector = new window.BarcodeDetector(); } catch { deviceDetector = null; } }
        return deviceDetector;
    }

    /** Start the download if nobody has. Returns the in-flight promise, or null. */
    function startDecoder() {
        if (zxingModule) {
            return null;
        }
        /* A cooldown after a failure, so a broken network is not hammered. */
        if (!decoderAttempt && !(decoderFailedAt && Date.now() - decoderFailedAt < DECODER_RETRY_MS)) {
            decoderStartedAt = Date.now();
            decoderAttempt = Promise.resolve()
                .then(() => loadZxing())
                .then((module) => { zxingModule = module || null; return zxingModule; })
                .catch(() => { decoderFailedAt = Date.now(); return null; })
                .finally(() => { decoderAttempt = null; });
        }

        return decoderAttempt;
    }

    /** Tell the screen once per deadline — not once per look — when a download
     *  is taking too long to be called "still arriving". */
    function reportSlowDecoder() {
        if (Date.now() - decoderStartedAt > DECODER_WAIT_MS
            && Date.now() - decoderProblemAt > DECODER_WAIT_MS) {
            decoderProblemAt = Date.now();
            onDecoderProblem?.();
        }
    }

    /**
     * What the LIVE loop asks: the module if it is here, otherwise null, at once.
     * The download is kicked off on the way past and caught when it lands.
     */
    function ensureZxing() {
        const attempt = startDecoder();

        if (!zxingModule && attempt) {
            reportSlowDecoder();
        }

        return zxingModule;
    }

    /**
     * What the PHOTO reader asks: the module, waiting for it if it has to.
     *
     * A photograph is a one-shot question — there is no next frame to take while
     * the download finishes — so this politely waits, with the same deadline. The
     * live loop above must never use this: waiting there is what made the scanner
     * feel slow to open.
     */
    async function awaitZxing() {
        if (zxingModule) {
            return zxingModule;
        }

        const attempt = startDecoder() || decoderAttempt;
        if (!attempt) {
            return null;                 // failed a moment ago and cooling down
        }

        const raced = await withDeadline(attempt, DECODER_WAIT_MS);
        if (raced === TIMED_OUT) {
            reportSlowDecoder();
            return null;
        }

        return raced || null;
    }

    return {
        /**
         * Read a number off a frame.
         *
         * @param {HTMLImageElement|HTMLCanvasElement} source
         * @returns {Promise<null|{tracking: string, method: string, rotation: number,
         *           scale: number, binarizer: string, alt: Array}>}
         *          `alt` carries every other distinct number found on the way up,
         *          so the screen can offer them when the first read is wrong.
         */
        /**
         * One look at a frame from a live camera: ONE pass, taken from the
         * ladder in LIVE_PASSES, cheapest and most likely first.
         *
         * Measured against the warehouse's own photographs
         * (`preview/carton-reader`): the everyday carton — a Code 128 waybill,
         * upright, filling the frame — is read on the first look in ~30 ms, the
         * sideways waybill on the fourth in ~190 ms of looking, and a look that
         * finds nothing costs tens of milliseconds rather than the quarter of a
         * second the first version spent on every frame.
         *
         * The loop calls this back to back with no pause, so a look is not a
         * unit of waiting: it is one more attempt on a fresher frame.
         *
         * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} source
         * @returns {Promise<null|{tracking: string, method: string, rotation: number,
         *           scale: number, binarizer: string, alt: Array}>}
         */
        async readLive(source) {
            const look = liveTurn++;

            /* ASK, NEVER WAIT. The decoder is fetched in the background and this
               look goes ahead without it — see ensureZxing() for the day that
               lesson was learned. `zxing` here is a plain value, not a promise. */
            const zxing = ensureZxing();

            /* The phone's own detector first: it is the cheap path and the one
               that makes scanning feel instant on Android. Both ways up,
               because a carton label is often sideways while the phone is
               upright — a 1D decoder reads the bars in either direction, so two
               rotations cover all four ways the label can be facing. The
               detector is built once per reader: constructing one per look was
               pure overhead. */
            if (typeof window !== 'undefined' && 'BarcodeDetector' in window) {
                ensureDetector();

                /* HALF the looks, not all of them, and never two phones alike.
                   ─────────────────────────────────────────────────────────────
                   Two defects lived on this path, both found on 29 September
                   2026 after the owner said, again: "the scanning box just stays
                   there and nothing happens".

                     1. A look was skipped when `source.currentTime` had not
                        moved — "the same frame twice is the same answer twice".
                        On a desktop that is true. On a phone, whose <video> is
                        fed by a live MediaStream, `currentTime` frequently stays
                        at 0 for the whole session: the first look set
                        lastDetectedFrame = 0 and EVERY look after it returned
                        null before doing any work. The camera was live, the box
                        was on screen, and the reader was asleep. (Chrome for
                        Android has BarcodeDetector, so the phone never even
                        reached the ZXing ladder below — the one path the
                        harness exercises, which is exactly why the harness was
                        green while the owner's phone did nothing.)

                     2. With a detector present, the ladder never ran at all: a
                        detector that finds nothing ended the look. The desk
                        that reads pen-marked, sideways, low-contrast cartons in
                        the warehouse photographs is the ladder, and the phone
                        had no access to it.

                   So both paths run on every phone: the detector takes every
                   other look, the ladder takes the rest, and both see the same
                   frames. While the decoder is still arriving the detector takes
                   every look on its own (see below) — the ladder is what is
                   missing, not the appetite for frames. */

                /* While the decoder is still arriving, the detector takes EVERY
                   look — it needs no download, and on a phone it is the path
                   that reads in tens of milliseconds. Once the ladder exists the
                   two share the frames, which is what keeps a phone able to read
                   the pen-marked and sideways cartons the detector misses. */
                const detectorLook = !zxing || look < DETECTOR_FIRST_LOOKS || look % 2 === 0;

                if (deviceDetector && detectorLook) {
                    /* Detect on a reduced frame first. The detector is given a
                       whole bitmap to search, and on a phone that bitmap is the
                       camera's own 1080p frame; the first two looks of a session
                       use a smaller one, which is plenty for a label filling
                       the view, and only then the full frame. */
                    /* A fixed, cheaper frame for the detector on every look.
                       It only has to find a label that fills the view, and the
                       ZXing ladder — which gets its own looks — is what reads the
                       small, sideways and pen-marked ones at full size. Asking
                       the detector for a 1080p-class bitmap on every look was
                       most of a slow first second. */
                    const detectEdge = Math.min(LIVE_DETECT_EDGE, maxEdge);

                    for (const rotation of [0, 90]) {
                        try {
                            /* A canvas of its own per rotation, deliberately: a
                               detector may take its snapshot off the promise it
                               returns, and drawing the next rotation into the
                               same canvas could change the pixels under it. The
                               saving would be a couple of milliseconds; the
                               risk would be a wrong read. */
                            const canvas = frame(source, rotation, 1, detectEdge);
                            const codes = await withDeadline(deviceDetector.detect(canvas), DETECT_WAIT_MS);
                            if (codes === TIMED_OUT) {
                                detectorTimeouts += 1;
                                if (detectorTimeouts >= DETECTOR_GIVE_UP_AFTER) deviceDetector = null;
                            } else {
                                for (const code of codes) {
                                    const tracking = cleanTracking(code.rawValue);
                                    if (looksLikeTracking(tracking)) {
                                        return { tracking, method: `device-${code.format || 'barcode'}`, rotation, scale: 1, binarizer: 'device', alt: [] };
                                    }
                                }
                            }
                        } catch { /* this frame, this rotation: nothing */ }
                    }

                    /* Nothing on this frame: fall through and let the next
                       look walk the ladder. Returning here is what kept the
                       ladder out of reach on a phone. */
                }
            }

            /* The ladder: every second look on a phone with a detector, and
               every look everywhere else (iPhone Safari, for one). One pass per
               look — see LIVE_PASSES for the order and the measured cost. */
            if (!zxing) {
                /* Nothing to read with yet: no ladder (still arriving) and, on
                   this look, no detector either. A short rest keeps the loop from
                   spinning while the download finishes — the next look is 30 ms
                   away and costs nothing. */
                if (typeof window === 'undefined' || !('BarcodeDetector' in window)) {
                    await new Promise(resolve => setTimeout(resolve, IDLE_LOOK_MS));
                }
                return null;
            }
            const {
                MultiFormatReader, DecodeHintType, BarcodeFormat,
                BinaryBitmap, HybridBinarizer, GlobalHistogramBinarizer,
                HTMLCanvasElementLuminanceSource,
            } = zxing;

            const pass = LIVE_PASSES[look % LIVE_PASSES.length];

            let hints = liveHints.get(pass.formats);
            if (!hints) {
                hints = new Map();
                hints.set(DecodeHintType.POSSIBLE_FORMATS, pass.formats.map(name => ({
                    code_128: BarcodeFormat.CODE_128, code_39: BarcodeFormat.CODE_39,
                    code_93: BarcodeFormat.CODE_93, itf: BarcodeFormat.ITF,
                    ean_13: BarcodeFormat.EAN_13, ean_8: BarcodeFormat.EAN_8,
                    upc_a: BarcodeFormat.UPC_A, upc_e: BarcodeFormat.UPC_E,
                    codabar: BarcodeFormat.CODABAR, data_matrix: BarcodeFormat.DATA_MATRIX,
                    qr_code: BarcodeFormat.QR_CODE,
                }[name])));
                /* The same demand the photo ladder makes. Measured on the
                   warehouse's own photographs: without it the 1D reads here stop
                   working altogether — a Code 128 on a carton needs the hard
                   search. It is affordable now because it only runs when a pass
                   is actually attempted, and the cheap lists are attempted
                   first. */
                hints.set(DecodeHintType.TRY_HARDER, true);
                liveHints.set(pass.formats, hints);
            }

            try {
                const canvas = liveFrame(source, pass.rotation, pass.edge === null ? maxEdge : Math.min(pass.edge, maxEdge));
                const luminance = new HTMLCanvasElementLuminanceSource(canvas);
                const binarizer = pass.binarizer === 'histogram'
                    ? new GlobalHistogramBinarizer(luminance)
                    : new HybridBinarizer(luminance);
                const result = new MultiFormatReader().decode(new BinaryBitmap(binarizer), hints);
                const tracking = cleanTracking(result?.getText?.());
                if (looksLikeTracking(tracking)) {
                    const format = BarcodeFormat[result.getBarcodeFormat()] || String(result.getBarcodeFormat());
                    return { tracking, method: `zxing-live-${format}`, format, rotation: pass.rotation, scale: 1, binarizer: pass.binarizer || 'hybrid', alt: [] };
                }
            } catch { /* not in this frame — the next one is right behind it */ }

            return null;
        },

        /**
         * Ask for the decoder now, without waiting for it.
         *
         * This is what the app does the moment the scanner opens: the download
         * is started while the camera is still warming up, so that by the time a
         * person has aimed the phone the ladder is there — and the first look at
         * a real label can be the one that reads it. The harness calls it too,
         * for the same reason: a test that reads on the first look must start
         * from the state the phone is actually in when somebody aims.
         */
        warmUp() {
            startDecoder();
            /* The detector, too: constructing one costs the first look tens of
               milliseconds on a phone, and the scanner calls this while the
               camera is still warming up. */
            ensureDetector();
        },

        /**
         * How many looks the live reader has taken. One reader serves one
         * camera, and the loop asks this to decide when a label is beaten and
         * the panel should say so rather than pulse forever.
         */
        liveLooks() {
            return liveTurn;
        },

        async read(source) {
            // ── Stage 1: the browser's own detector, if this device has one.
            // Android Chrome does; iPhone Safari does not, which is why nothing
            // below can be the only path.
            if (typeof window !== 'undefined' && 'BarcodeDetector' in window) {
                let detector = null;
                try { detector = new window.BarcodeDetector({ formats: LABEL_FORMATS }); }
                catch { try { detector = new window.BarcodeDetector(); } catch { detector = null; } }

                if (detector) {
                    onStage?.('Reading the barcode');
                    for (const rotation of [0, 90, 270, 180]) {
                        try {
                            const canvas = frame(source, rotation, 1);
                            const codes = await detector.detect(canvas);
                            for (const code of codes) {
                                const tracking = cleanTracking(code.rawValue);
                                if (looksLikeTracking(tracking)) {
                                    return { tracking, method: `device-${code.format || 'barcode'}`, rotation, scale: 1, binarizer: 'device', alt: [] };
                                }
                            }
                        } catch { /* this rotation found nothing */ }
                        await Promise.resolve();
                    }
                }
            }

            // ── Stage 2: the library, on a ladder of rotations and thresholds.
            const zxing = await awaitZxing();
            if (!zxing) throw new Error('The barcode reader could not be loaded.');
            const {
                MultiFormatReader, DecodeHintType, BarcodeFormat,
                BinaryBitmap, HybridBinarizer, GlobalHistogramBinarizer,
                HTMLCanvasElementLuminanceSource,
            } = zxing;

            const formats = [
                BarcodeFormat.CODE_128, BarcodeFormat.CODE_39, BarcodeFormat.CODE_93,
                BarcodeFormat.ITF, BarcodeFormat.EAN_13, BarcodeFormat.EAN_8,
                BarcodeFormat.UPC_A, BarcodeFormat.UPC_E, BarcodeFormat.CODABAR,
                BarcodeFormat.DATA_MATRIX, BarcodeFormat.QR_CODE, BarcodeFormat.PDF_417,
                BarcodeFormat.AZTEC,
            ];

            const hints = new Map();
            hints.set(DecodeHintType.TRY_HARDER, true);
            hints.set(DecodeHintType.POSSIBLE_FORMATS, formats);

            const found = [];
            const seen = new Set();

            const attempt = (canvas, rotation, scale, binarizerName) => {
                const source = new HTMLCanvasElementLuminanceSource(canvas);
                const binarizer = binarizerName === 'histogram'
                    ? new GlobalHistogramBinarizer(source)
                    : new HybridBinarizer(source);
                try {
                    const result = new MultiFormatReader().decode(new BinaryBitmap(binarizer), hints);
                    if (!result) return null;
                    const tracking = cleanTracking(result.getText());
                    if (!looksLikeTracking(tracking)) return null;
                    // Name, not number: this string is what the receiving desk
                    // sees in the scan record.
                    const format = BarcodeFormat[result.getBarcodeFormat()] || String(result.getBarcodeFormat());
                    return { tracking, method: `zxing-${format}`, format, rotation, scale, binarizer: binarizerName };
                } catch {
                    return null;   // nothing in this view; most attempts end here
                }
            };

            // Every way up at full size first, then every way up doubled. A
            // sideways label is the common case in this warehouse, and a doubled
            // frame is the slowest attempt in the ladder — so the cheap sweep
            // covers all four rotations before the expensive one starts.
            for (const scale of [1, 2]) {
                for (const rotation of [0, 90, 270, 180]) {
                    for (const binarizerName of ['hybrid', 'histogram']) {
                        const canvas = frame(source, rotation, scale);
                        const hit = attempt(canvas, rotation, scale, binarizerName);
                        if (hit) {
                            if (!seen.has(hit.tracking)) { seen.add(hit.tracking); found.push(hit); }
                            // A read in the first few attempts is the easy case:
                            // do not keep the person standing there while the
                            // ladder finishes for numbers we will not use.
                            if (found.length === 1 && rotation === 0 && scale === 1 && binarizerName === 'hybrid') {
                                return { ...found[0], alt: [] };
                            }
                        }
                        await Promise.resolve();
                    }
                }
            }

            if (!found.length) return null;

            // Everything else found on the way up, offered as alternates.
            const [best, ...rest] = found;
            if (rest.length) onStage?.(`Found ${found.length} numbers`);
            return { ...best, alt: rest };
        },
    };
}
