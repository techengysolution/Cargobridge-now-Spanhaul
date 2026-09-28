import { Camera, Check, ScanLine, X, AlertTriangle, Zap } from 'lucide-react';
import { useRef, useState, useEffect } from 'react';
import { createPortal } from 'react-dom';
import { tu } from '@/Hooks/useI18n';
import { createLabelReader } from '@/lib/labelDecode';
/**
 * Reads the courier tracking number off a carton label.
 *
 * The camera opens the instant a control using this component is tapped, so the
 * component is light enough to sit in the bottom bar of every page: the barcode
 * library is fetched only when a photo actually has to be decoded, which is long
 * after the tap. Pass `renderTrigger` to drive it from your own button —
 * `renderTrigger={({ open }) => <button onClick={open}>…</button>}` — and the
 * camera still opens on the first tap, because the tap is what opens it.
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

    const fileRef = useRef(null);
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

    const openScanner = () => {
        setError(null);
        setPhoto(null);
        setDetected('');
        setLoading(false);
        setUsingAI(false);
        setScanMethod('');
        setAlternates([]);
        fileRef.current?.click();
    };

    const close = () => {
        setOpen(false);
        setPhoto(null);
        setDetected('');
        setLoading(false);
        setError(null);
        setUsingAI(false);
        setScanMethod('');
        setAlternates([]);
    };

    /* One reader, built once, shared with the harness that tests it against
       real receiving photographs (preview/carton-reader). The library is still
       fetched only when a photo actually has to be decoded. */
    const labelReaderRef = useRef(null);
    const labelReader = () => {
        if (!labelReaderRef.current) {
            labelReaderRef.current = createLabelReader({
                loadZxing: async () => await import('@zxing/library'),
            });
        }
        return labelReaderRef.current;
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

                setScanMethod('none');
                setError(tu('No barcode found.') + ' ' + tu('Move closer, good light, fill screen with barcode.'));
                setLoading(false);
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
        setScanMethod('ai-gemini');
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
            setError(e.message || tu('AI scan failed'));
        } finally {
            setLoading(false);
            setUsingAI(false);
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
                            {!photo && (
                                <div style={{width:'100%', height:200, background:'#F0ECE3', borderRadius:8, display:'grid', placeItems:'center', color:'#6F767D', fontSize: 15}}>
                                    {loading ? tu('Loading photo…') : tu('No image')}
                                </div>
                            )}

                            {loading && <div style={{marginTop:10, fontSize: 15, color:'#55657d'}}>{usingAI ? tu('Reading…') : tu('Scanning…')}</div>}
                            {detected && <div style={{marginTop:8, fontSize: 15, color:'#0a8f63', fontWeight:600}}>✓ {detected}</div>}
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
                                <button className="btn btn-secondary" onClick={openScanner} style={{flex:1}}><Camera size={14} /> {tu('Scan another')}</button>
                                <button className="btn btn-primary" onClick={apply} disabled={!detected || detected.length < 8} style={{flex:1}}><Check size={14} /> {tu('Use this number')}</button>
                            </div>

                            {!detected && (
                                <button type="button" className="btn btn-secondary btn-sm" onClick={tryAiOcr} disabled={loading || !photo} style={{width:'100%', marginTop:8, display:'flex', alignItems:'center', justifyContent:'center', gap:6}}>
                                    <Zap size={12} /> {tu('Try AI scan')}
                                </button>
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
