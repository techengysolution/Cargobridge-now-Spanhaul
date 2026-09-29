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
export default function TrackingLabelScanner({ onDetected, renderTrigger = null }) {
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

        /* A double tap must not open two cameras: while one request is in
           flight the second tap is ignored, and the panel it opened is already
           on screen. */
        if (cameraRequestRef.current) return;

        /* A camera from a previous scan goes before a new one is asked for. */
        stopLive();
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
                width: { ideal: 1920 },
                height: { ideal: 1080 },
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
        stopLive();
        setLiveState('off');
        setLiveNote(note);
        fileRef.current?.click();
    };

    /* Put the camera away. Called on every exit, including unmount: a stream
       left running keeps the camera light on and drains the battery. */
    const stopLive = () => {
        /* Anything still arriving is now from a past scan and must be stopped. */
        streamEpochRef.current += 1;
        if (loopRef.current) { clearTimeout(loopRef.current); loopRef.current = null; }
        liveBusyRef.current = false;
        try { streamRef.current?.getTracks?.().forEach(track => track.stop()); } catch {}
        streamRef.current = null;
        setLiveState('off');
    };

    const close = () => {
        stopLive();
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
                if (printedUsedBefore()) await readPrintedNumber();
            } catch {
                setPhoto(dataUrl);
                setLoading(false);
                setError(tu('Scan failed. Try again with clearer photo.'));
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
            video.srcObject = streamRef.current;
            video.play?.().catch(() => {});
        }

        const hasDeviceDetector = typeof window !== 'undefined' && 'BarcodeDetector' in window;
        /* A screen refresh between looks, not a sleep: enough for the live view
           to repaint on the cheap path, and no artificial wait at all when the
           decoder is doing the work (it yields at the end of every look). */
        const interval = hasDeviceDetector ? 60 : 0;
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
                        stopLive();
                        return;
                    }
                } catch { /* keep looking */ }
                liveBusyRef.current = false;
            }

            if (!stopped) loopRef.current = setTimeout(tick, interval);
        };

        /* The stream is attached above; look at the first frame as soon as
           there is one, not a fifth of a second later. */
        loopRef.current = setTimeout(tick, 40);

        return () => {
            stopped = true;
            if (loopRef.current) { clearTimeout(loopRef.current); loopRef.current = null; }
        };
    }, [open, liveState]);

    /* Leaving the screen with the camera on would keep the light on. */
    useEffect(() => () => stopLive(), []);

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

    const apply = () => {
        if (detected && onDetected) {
            onDetected({ tracking: detected, photo: photo, method: scanMethod });
        }
        close();
    };

    return (
        <>
            {renderTrigger
                ? renderTrigger({ open: openScanner })
                : <div style={{display:'flex', gap:8, alignItems:'center'}}>
                      <button type="button" className="btn btn-primary btn-sm" onClick={openScanner} style={{display:'inline-flex', alignItems:'center', gap:6}}>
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
            {open && typeof document !== 'undefined' && createPortal(
                <div className="mark-camera-overlay">
                    <div className="mark-camera-modal" ref={modalRef}>
                        <div className="mark-camera-head">
                            <strong><ScanLine size={16} /> {tu('Scan courier label')}</strong>
                            <button onClick={close}><X size={16} /></button>
                        </div>

                        <div className="mark-camera-result">
                            {/* The live view. No shutter, no camera app: the
                                loop above reads frames as they arrive and this
                                is what the receiver aims. */}
                            {(liveState === 'starting' || liveState === 'scanning') && !photo && (
                                <div className="scan-live">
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
                                <input value={detected} onChange={e => setDetected(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g,''))} placeholder="e.g. 773429255526095" style={{width:'100%', height:42, padding:'0 12px', border:'1px solid #DCD4C6', borderRadius:8, marginTop:6, fontFamily:'monospace', fontSize: 16, fontWeight:700}} />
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
