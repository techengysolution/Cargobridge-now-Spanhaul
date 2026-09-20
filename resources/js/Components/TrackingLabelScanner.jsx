import { Camera, Check, ScanLine, Upload, X, AlertTriangle, Zap } from 'lucide-react';
import { useRef, useState, useEffect } from 'react';
import { tu } from '@/Hooks/useI18n';
import { BrowserMultiFormatReader } from '@zxing/library';

/**
 * TrackingLabelScanner — phone-native first, ZXing JS fallback, AI last
 * - Upload IS scanner: BarcodeDetector (native, fast) + ZXing (JS, supports more formats) + AI fallback
 * - Single button, no permission needed (file input capture=environment)
 * - Fixed for STO 773429255526095 and other couriers (YT, SF, JT, ZTO etc)
 */
export default function TrackingLabelScanner({ onDetected }) {
    const [open, setOpen] = useState(false);
    const [photo, setPhoto] = useState(null);
    const [detected, setDetected] = useState('');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [barcodeSupported, setBarcodeSupported] = useState(false);
    const [usingAI, setUsingAI] = useState(false);
    const [scanMethod, setScanMethod] = useState('');

    const fileRef = useRef(null);
    const detectorRef = useRef(null);
    const zxingRef = useRef(null);

    useEffect(() => {
        if ('BarcodeDetector' in window) {
            setBarcodeSupported(true);
            try {
                // No format filter — let browser detect all it supports
                detectorRef.current = new window.BarcodeDetector();
            } catch {
                try {
                    detectorRef.current = new window.BarcodeDetector({
                        formats: ['code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'qr_code', 'itf', 'code_93', 'codabar', 'data_matrix', 'pdf417', 'aztec']
                    });
                } catch { setBarcodeSupported(false); }
            }
        }
        // ZXing reader for fallback — supports many more formats, pure JS
        try {
            zxingRef.current = new BrowserMultiFormatReader();
        } catch {}
    }, []);

    const openScanner = () => {
        setError(null);
        setPhoto(null);
        setDetected('');
        setLoading(false);
        setUsingAI(false);
        setScanMethod('');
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
    };

    // Try native BarcodeDetector on an image element
    const tryNativeBarcode = async (imgElement) => {
        if (!barcodeSupported || !detectorRef.current) return null;
        try {
            const barcodes = await detectorRef.current.detect(imgElement);
            if (barcodes.length > 0) {
                for (const bc of barcodes) {
                    const raw = bc.rawValue || '';
                    const cleaned = raw.replace(/[^A-Z0-9]/gi, '').toUpperCase();
                    if (cleaned.length >= 8 && /\d/.test(cleaned)) {
                        // Filter phone numbers (11 digits starting 1)
                        if (/^1\d{10}$/.test(cleaned)) continue;
                        return { tracking: cleaned, method: 'native-' + (bc.format || 'barcode') };
                    }
                }
            }
        } catch (e) {
            console.log('Native detector failed', e);
        }
        return null;
    };

    // Try ZXing JS library — more robust for small/blurry Code128
    const tryZxing = async (imgElement) => {
        if (!zxingRef.current) return null;
        try {
            // ZXing can decode from image element
            const result = await zxingRef.current.decodeFromImageElement(imgElement);
            if (result) {
                const raw = result.getText() || '';
                const cleaned = raw.replace(/[^A-Z0-9]/gi, '').toUpperCase();
                if (cleaned.length >= 8 && /\d/.test(cleaned)) {
                    if (/^1\d{10}$/.test(cleaned)) return null;
                    return { tracking: cleaned, method: 'zxing-' + result.getBarcodeFormat().toString() };
                }
            }
        } catch (e) {
            // ZXing throws when not found — normal
            console.log('ZXing not found', e?.message);
        }
        return null;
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

        const reader = new FileReader();
        reader.onload = async () => {
            const dataUrl = reader.result;
            try {
                // Load original high-res for barcode detection
                const originalImg = new Image();
                originalImg.src = dataUrl;
                await new Promise(res => { originalImg.onload = res; originalImg.onerror = res; });

                // Create compressed version for display (keep original for scanning)
                const canvas = document.createElement('canvas');
                const maxW = 1920; // higher than before for better barcode res
                let w = originalImg.width, h = originalImg.height;
                if (w > maxW) { h = h * (maxW / w); w = maxW; }
                canvas.width = w; canvas.height = h;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(originalImg, 0, 0, w, h);
                const compressed = canvas.toDataURL('image/jpeg', 0.85); // higher quality for barcode
                setPhoto(compressed);

                // 1st try: Native BarcodeDetector on ORIGINAL (best quality)
                let found = await tryNativeBarcode(originalImg);
                if (found) {
                    setDetected(found.tracking);
                    setScanMethod(found.method);
                    setLoading(false);
                    return;
                }

                // 2nd try: Native on compressed
                const compressedImg = new Image();
                compressedImg.src = compressed;
                await new Promise(res => { compressedImg.onload = res; compressedImg.onerror = res; });
                found = await tryNativeBarcode(compressedImg);
                if (found) {
                    setDetected(found.tracking);
                    setScanMethod(found.method);
                    setLoading(false);
                    return;
                }

                // 3rd try: ZXing on original (more formats, handles blurry/small)
                setScanMethod('zxing');
                found = await tryZxing(originalImg);
                if (found) {
                    setDetected(found.tracking);
                    setScanMethod(found.method);
                    setLoading(false);
                    return;
                }

                // 4th try: ZXing on compressed
                found = await tryZxing(compressedImg);
                if (found) {
                    setDetected(found.tracking);
                    setScanMethod(found.method);
                    setLoading(false);
                    return;
                }

                // No barcode found — guide user
                setScanMethod('none');
                setError(
                    tu('No barcode found with phone scanner.') + ' ' +
                    tu('Tips: Hold phone closer, make sure barcode fills screen, good light, no shadow, clean lens.') + ' ' +
                    tu('Try again or tap "Try AI OCR" — AI reads numbers even without barcode.')
                );
                setLoading(false);
            } catch (err) {
                console.error(err);
                setPhoto(dataUrl);
                setLoading(false);
                setError(tu('Scan failed. Try again with clearer photo.'));
            }
        };
        reader.readAsDataURL(file);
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
                setError(data.error || tu('AI OCR could not find tracking. Type manually.'));
            }
        } catch (e) {
            setError(e.message || tu('AI OCR failed'));
        } finally {
            setLoading(false);
            setUsingAI(false);
        }
    };

    const apply = () => {
        if (detected && onDetected) onDetected(detected);
        close();
    };

    return (
        <>
            <div style={{display:'flex', gap:8, flexWrap:'wrap', alignItems:'center'}}>
                <button type="button" className="btn btn-primary btn-sm" onClick={openScanner} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                    <ScanLine size={14} /> {tu('Scan label')} <Camera size={12} />
                </button>
                <span style={{fontSize:10, color: barcodeSupported ? '#0a8f63' : '#b45309'}}>
                    {barcodeSupported ? '✓ ' + tu('Phone scanner + ZXing — fast, no AI needed') : '⚠ ' + tu('Using ZXing + AI fallback')}
                </span>
                <input ref={fileRef} type="file" accept="image/*" capture="environment" style={{display:'none'}} onChange={handleFile} />
            </div>

            {open && (
                <div className="mark-camera-overlay">
                    <div className="mark-camera-modal">
                        <div className="mark-camera-head">
                            <strong><ScanLine size={16} /> {tu('Scan courier label')} — {tu('Phone scanner')}</strong>
                            <button onClick={close}><X size={16} /></button>
                        </div>

                        <div className="mark-camera-result">
                            {photo && <img src={photo} alt="Label" style={{width:'100%', borderRadius:8, maxHeight:360, objectFit:'contain', background:'#000'}} />}
                            {!photo && (
                                <div style={{width:'100%', height:200, background:'#f1f5f9', borderRadius:8, display:'grid', placeItems:'center', color:'#64748b', fontSize:12}}>
                                    {loading ? tu('Loading…') : tu('No image')}
                                </div>
                            )}

                            {loading && <div style={{marginTop:10, fontSize:12, color:'#55657d'}}>{usingAI ? tu('AI reading…') : tu('Scanning barcode — trying native + ZXing…')}</div>}
                            {scanMethod && detected && <div style={{marginTop:8, fontSize:10, color:'#0a8f63', fontWeight:600}}>✓ {tu('Found via')} {scanMethod}: {detected}</div>}
                            {error && <div className="ai-error-clean" style={{marginTop:10, fontSize:12, whiteSpace:'pre-wrap'}}><AlertTriangle size={14} /> {error}</div>}

                            <div className="mark-detected" style={{marginTop:12}}>
                                <label>{tu('Detected tracking (edit if needed)')}</label>
                                <input value={detected} onChange={e => setDetected(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g,''))} placeholder="773429255526095" style={{width:'100%', height:42, padding:'0 12px', border:'1px solid #d9e0e8', borderRadius:8, marginTop:6, fontFamily:'monospace', fontSize:14, fontWeight:700}} />
                                <small style={{fontSize:10, color:'#0a8f63', marginTop:6, display:'block', fontWeight:600}}>
                                    ✓ {tu('Phone native + ZXing JS — no AI, instant, offline. Tries 4 ways before AI.')}
                                </small>
                            </div>

                            <div style={{display:'flex', gap:8, marginTop:12, flexWrap:'wrap'}}>
                                <button className="btn btn-secondary" onClick={openScanner} style={{flex:1}}><Camera size={14} /> {tu('Scan another')}</button>
                                <button className="btn btn-primary" onClick={apply} disabled={!detected || detected.length < 8} style={{flex:1}}><Check size={14} /> {tu('Use this number')}</button>
                            </div>

                            {!detected && (
                                <button type="button" className="btn btn-secondary btn-sm" onClick={tryAiOcr} disabled={loading || !photo} style={{width:'100%', marginTop:8, display:'flex', alignItems:'center', justifyContent:'center', gap:6}}>
                                    <Zap size={12} /> {tu('No barcode? Try AI OCR (reads numbers without barcode)')}
                                </button>
                            )}

                            <button type="button" className="btn btn-secondary btn-sm" onClick={close} style={{width:'100%', marginTop:8}}>{tu('Close')}</button>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}
