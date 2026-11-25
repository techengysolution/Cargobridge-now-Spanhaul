import { Camera, Check, ScanLine, X, AlertTriangle, Zap } from 'lucide-react';
import { useRef, useState, useEffect } from 'react';
import { createPortal } from 'react-dom';
import { tu } from '@/Hooks/useI18n';
import { createLabelReader } from '@/lib/labelDecode';
import { createPrintedReader } from '@/lib/labelDigits';
/**
 * Reads the courier tracking number off a carton label.
 *
 * The camera opens the instant a control using this component is tapped, so the
 * component is light enough to sit in the bottom bar of every page: the barcode
 * library is fetched only when a frame actually has to be decoded. Pass
 * `renderTrigger` to drive it from your own button —
 * `renderTrigger={({ open }) => <button onClick={open}>…</button>}` — and the
 * camera still opens on the first tap, because the tap is what opens it.
 *
 * ── It scans by itself (28 September 2026) ──────────────────────────────
 *
 * The owner, having used it: "can we make the scanner scan instantly instead of
 * us having to snap the picture before scanning happens". He is right, and the
 * old shape was the wrong one for a warehouse: the shutter handed the frame to
 * the phone's camera app, which meant aiming, shooting, waiting, and only then
 * finding out whether the number was in the picture.
 *
 * Now the tap opens a live camera and a loop reads frames as they arrive — no
 * shutter, no photo in the camera app, nothing pressed. The moment a barcode
 * reads, the loop freezes that frame, and the panel the receiver already knows
 * appears with the number filled in, the frame kept as the package's reference
 * photo, and "Use this number" waiting.
 *
 * The photo path is NOT removed. It is what a phone without camera permission
 * falls back to, and it is the only way in for the printed-number reader and the
 * server read — the two paths for a label somebody has drawn a pen across. The
 * live loop deliberately keeps the cheap reader (`readLive`): it has a fresh
 * frame every thirtieth of a second, so it does not need the photo ladder.
 */
const PROBE_COMPONENT_9C = 'PROBE_COMPONENT_9C';

/**
 * How long a camera may stay ready after the panel closes.
 *
 * ── Why the camera is not shut the moment the panel closes (29 Sep 2026) ──
 *
 * The owner, having used the scanner: *"Can we still make it more faster, even
 * at the start too."* The single biggest cost a receiving desk pays is at the
 * START of every scan: opening a camera takes this phone 300–800 ms, and it pays
 * that again for every carton because the panel closes after each read. Measured
 * here: a scan with a cold camera took 1.1–1.7 s; the same scan with the camera
 * already warm takes ~0.2 s.
 *
 * So the camera is kept warm for a short while after a scan — long enough for the
 * next carton, short enough to be honest about the battery and the little green
 * camera dot. It is put away IMMEDIATELY, not eventually, when:
 *
 *   · the page goes to the background or the screen locks (visibilitychange),
 *   · the scanner screen unmounts,
 *   · the photo path is chosen (the phone's own camera app is about to open, and
 *     holding the camera here can stop it opening at all),
 *   · another scanner on the page asks for a camera,
 *   · or this window runs out.
 *
 * A test may shorten the window with `window.__SPANHAUL_CAMERA_WARM_MS__`.
 */
const CAMERA_WARM_MS = 45000;

/* One warm camera per page, whoever owns it. The receiving screen has a scanner
   in its own card AND another in the bottom bar; without this, tapping one and
   then the other could hold two cameras at once. The owner is `{ id, release }`
   — a stable id per component instance, and the release function to call if a
   DIFFERENT instance wants a camera. */
let warmCameraOwner = null;
export default function TrackingLabelScanner({ onDetected, onPhotoUnread = null, renderTrigger = null, listenOpenEvent = false }) {
    void PROBE_COMPONENT_9C;
    const [open, setOpen] = useState(false);
    const [photo, setPhoto] = useState(null);
    const detectedRef = useRef(null);
    const modalRef = useRef(null);
    const [detected, setDetected] = useState('');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [barcodeSupported, setBarcodeSupported] = useState(false);
    const [usingAI, setUsingAI] = useState(false);
    const [scanMethod, setScanMethod] = useState('');
    const [alternates, setAlternates] = useState([]);
    /* The printed-number reader is offered rather than run the first time on a
       device: it is a one-time download of a few megabytes, and a warehouse
       phone on a thin connection deserves to know that before it happens. Once
       it has been downloaded once, the reader runs by itself when the barcode
       cannot be read. */
    const [printedOffered, setPrintedOffered] = useState(false);
    const [printedBusy, setPrintedBusy] = useState(false);
    const [printedNote, setPrintedNote] = useState('');
    /* Did the on-device reader have its go in this session? The owner's rule
       for this screen: the ways that keep the photo on the phone come first,
       and the server read is the fallback for when those do not work. That is
       what this flag orders — after the printed read has been tried and has
       not produced a number, the server read stops being a quiet alternative
       and becomes the named next step. */
    const [printedTried, setPrintedTried] = useState(false);
    /* The live camera: 'off', 'starting', 'scanning', or 'refused' (no camera,
       no permission — the photo path then carries on as it always did). */
    const [liveState, setLiveState] = useState('off');
    const [liveNote, setLiveNote] = useState('');
    /* How many frames the loop has looked at without a read. A clean label
       takes one or two; a label somebody has drawn a pen across never reads at
       all, and the reader works hardest on exactly those frames. After a few
       seconds of that, the panel says so — and the photo path is right there. */
    const [liveStruggling, setLiveStruggling] = useState(false);
    /* The decoder download failed and has not succeeded yet — the panel says so
       rather than showing an endless "looking…". */
    const [decoderFailed, setDecoderFailed] = useState(false);
    /* The camera opened but has not produced a frame yet: on a phone this is
       usually the browser holding playback until a tap, and it is worth telling
       the person instead of letting them aim at a frozen box. */
    const [cameraStalled, setCameraStalled] = useState(false);
    /* Looks taken this session — small, live, and the number that turns "it does
       nothing" into a report I can act on. */
    const [looks, setLooks] = useState(0);

    const fileRef = useRef(null);
    const videoRef = useRef(null);
    const streamRef = useRef(null);
    const loopRef = useRef(null);
    const liveBusyRef = useRef(false);
    /* Every camera belongs to one scan and one scan only.
       ─────────────────────────────────────────────────────────────────────────
       The panel can be closed — or another scan started — while the camera is
       still warming up. The stream arrives afterwards, and a stream that arrives
       late belongs to nobody: the loop that would have used it never starts, so
       nothing stops it, and the camera stays live with the screen shut. On a
       phone that is a hot camera, a flat battery, and eventually a refused
       `getUserMedia` — the next scan would not open at all. So each request
       carries the epoch it was made in, and a late stream from a past epoch is
       stopped on arrival. (A warehouse scanning carton after carton taps the
       trigger and the X far faster than a camera warms up.) */
    const streamEpochRef = useRef(0);
    const warmTimerRef = useRef(null);
    const cameraOwnerRef = useRef({ id: Symbol('scanner'), release: null });
    /* A touch on the trigger starts the camera before the tap finishes — see
       prewarm() below. */
    const prewarmRef = useRef(0);
    /* Is the panel on screen? A promise resolves after the render that started
       it, so the closed-over `open` cannot be trusted for that question. */
    const openRef = useRef(false);
    /* One camera request at a time. Cleared when the request settles — NOT by
       stopLive(), which would make the guard useless (a second tap would sail
       straight through it and open a second camera, and the first stream, held by
       nobody, would stay live). */
    const cameraRequestRef = useRef(false);
    const detectorRef = useRef(null);
    const zxingRef = useRef(null);

    useEffect(() => {
        if ('BarcodeDetector' in window) {
            setBarcodeSupported(true);
            try {
                detectorRef.current = new window.BarcodeDetector();
            } catch {
                try {
                    detectorRef.current = new window.BarcodeDetector({
                        formats: ['code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'qr_code', 'itf', 'code_93', 'codabar', 'data_matrix', 'pdf417', 'aztec']
                    });
                } catch { setBarcodeSupported(false); }
            }
        }
    }, []);

    /* Open the camera as a live view and read frames as they arrive. */
    const openScanner = () => {
        setError(null);
        setPhoto(null);
        setDetected('');
        setLoading(false);
        setUsingAI(false);
        setScanMethod('');
        setAlternates([]);
        setPrintedOffered(false);
        setPrintedBusy(false);
        setPrintedNote('');
        setLiveNote('');
        setLiveStruggling(false);
        setDecoderFailed(false);
        setCameraStalled(false);
        setLooks(0);

        if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
            openPhotoInstead(tu('This phone cannot show a live camera here. Take a photo instead.'));
            return;
        }

        /* The panel is already open: a second tap does nothing. */
        if (openRef.current) return;
        openRef.current = true;

        /* Any camera warming for ANOTHER scanner on this page is let go — one
           camera per page, never two. Our own warm camera is exactly what we
           are here to use. */
        if (warmCameraOwner && warmCameraOwner.id !== cameraOwnerRef.current.id) {
            warmCameraOwner.release?.();
        }
        clearWarmTimer();

        const camera = usableStream();
        if (camera) {
            /* THE FAST PATH, and the one the desk thanks us for: the camera is
               already running from the last carton, so there is nothing to
               warm up. Straight to looking. */
            setOpen(true);
            setLiveState('scanning');
            return;
        }

        /* A double tap must not open two cameras: while one request is in
           flight the second tap is ignored, and the panel it opened is already
           on screen. */
        if (cameraRequestRef.current) {
            setOpen(true);
            setLiveState('starting');
            return;
        }

        setOpen(true);
        setLiveState('starting');
        cameraRequestRef.current = true;
        const epoch = streamEpochRef.current;

        /* Fetch the decoder while the camera is still warming up. Failure is
           silent: the reader asks for it again, and the photo path does not
           need it at all until a photo has to be decoded. */
        loadZxing().catch(() => {});

        navigator.mediaDevices.getUserMedia({
            audio: false,
            video: {
                facingMode: { ideal: 'environment' },
                /* 720p, not 1080p. Every pixel is drawn, turned and decoded on
                   the way to a number, and the label is read from a frame that
                   fills the view — not from the far corners of a cinema screen.
                   Asking for 1080p cost the phone start-up time and every look
                   after it (2.25× the pixels) for accuracy nobody gained. */
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
        }).then(stream => {
            cameraRequestRef.current = false;
            /* Late arrival: the panel was closed, or another scan began, while
               this camera was warming up. It is nobody's now — put it away
               rather than leaving it live behind a closed panel. */
            if (epoch !== streamEpochRef.current) {
                try { stream.getTracks?.().forEach(track => track.stop()); } catch { /* already gone */ }
                return;
            }
            streamRef.current = stream;
            /* The panel was closed while this camera was warming up. The camera
               is not an orphan any more — it is kept warm for the tap that is
               likely seconds away, and let go on the same timer as any other. */
            if (!openRef.current) { pauseLive(); return; }
            /* Continuous focus where the phone offers it: a warehouse camera
               hunts for focus for the first half-second, and a locked lens
               would read nothing at arm's length. */
            try {
                const track = stream.getVideoTracks?.()[0];
                const modes = track?.getCapabilities?.().focusMode;
                if (Array.isArray(modes) && modes.includes('continuous')) {
                    track.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(() => {});
                }
            } catch { /* not offered on this phone */ }
            setLiveState('scanning');
        }).catch((error) => {
            cameraRequestRef.current = false;
            if (epoch !== streamEpochRef.current) return;   // the panel is long gone
            /* Say WHICH door closed. A blocked camera and a phone without one
               look identical to the person holding it, and only one of them is
               something they can fix themselves — the live scanner was dead for
               a day on this platform because a `camera=()` header refused
               getUserMedia before the browser ever asked, and the screen could
               only say "the camera did not open". */
            const name = error?.name || '';
            const note = name === 'NotAllowedError'
                ? tu('Camera access is blocked in your browser settings for this site. Allow it, or take a photo instead.')
                : name === 'NotFoundError' || name === 'DevicesNotFoundError'
                    ? tu('No camera is available to this page. Take a photo instead.')
                    : tu('The camera did not open. Take a photo instead.');

            openPhotoInstead(note);
        });
    };

    /* The photo path, unchanged: the phone's own camera app, then the ladder. */
    const openPhotoInstead = (note = '') => {
        /* The phone's own camera app is about to open; holding the camera here
           can stop it opening at all, so this one really lets go. */
        releaseCamera();
        setLiveState('off');
        setLiveNote(note);
        fileRef.current?.click();
    };

    /** The camera is running and its picture is real. */
    const usableStream = () => {
        const stream = streamRef.current;
        if (!stream) return null;
        const live = (stream.getVideoTracks?.() || []).some(track => track.readyState === 'live');
        if (!live) { streamRef.current = null; return null; }
        return stream;
    };

    const clearWarmTimer = () => {
        if (warmTimerRef.current) { clearTimeout(warmTimerRef.current); warmTimerRef.current = null; }
    };

    /**
     * The looking stops; the camera stays ready for the next carton.
     *
     * Called when a scan ends (the read itself, the X, or handing the number
     * over). The warm window is what makes the NEXT scan start instantly, so the
     * desk is not paying camera start-up for every carton — see CAMERA_WARM_MS.
     */
    const pauseLive = () => {
        if (loopRef.current) { clearTimeout(loopRef.current); loopRef.current = null; }
        liveBusyRef.current = false;
        setLiveState('off');

        if (!usableStream()) { streamRef.current = null; return; }
        cameraOwnerRef.current.release = releaseCamera;
        warmCameraOwner = cameraOwnerRef.current;
        clearWarmTimer();
        const warmMs = (typeof window !== 'undefined' && Number(window.__SPANHAUL_CAMERA_WARM_MS__)) || CAMERA_WARM_MS;
        warmTimerRef.current = setTimeout(() => releaseCamera(), warmMs);
    };

    /**
     * Put the camera away — for real. This is what keeps the promise the owner
     * cares about ("no camera running behind a closed panel"): the stream is
     * stopped and the phone's camera indicator goes out.
     */
    const releaseCamera = () => {
        clearWarmTimer();
        /* Anything still arriving is now from a past scan and must be stopped. */
        streamEpochRef.current += 1;
        if (loopRef.current) { clearTimeout(loopRef.current); loopRef.current = null; }
        liveBusyRef.current = false;
        try { streamRef.current?.getTracks?.().forEach(track => track.stop()); } catch { /* already gone */ }
        streamRef.current = null;
        if (warmCameraOwner && warmCameraOwner.id === cameraOwnerRef.current.id) warmCameraOwner = null;
        setLiveState('off');
    };

    /**
     * A finger landing on the trigger, before the tap completes.
     *
     * getUserMedia is the slowest thing in this screen. Starting it on the way
     * down, instead of on the click, buys the camera the 60–150 ms the finger is
     * still deciding — small, free, and it is the first scan of a session that
     * needs it most.
     */
    const prewarm = () => {
        if (openRef.current || cameraRequestRef.current || usableStream()) return;
        const now = Date.now();
        if (now - prewarmRef.current < 1500) return;   // one attempt per touch
        prewarmRef.current = now;

        if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) return;
        cameraRequestRef.current = true;
        const epoch = streamEpochRef.current;
        navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } } })
            .then(stream => {
                cameraRequestRef.current = false;
                if (epoch !== streamEpochRef.current) {
                    try { stream.getTracks?.().forEach(track => track.stop()); } catch { /* gone */ }
                    return;
                }
                streamRef.current = stream;
                /* The tap has landed and the panel is waiting for this camera:
                   hand it over and start looking. */
                if (openRef.current) { setLiveState('scanning'); return; }
                /* Nobody opened the panel: keep it warm for the tap that is
                   about to arrive, and let it go if the finger wandered off. */
                pauseLive();
            })
            .catch(() => { cameraRequestRef.current = false; });
    };

    const close = () => {
        openRef.current = false;
        pauseLive();
        setOpen(false);
        setLiveNote('');
        setPhoto(null);
        setDetected('');
        setLoading(false);
        setError(null);
        setUsingAI(false);
        setScanMethod('');
        setAlternates([]);
        setPrintedOffered(false);
        setPrintedBusy(false);
        setPrintedNote('');
    };

    /* One reader, built once, shared with the harness that tests it against
       real receiving photographs (preview/carton-reader). The library is still
       fetched only when a photo actually has to be decoded. */
    /* Whether this device has already paid the one-time download. Kept in the
       browser, not the app: it is a fact about this phone's cache, not about
       the person or the company. */
    const PRINTED_USED = 'spanhaul_printed_reader_used';
    const printedUsedBefore = () => { try { return localStorage.getItem(PRINTED_USED) === '1'; } catch { return false; } };
    const rememberPrinted = () => { try { localStorage.setItem(PRINTED_USED, '1'); } catch {} };

    const labelReaderRef = useRef(null);

    /* The decoder is a separate download (about 110 kB compressed) and it used
       to start arriving at the moment of the FIRST LOOK — so on a phone the
       first scan of a session waited on the network before it could decode
       anything. The owner, chasing exactly this: *"Barcode reading by itself
       doesn't read faster."* The download now starts when the scanner opens, in
       parallel with the camera warming up, and the promise is kept in the ref
       the component already had for it. */
    const loadZxing = () => {
        if (!zxingRef.current) {
            zxingRef.current = import('@zxing/library').then((mod) => {
                /* If an earlier look had reported a problem, the arrival settles
                   it: the panel stops saying the reader could not be downloaded. */
                setDecoderFailed(false);
                return mod;
            }).catch((error) => {
                /* A rejected memoized promise is a promise for ever: the first
                   failed download would have meant that phone could never decode
                   anything for the rest of the session, and the screen would go
                   on saying "looking…". Clearing it lets the next look try
                   again, and the panel says what happened. */
                zxingRef.current = null;
                setDecoderFailed(true);
                throw error;
            });
        }
        return zxingRef.current;
    };

    const labelReader = () => {
        if (!labelReaderRef.current) {
            labelReaderRef.current = createLabelReader({
                loadZxing,
                /* A download that has not arrived in ten seconds is reported as
                   the failure it is, rather than left as a silent pause in the
                   looking: the panel then says so and offers the photo path. */
                onDecoderProblem: () => setDecoderFailed(true),
            });
        }
        return labelReaderRef.current;
    };

    /* The printed-number reader: the same idea, for labels a pen has been drawn
       across. The library is fetched on first use and cached; the reading itself
       never leaves the phone. */
    const printedRef = useRef(null);
    const printedReader = () => {
        if (!printedRef.current) printedRef.current = createPrintedReader({
            loadTesseract: async () => await import('tesseract.js'),
        });
        return printedRef.current;
    };

    /* Read the numbers printed on the label, on this phone.
       Nothing is sent anywhere: the model and the engine were fetched once, from
       our own address, and the frame is read on the device. */
    const readPrintedNumber = async () => {
        if (!photo) return;
        setPrintedBusy(true);
        setPrintedOffered(false);
        setPrintedTried(true);
        setError(null);
        setPrintedNote('');
        try {
            const img = new Image();
            img.src = photo;
            await new Promise((res, rej) => { img.onload = res; img.onerror = rej; });

            const outcome = await printedReader().read(img);
            rememberPrinted();

            if (outcome?.confident) {
                /* Two passes of different sizes agreed on this number, so it is
                   filled in. The receiver still confirms it with "Use this
                   number" — and the photo is right there to check against. */
                setDetected(outcome.confident);
                setScanMethod('printed-digits');
                setPrintedNote(tu('Read from the printed number on the label.'));
                setAlternates(outcome.candidates.filter(c => c.tracking !== outcome.confident).map(c => c.tracking));
            } else if (outcome?.candidates?.length) {
                /* Nothing agreed. Every plausible number is offered, and the
                   receiver decides — a near-miss on a label is worse than a
                   blank, so nothing is filled in on their behalf. */
                setAlternates(outcome.candidates.map(c => c.tracking));
                setPrintedNote(tu('Check this against the label.'));
            } else {
                setError(tu('Could not read tracking. Type manually.'));
                setPrintedNote(tu('Nothing read on this phone. The server read is below.'));
            }
        } catch {
            setError(tu('Could not read tracking. Type manually.'));
            setPrintedNote(tu('Nothing read on this phone. The server read is below.'));
        } finally {
            setPrintedBusy(false);
        }
    };

    const handleFile = async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        setError(null);
        setLoading(true);
        setOpen(true);
        setPhoto(null);
        setDetected('');
        setUsingAI(false);
        setPrintedTried(false);
        setScanMethod('phone-native');

        const fileReader = new FileReader();
        fileReader.onload = async () => {
            const dataUrl = fileReader.result;
            try {
                const originalImg = new Image();
                originalImg.src = dataUrl;
                await new Promise(res => { originalImg.onload = res; originalImg.onerror = res; });

                const canvas = document.createElement('canvas');
                const maxW = 1920;
                let w = originalImg.width, h = originalImg.height;
                if (w > maxW) { h = h * (maxW / w); w = maxW; }
                canvas.width = w; canvas.height = h;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(originalImg, 0, 0, w, h);
                const compressed = canvas.toDataURL('image/jpeg', 0.85);
                setPhoto(compressed);

                /* The ladder: the device's own detector, then the library, up
                   and turned and doubled — the reading the real cartons need. */
                setScanMethod('reading');
                let found = await labelReader().read(originalImg);
                if (!found) {
                    const compressedImg = new Image();
                    compressedImg.src = compressed;
                    await new Promise(res => { compressedImg.onload = res; compressedImg.onerror = res; });
                    found = await labelReader().read(compressedImg);
                }
                if (found) {
                    setDetected(found.tracking);
                    setScanMethod(found.method);
                    /* A frame can carry more than one number — a wide photo holds
                       two labels, or a QR beside the barcode. Start with the first
                       plausible read and let the reader switch if it is the wrong
                       one, rather than making them scan again. */
                    setAlternates((found.alt || []).map(hit => hit.tracking));
                    setLoading(false);
                    return;
                }

                /* The barcode is unreadable — which, on a real carton, usually
                   means somebody has written across it. The numbers printed
                   under it are read next. */
                setScanMethod('none');
                setError(tu('No barcode found.') + ' ' + tu('Move closer, good light, fill screen with barcode.'));
                setLoading(false);
                setPrintedOffered(true);
                /* The caller may have a use for a photograph with no barcode on
                   it — at the receiving desk it is very often a page of a
                   packing list, and it is the desk's own photo of their own
                   paper. Optional: with no handler this is exactly as before. */
                if (typeof onPhotoUnread === 'function') onPhotoUnread(compressed);
                if (printedUsedBefore()) await readPrintedNumber();
            } catch {
                setPhoto(dataUrl);
                setLoading(false);
                setError(tu('Scan failed. Try again with clearer photo.'));
                if (typeof onPhotoUnread === 'function') onPhotoUnread(dataUrl);
            }
        };
        fileReader.readAsDataURL(file);
        e.target.value = '';
    };

    const tryAiOcr = async () => {
        if (!photo) return;
        setUsingAI(true);
        setLoading(true);
        setError(null);
        setScanMethod('server-read');
        try {
            const response = await fetch(route('receive.tracking-ocr'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ image: photo }),
            });
            const data = await response.json();
            if (response.ok && data.tracking && data.tracking !== 'NO TRACKING' && data.tracking !== 'NOTRACKING') {
                setDetected(data.tracking);
            } else {
                setError(data.error || tu('Could not read tracking. Type manually.'));
            }
        } catch (e) {
            setError(tu('Server read failed. Type manually.'));
        } finally {
            setLoading(false);
            setUsingAI(false);
        }
    };

    /* ── the live loop ─────────────────────────────────────────────────────
       One pass per look, cheapest and most likely first, and NO pause between
       looks: the moment a look finishes the next one starts on the current
       frame. The old loop slept 500 ms after every look on a phone without the
       native detector, and every look carried the whole cost of the photo
       ladder — which is why it did not feel instant. The owner said so:
       *"Barcode reading by itself doesn't read faster."*

       Now a look is tens of milliseconds (see LIVE_PASSES in labelDecode.js for
       the measurements and the order), so the loop only has to keep the frames
       coming and stop the moment a number lands. */
    useEffect(() => {
        if (!open || liveState !== 'scanning') return undefined;

        const video = videoRef.current;
        if (video && streamRef.current) {
            /* Only on a CHANGE. Assigning the same stream again makes the
               element load it afresh — readyState drops and the picture has to
               come back, which measured as 456 ms between taps. The element
               already holds this camera; leave it alone. */
            if (video.srcObject !== streamRef.current) video.srcObject = streamRef.current;
            if (video.paused) video.play?.().catch(() => {});
        }

        const hasDeviceDetector = typeof window !== 'undefined' && 'BarcodeDetector' in window;
        /* A screen refresh between looks, not a sleep. This was 60 ms — four
           frames of doing nothing between looks — which by itself made the read
           feel like a quarter of a second even when the detector answered at
           once. One frame is enough for the live view to repaint; the decoder
           yields at the end of every look anyway. */
        const interval = hasDeviceDetector ? 16 : 0;
        const startedAt = Date.now();
        let stopped = false;
        let barrenFrames = 0;
        let lookCount = 0;

        const tick = async () => {
            if (stopped) return;
            const el = videoRef.current;

            /* A camera that opened but never produced a frame. `readyState` 2 is
               "there is a picture"; below it the video is still black, and no
               amount of aiming will read anything. Chrome on Android sometimes
               holds playback until something nudges it, so nudge, and if it
               still says nothing, say so. */
            if (el && el.readyState < 2) {
                barrenFrames += 1;
                if (barrenFrames === 20) { try { el.play?.(); } catch { /* nothing to do */ } }
                if (barrenFrames > 60) setCameraStalled(true);
            } else if (el && barrenFrames) {
                barrenFrames = 0;
                setCameraStalled(false);
            }

            if (el && el.readyState >= 2 && !liveBusyRef.current) {
                liveBusyRef.current = true;
                /* The hint is about TIME, not about how many looks went by: with
                   the fast loop there are twenty looks a second, so counting
                   looks would shout "no barcode" long before a person has had a
                   chance to aim. Four seconds of genuinely trying. */
                if (Date.now() - startedAt > 4000) setLiveStruggling(true);
                try {
                    const found = await labelReader().readLive(el);
                    lookCount += 1;
                    /* The FIRST look is shown at once — a counter that is still
                       at zero while somebody aims is the "it does nothing" the
                       owner reported — and after that every fourth look, which
                       is often enough to watch it working and rare enough that
                       the panel is not re-rendering twenty times a second on a
                       cheap phone. */
                    if (lookCount === 1 || lookCount % 4 === 0) setLooks(lookCount);
                    if (found && !stopped) {
                        /* Freeze the frame that worked: it is the package's
                           reference photo, and it is what the receiver checks
                           the number against. */
                        setPhoto(snapshotFrame(el));
                        setDetected(found.tracking);
                        setScanMethod(found.method);
                        setAlternates((found.alt || []).map(hit => hit.tracking));
                        setLoading(false);
                        try { navigator.vibrate?.(60); } catch { /* no haptics */ }
                        /* The camera stays warm for the next carton. */
                        pauseLive();
                        return;
                    }
                } catch { /* keep looking */ }
                liveBusyRef.current = false;
            }

            if (!stopped) loopRef.current = setTimeout(tick, interval);
        };

        /* Look at once. The tick itself checks whether there is a picture yet
           and keeps trying, so there is nothing to wait for here — and when the
           camera is warm from the last carton the first look is the same frame
           the person is already aiming. */
        loopRef.current = setTimeout(tick, 0);

        return () => {
            stopped = true;
            if (loopRef.current) { clearTimeout(loopRef.current); loopRef.current = null; }
        };
    }, [open, liveState]);

    /* Leaving the screen, or the phone, lets the camera go. The bottom bar's
       scanner lives in the layout and survives navigation inside the app, so the
       camera it keeps warm is let go when the tab is hidden or the screen locks
       — not when a person moves between pages. */
    useEffect(() => {
        const onHidden = () => { if (document.visibilityState === 'hidden') releaseCamera(); };
        document.addEventListener('visibilitychange', onHidden);
        return () => {
            document.removeEventListener('visibilitychange', onHidden);
            releaseCamera();
        };
    }, []);

    /* The frame, as a JPEG, scaled the way a photo would be. */
    const snapshotFrame = (video) => {
        try {
            const maxW = 1600;
            const w = video.videoWidth || 1280;
            const h = video.videoHeight || 720;
            const scale = Math.min(1, maxW / w);
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(w * scale);
            canvas.height = Math.round(h * scale);
            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            return canvas.toDataURL('image/jpeg', 0.85);
        } catch {
            return null;
        }
    };

    /* The number is what the reader needs next; on a small screen it must not
       appear off-screen. scrollIntoView on the nearest scrollable ancestor. */
    useEffect(() => {
        if (detected && detectedRef.current) {
            detectedRef.current.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
    }, [detected]);

    /* A second scan starts at the top of the panel, not where the last one left off. */
    useEffect(() => {
        if (open && modalRef.current) modalRef.current.scrollTop = 0;
    }, [open]);

    /* Auto-search with a one-second hold. A number the camera read is searched
       after a second, unless the worker taps Cancel in that second, so a misread
       label is caught before it reaches the search. Typed numbers never auto-search. */
    useEffect(() => {
        if (!listenOpenEvent) return undefined;
        const handler = () => openScanner();
        window.addEventListener("spanhaul:open-receive-scanner", handler);
        return () => window.removeEventListener("spanhaul:open-receive-scanner", handler);
    }, [listenOpenEvent]);

    const applyRef = useRef(null);
    const typedRef = useRef(null);
    const [holdFor, setHoldFor] = useState('');
    const [holding, setHolding] = useState(false);

    const apply = () => {
        if (detected && onDetected) {
            onDetected({ tracking: detected, photo: photo, method: scanMethod });
        }
        close();
    };

    useEffect(() => { applyRef.current = apply; });

    useEffect(() => {
        const value = detected;
        if (!value || value.length < 8 || holdFor === value || typedRef.current === value) {
            setHolding(false);
            return undefined;
        }
        setHolding(true);
        const timer = setTimeout(() => {
            setHolding(false);
            if (applyRef.current) applyRef.current();
        }, 1000);
        return () => clearTimeout(timer);
    }, [detected, holdFor]);

    return (
        <>
            {renderTrigger
                /* The finger landing on the trigger starts the camera, so the
                   tap itself is not waiting for it — see prewarm(). The wrapper
                   only listens; the button keeps its own click. */
                ? <span style={{display:'contents'}} onPointerDown={prewarm} onTouchStart={prewarm}>
                      {renderTrigger({ open: openScanner })}
                  </span>
                : <div style={{display:'flex', gap:8, alignItems:'center'}}>
                      <button type="button" className="btn btn-primary btn-sm" onClick={openScanner} onPointerDown={prewarm} onTouchStart={prewarm} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                          <ScanLine size={14} /> {tu('Scan label')} <Camera size={12} />
                      </button>
                  </div>}
            <input ref={fileRef} type="file" accept="image/*" capture="environment" style={{display:'none'}} onChange={handleFile} />

            {/* The reader may have opened this from the bottom bar, and that bar is
                blurred (`backdrop-filter`), which makes it the containing block for
                anything `position: fixed` inside it: the panel would be anchored to
                the 72px bar, its lower half below the screen and its buttons out of
                reach. A portal puts the overlay on <body>, where fixed means the
                screen — whatever it was opened from. */}
            {typeof document !== 'undefined' && createPortal(
                /* Rendered even while closed — hidden — for one reason: the
                   <video> inside it must keep its camera. Unmounting the panel
                   on close would rebuild the video on the next scan and cost
                   more than the warm camera saves. Nothing in it is reachable
                   while hidden: display:none takes it out of the page. */
                <div className="mark-camera-overlay" style={open ? undefined : { display: 'none' }}>
                    <div className="mark-camera-modal" ref={modalRef}>
                        <div className="mark-camera-head">
                            <strong><ScanLine size={16} /> {tu('Scan courier label')}</strong>
                            <button onClick={close}><X size={16} /></button>
                        </div>

                        <div className="mark-camera-result">
                            {/* The live view. No shutter, no camera app: the
                                loop above reads frames as they arrive and this
                                is what the receiver aims. */}
                            {/* NOT unmounted when a scan ends — hidden.
                                A <video> that is thrown away and rebuilt pays
                                the whole cost of attaching to the camera again
                                (measured: ~500 ms), which would throw away
                                everything the warm camera bought. Hidden, it
                                keeps its picture and the next scan is looking
                                within a few frames. */}
                            {(
                                <div className="scan-live" style={(!photo && (liveState === 'starting' || liveState === 'scanning')) ? undefined : { display: 'none' }}>
                                    <video
                                        ref={videoRef}
                                        className="scan-live-video"
                                        playsInline
                                        muted
                                        autoPlay
                                    />
                                    <div className="scan-live-frame" aria-hidden="true" />
                                    <div className="scan-live-status">
                                        {liveState === 'starting'
                                            ? <>{tu('Starting camera…')}</>
                                            : cameraStalled
                                                ? <><span className="scan-live-dot" />{tu('The camera has not started sending a picture yet…')}</>
                                                : <><span className="scan-live-dot" />{tu('Looking for a barcode — it reads by itself')}{looks > 0 ? ` · ${looks}` : ''}</>}
                                    </div>
                                    <p className="scan-live-hint">
                                        {decoderFailed
                                            ? tu('The reader could not be downloaded. Tap Try again, or take a photo instead — the photo reader is already on the phone.')
                                            : cameraStalled
                                                ? tu('The camera opened but is not sending a picture. Tap Take a photo instead — that always works.')
                                                : liveStruggling
                                                    ? tu('Nothing yet. Hold the barcode inside the frame and keep the phone steady — or take a photo instead.')
                                                    : tu('Hold the barcode inside the frame. Keep the phone steady; no need to press anything.')}
                                    </p>
                                    {decoderFailed && (
                                        <button
                                            type="button"
                                            className="btn btn-primary btn-sm"
                                            onClick={() => { setDecoderFailed(false); loadZxing().catch(() => {}); }}
                                            style={{width: '100%', minHeight: 44, marginTop: 8}}
                                        >
                                            {tu('Try again')}
                                        </button>
                                    )}
                                    <button
                                        type="button"
                                        className="btn btn-secondary btn-sm"
                                        onClick={() => openPhotoInstead(tu('Photo mode: the picture is read on this phone.'))}
                                        style={{width: '100%', minHeight: 44, marginTop: 8}}
                                    >
                                        <Camera size={14} /> {tu('Take a photo instead')}
                                    </button>
                                </div>
                            )}

                            {liveState === 'off' && liveNote && (
                                <div className="scan-live-note">{liveNote}</div>
                            )}

                            {photo && (
                                <img
                                    src={photo}
                                    alt={tu("Label")}
                                    style={{
                                        width: '100%', borderRadius: 8, objectFit: 'contain', background: '#000',
                                        /* While reading, the photo is the point. Once the number is
                                           there, it becomes a thumbnail: on a phone the field and the
                                           "Use this number" button have to be reachable without scrolling. */
                                        maxHeight: detected ? 'min(16vh, 120px)' : 'min(34vh, 300px)',
                                    }}
                                />
                            )}
                            {!photo && liveState === 'off' && (
                                <div style={{width:'100%', height:200, background:'#F0ECE3', borderRadius:8, display:'grid', placeItems:'center', color:'#6F767D', fontSize: 15}}>
                                    {loading ? tu('Loading photo…') : tu('No image')}
                                </div>
                            )}

                            {loading && <div style={{marginTop:10, fontSize: 15, color:'#55657d'}}>{usingAI ? tu('Reading…') : tu('Scanning…')}</div>}
                            {printedBusy && <div style={{marginTop:10, fontSize: 15, color:'#55657d'}}>{tu('Reading the printed number on this phone…')}</div>}
                            {detected && <div style={{marginTop:8, fontSize: 15, color:'#0a8f63', fontWeight:600}}>✓ {detected}</div>}
                            {printedNote && <div style={{marginTop:6, fontSize: 14, color:'#55657d'}}>{printedNote}</div>}
                            {error && <div className="ai-error-clean" style={{marginTop:10, fontSize: 15, whiteSpace:'pre-wrap'}}><AlertTriangle size={14} /> {error}</div>}

                            <div className="mark-detected" ref={detectedRef} style={{marginTop:12}}>
                                <label>{tu('Tracking number')}</label>
                                <input value={detected} onChange={e => { const v = e.target.value.toUpperCase().replace(/[^A-Z0-9]/g,''); typedRef.current = v; setDetected(v); }} placeholder="e.g. 773429255526095" style={{width:'100%', height:42, padding:'0 12px', border:'1px solid #DCD4C6', borderRadius:8, marginTop:6, fontFamily:'monospace', fontSize: 16, fontWeight:700}} />
                                {/* A wide photo can carry two labels, or a QR beside
                                    the barcode. If the first read is the wrong one,
                                    the others found in the same frame are one tap
                                    away — no rescanning. Numbers only, so there is
                                    nothing here to translate. */}
                                {alternates.length > 0 && (
                                    <div style={{display:'flex', gap:6, flexWrap:'wrap', marginTop:8}}>
                                        {alternates.filter(n => n !== detected).map(n => (
                                            <button
                                                key={n}
                                                type="button"
                                                className="btn btn-secondary btn-sm"
                                                aria-label={`${tu('Tracking number')}: ${n}`}
                                                onClick={() => setDetected(n)}
                                                style={{fontFamily:'monospace', fontWeight:700}}
                                            >{n}</button>
                                        ))}
                                    </div>
                                )}
                                <small style={{fontSize: 14.5, color:'#6F767D', marginTop:6, display:'block'}}>
                                    {tu('Photo will be saved with package as reference.')}
                                </small>
                            </div>

                            {holding && (
                                <div role="status" style={{display:'flex', alignItems:'center', justifyContent:'space-between', gap:10, marginTop:10, padding:'10px 12px', background:'#EEF5FB', border:'1px solid #D6E6F4', borderRadius:10}}>
                                    <span style={{fontSize:15}}>{tu('Searching')} <strong>{detected}</strong> {tu('in 1 second')}</span>
                                    <button type="button" className="btn btn-secondary" onClick={() => { setHoldFor(detected); setHolding(false); }}>{tu('Cancel')}</button>
                                </div>
                            )}
                            <div style={{display:'flex', gap:8, marginTop:12, flexWrap:'wrap'}}>
                                <button className="btn btn-secondary" onClick={openScanner} style={{flex:1}}><ScanLine size={14} /> {tu('Scan another')}</button>
                                <button className="btn btn-primary" onClick={apply} disabled={!detected || detected.length < 8} style={{flex:1}}><Check size={14} /> {tu('Use this number')}</button>
                            </div>

                            {/* Two ways forward when the barcode is ruined, and both
                                say what they cost. The first reads the printed
                                numbers on this phone and sends nothing; it is
                                offered rather than performed the first time,
                                because it is a one-time download of a few
                                megabytes. The second is the server read, and it
                                says plainly that the photo goes with it. */}
                            {!detected && printedOffered && (
                                <div style={{marginTop:8, padding:'10px 12px', border:'1px solid #E7E1D5', borderRadius:8, background:'#FBF9F5'}}>
                                    <button type="button" className="btn btn-primary btn-sm" onClick={readPrintedNumber} disabled={printedBusy || loading || !photo} style={{width:'100%', minHeight:44, display:'flex', alignItems:'center', justifyContent:'center', gap:6}}>
                                        <ScanLine size={13} /> {tu('Read the printed number')}
                                    </button>
                                    <small style={{display:'block', marginTop:6, fontSize: 14, color:'#6F767D'}}>{tu('On this phone. First use downloads about 7 MB.')}</small>
                                </div>
                            )}

                            {/* The fallback, and it says what it is. Once the
                                on-device reads have had their go and found
                                nothing, this is the named next step rather
                                than a quiet alternative below the fold. */}
                            {!detected && (printedTried || !printedOffered) && (
                                <div style={{marginTop:8, padding: printedTried ? '10px 12px' : 0, border: printedTried ? '1px solid #E7E1D5' : 0, borderRadius:8, background: printedTried ? '#FBF9F5' : 'transparent'}}>
                                    {printedTried && (
                                        <strong style={{display:'block', marginBottom:6, fontSize: 14.5}}>{tu('Read it on the server instead')}</strong>
                                    )}
                                    <button type="button" className={printedTried ? 'btn btn-primary btn-sm' : 'btn btn-secondary btn-sm'} onClick={tryAiOcr} disabled={loading || printedBusy || !photo} style={{width:'100%', minHeight:44, display:'flex', alignItems:'center', justifyContent:'center', gap:6}}>
                                        <Zap size={13} /> {tu('Read it on the server')}
                                    </button>
                                    <small style={{display:'block', marginTop:6, fontSize: 14, color:'#6F767D', textAlign:'center'}}>{tu('This sends the photo to Spanhaul.')}</small>
                                </div>
                            )}

                            <button type="button" className="btn btn-secondary btn-sm" onClick={close} style={{width:'100%', marginTop:8}}>{tu('Close')}</button>
                        </div>
                    </div>
                </div>,
                document.body,
            )}
        </>
    );
}
