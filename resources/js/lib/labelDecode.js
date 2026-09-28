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

/** Formats a courier waybill or our own carton label can carry. */
export const LABEL_FORMATS = [
    'code_128', 'code_39', 'code_93', 'itf', 'ean_13', 'ean_8',
    'upc_a', 'upc_e', 'codabar', 'data_matrix', 'qr_code', 'pdf417', 'aztec',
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

export function createLabelReader({ loadZxing, maxEdge = 1600, onStage = null } = {}) {
    /** Draw the frame to a canvas: optionally turned, optionally scaled. */
    function frame(source, rotation, scale) {
        const sw = source.naturalWidth || source.width;
        const sh = source.naturalHeight || source.height;
        const turned = rotation % 180 !== 0;
        const fit = Math.min(1, maxEdge / Math.max(sw, sh));
        const scaleBoth = fit * scale;
        const canvas = document.createElement('canvas');
        canvas.width = Math.round((turned ? sh : sw) * scaleBoth);
        canvas.height = Math.round((turned ? sw : sh) * scaleBoth);
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingEnabled = true;
        ctx.translate(canvas.width / 2, canvas.height / 2);
        ctx.rotate((rotation * Math.PI) / 180);
        ctx.drawImage(source, -(sw * scaleBoth) / 2, -(sh * scaleBoth) / 2, sw * scaleBoth, sh * scaleBoth);
        return canvas;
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
            const zxing = await loadZxing();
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
