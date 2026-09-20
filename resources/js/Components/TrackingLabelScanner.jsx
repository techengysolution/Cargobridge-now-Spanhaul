import { Camera, Check, ScanLine, Upload, X, AlertTriangle, Zap } from 'lucide-react';
import { useRef, useState, useEffect } from 'react';
import { tu } from '@/Hooks/useI18n';

/**
 * TrackingLabelScanner — simplified per user request
 * - Upload IS the scanner: uses phone native BarcodeDetector (not AI), that's why it's fast
 * - Eliminate live camera (getUserMedia) button entirely — it needed permissions and caused blocked errors
 * - Single button "Scan label" opens native camera via file input (no permission prompt needed)
 * - AI only via explicit fallback button
 */
export default function TrackingLabelScanner({ onDetected }) {
    const [open, setOpen] = useState(false);
    const [photo, setPhoto] = useState(null);
    const [detected, setDetected] = useState('');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [barcodeSupported, setBarcodeSupported] = useState(false);
    const [usingAI, setUsingAI] = useState(false);

    const fileRef = useRef(null);
    const detectorRef = useRef(null);

    useEffect(() => {
        if ('BarcodeDetector' in window) {
            setBarcodeSupported(true);
            try {
                detectorRef.current = new window.BarcodeDetector({
                    formats: ['code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'qr_code', 'itf', 'code_93', 'codabar']
                });
            } catch {
                try { detectorRef.current = new window.BarcodeDetector(); } catch { setBarcodeSupported(false); }
            }
        } else {
            setBarcodeSupported(false);
        }
    }, []);

    const openScanner = () => {
        setError(null);
        setPhoto(null);
        setDetected('');
        setLoading(false);
        setUsingAI(false);
        // Trigger native camera / gallery — no browser permission needed
        fileRef.current?.click();
    };

    const close = () => {
        setOpen(false);
        setPhoto(null);
        setDetected('');
        setLoading(false);
        setError(null);
        setUsingAI(false);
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

        const reader = new FileReader();
        reader.onload = async () => {
            const dataUrl = reader.result;
            try {
                const img = new Image();
                img.src = dataUrl;
                await new Promise(res => { img.onload = res; img.onerror = res; });
                const canvas = document.createElement('canvas');
                const maxW = 1280;
                let w = img.width, h = img.height;
                if (w > maxW) { h = h * (maxW / w); w = maxW; }
                canvas.width = w; canvas.height = h;
                canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                const compressed = canvas.toDataURL('image/jpeg', 0.75);
                setPhoto(compressed);

                // Native phone barcode scanner — fast, offline, no AI
                if (barcodeSupported && detectorRef.current) {
                    try {
                        const barcodes = await detectorRef.current.detect(img);
                        if (barcodes.length > 0) {
                            const raw = barcodes[0].rawValue || '';
                            const cleaned = raw.replace(/[^A-Z0-9]/gi, '').toUpperCase();
                            if (cleaned.length >= 8) {
                                setDetected(cleaned);
                                setLoading(false);
                                return;
                            }
                        }
                    } catch {}
                    setError(tu('No barcode found with phone scanner. Try clearer photo (hold closer to barcode) or tap "Try AI OCR" fallback.'));
                    setLoading(false);
                } else {
                    setError(tu('Phone barcode scanner not supported on this device. Tap "Try AI OCR" to read with AI fallback.'));
                    setLoading(false);
                }
            } catch {
                setPhoto(dataUrl);
                setLoading(false);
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
                    {barcodeSupported ? '✓ ' + tu('Phone scanner — fast, no AI, no permission needed') : '⚠ ' + tu('Phone scanner not supported — AI fallback')}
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

                            {loading && <div style={{marginTop:10, fontSize:12, color:'#55657d'}}>{usingAI ? tu('AI reading tracking number…') : tu('Scanning barcode with phone scanner…')}</div>}
                            {error && <div className="ai-error-clean" style={{marginTop:10, fontSize:12, whiteSpace:'pre-wrap'}}><AlertTriangle size={14} /> {error}</div>}

                            <div className="mark-detected" style={{marginTop:12}}>
                                <label>{tu('Detected tracking (edit if needed)')}</label>
                                <input value={detected} onChange={e => setDetected(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g,''))} placeholder="773429255526095" style={{width:'100%', height:42, padding:'0 12px', border:'1px solid #d9e0e8', borderRadius:8, marginTop:6, fontFamily:'monospace', fontSize:14, fontWeight:700}} />
                                <small style={{fontSize:10, color:'#0a8f63', marginTop:6, display:'block', fontWeight:600}}>
                                    ✓ {tu('Uses phone native barcode scanner (code_128, ean_13 etc). No AI, instant, offline. That\'s why it\'s fast.')}
                                </small>
                            </div>

                            <div style={{display:'flex', gap:8, marginTop:12, flexWrap:'wrap'}}>
                                <button className="btn btn-secondary" onClick={openScanner} style={{flex:1}}><Camera size={14} /> {tu('Retake / Scan another')}</button>
                                <button className="btn btn-primary" onClick={apply} disabled={!detected || detected.length < 8} style={{flex:1}}><Check size={14} /> {tu('Use this number')}</button>
                            </div>

                            {!detected && (
                                <button type="button" className="btn btn-secondary btn-sm" onClick={tryAiOcr} disabled={loading || !photo} style={{width:'100%', marginTop:8, display:'flex', alignItems:'center', justifyContent:'center', gap:6}}>
                                    <Zap size={12} /> {tu('Can\'t read? Try AI OCR (fallback)')}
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
