import { Camera, Check, ScanLine, Upload, X, AlertTriangle, Zap } from 'lucide-react';
import { useRef, useState, useEffect } from 'react';
import { tu } from '@/Hooks/useI18n';

/**
 * TrackingLabelScanner — phone-native barcode scanner first, AI only as fallback
 * 
 * Flow per user request:
 * 1. Scan label = request camera permission immediately (native prompt) + start video
 * 2. Use browser BarcodeDetector (Chrome/Android native) to read STO/YTO/SF barcode instantly
 * 3. No AI by default. Only if BarcodeDetector not supported, show "Try AI OCR" button
 * 4. Upload photo also tries BarcodeDetector first, then optional AI
 */
export default function TrackingLabelScanner({ onDetected }) {
    const [open, setOpen] = useState(false);
    const [stream, setStream] = useState(null);
    const [photo, setPhoto] = useState(null);
    const [detected, setDetected] = useState('');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [barcodeSupported, setBarcodeSupported] = useState(false);
    const [cameraReady, setCameraReady] = useState(false);
    const [usingAI, setUsingAI] = useState(false);

    const videoRef = useRef(null);
    const canvasRef = useRef(null);
    const fileRef = useRef(null);
    const detectorRef = useRef(null);
    const scanIntervalRef = useRef(null);
    const streamRef = useRef(null);

    useEffect(() => {
        // Check BarcodeDetector support immediately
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
        return () => cleanup();
    }, []);

    useEffect(() => {
        if (!open || !stream || !videoRef.current) return;
        const video = videoRef.current;
        video.srcObject = stream;
        video.muted = true;
        video.playsInline = true;
        const onMeta = () => {
            video.play().then(() => {
                setCameraReady(true);
                if (barcodeSupported && detectorRef.current) startBarcodeLoop();
            }).catch((e) => {
                setError(tu('Tap screen to start video: ') + e.message);
                setCameraReady(true);
            });
        };
        video.addEventListener('loadedmetadata', onMeta, { once: true });
        if (video.readyState >= 1) onMeta();
        return () => video.removeEventListener('loadedmetadata', onMeta);
    }, [open, stream, barcodeSupported]);

    const cleanup = () => {
        if (scanIntervalRef.current) { clearInterval(scanIntervalRef.current); scanIntervalRef.current = null; }
        const s = streamRef.current || stream;
        if (s) s.getTracks().forEach(t => t.stop());
        streamRef.current = null;
        setStream(null);
        setCameraReady(false);
    };

    const requestCamera = async () => {
        setError(null);
        setPhoto(null);
        setDetected('');
        setCameraReady(false);
        setUsingAI(false);
        setOpen(true);

        // Immediate permission request — this triggers native phone dialog
        if (!navigator.mediaDevices?.getUserMedia) {
            setError(tu('Camera not supported on this browser. Use Upload photo — it will use barcode scanner on the image.'));
            return;
        }

        try {
            // This line triggers the native permission prompt on phone
            const s = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false
            });
            streamRef.current = s;
            setStream(s);
        } catch (e) {
            // Try fallback to any camera
            try {
                const s2 = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
                streamRef.current = s2;
                setStream(s2);
                return;
            } catch (e2) {
                console.error('Camera failed', e2);
                let msg = '';
                if (e2.name === 'NotAllowedError') {
                    msg = tu('Camera blocked. Tap the lock icon in address bar → Permissions → Camera → Allow, then tap Retry. Or use Upload photo.');
                } else if (e2.name === 'NotFoundError') {
                    msg = tu('No camera found. Use Upload photo — it scans barcode from image without camera.');
                } else if (e2.name === 'NotReadableError') {
                    msg = tu('Camera busy. Close other camera apps and tap Retry, or use Upload photo.');
                } else {
                    msg = (e2.message || 'Camera error') + ' — ' + tu('Try Upload photo instead.');
                }
                setError(msg);
            }
        }
    };

    const stopCamera = () => {
        cleanup();
        setOpen(false);
        setPhoto(null);
        setDetected('');
        setLoading(false);
        setError(null);
        setUsingAI(false);
    };

    const startBarcodeLoop = () => {
        if (scanIntervalRef.current) clearInterval(scanIntervalRef.current);
        scanIntervalRef.current = setInterval(async () => {
            if (!videoRef.current || videoRef.current.readyState < 2 || photo) return;
            try {
                const barcodes = await detectorRef.current.detect(videoRef.current);
                if (barcodes.length > 0) {
                    const raw = barcodes[0].rawValue || '';
                    const cleaned = raw.replace(/[^A-Z0-9]/gi, '').toUpperCase();
                    if (cleaned.length >= 8 && /\d/.test(cleaned)) {
                        setDetected(cleaned);
                        captureFrameOnly();
                        if (scanIntervalRef.current) clearInterval(scanIntervalRef.current);
                    }
                }
            } catch {}
        }, 300);
    };

    const captureFrameOnly = () => {
        if (!videoRef.current || !canvasRef.current) return;
        const video = videoRef.current;
        const canvas = canvasRef.current;
        canvas.width = video.videoWidth || 1280;
        canvas.height = video.videoHeight || 720;
        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
        setPhoto(canvas.toDataURL('image/jpeg', 0.75));
    };

    const captureWithBarcode = async () => {
        if (!videoRef.current || !canvasRef.current) return;
        const video = videoRef.current;
        const canvas = canvasRef.current;
        canvas.width = video.videoWidth || 1280;
        canvas.height = video.videoHeight || 720;
        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
        const dataUrl = canvas.toDataURL('image/jpeg', 0.80);
        setPhoto(dataUrl);

        // Native barcode scan on captured image — no AI
        if (barcodeSupported && detectorRef.current) {
            try {
                const img = new Image();
                img.src = dataUrl;
                await new Promise(res => { img.onload = res; img.onerror = res; setTimeout(res, 500); });
                const barcodes = await detectorRef.current.detect(img);
                if (barcodes.length > 0) {
                    const raw = barcodes[0].rawValue || '';
                    const cleaned = raw.replace(/[^A-Z0-9]/gi, '').toUpperCase();
                    if (cleaned.length >= 8) {
                        setDetected(cleaned);
                        setError(null);
                        return;
                    }
                }
                setError(tu('Barcode not found in photo. Hold closer, make sure barcode is clear, then Retake. Or tap "Try AI OCR" if phone scanner not supported.'));
            } catch {
                setError(tu('Barcode scan failed. Try Retake with clearer image.'));
            }
        } else {
            setError(tu('Barcode scanner not supported on this phone. Tap "Try AI OCR" to use AI as fallback.'));
        }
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

                // Try native barcode first — no AI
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
                    // If barcode not found, show message but don't auto-use AI
                    setError(tu('No barcode found in uploaded image with phone scanner. Tap "Try AI OCR" if needed.'));
                    setLoading(false);
                } else {
                    setError(tu('Phone barcode scanner not supported. Tap "Try AI OCR" to read with AI.'));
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

    const apply = () => {
        if (detected && onDetected) onDetected(detected);
        stopCamera();
    };

    return (
        <>
            <div style={{display:'flex', gap:8, flexWrap:'wrap', alignItems:'center'}}>
                <button type="button" className="btn btn-secondary btn-sm" onClick={requestCamera} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                    <Camera size={14} /> {tu('Scan label')} <ScanLine size={12} />
                </button>
                <button type="button" className="btn btn-secondary btn-sm" onClick={() => fileRef.current?.click()} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                    <Upload size={14} /> {tu('Upload photo')}
                </button>
                <span style={{fontSize:10, color: barcodeSupported ? '#0a8f63' : '#b45309'}}>
                    {barcodeSupported ? '✓ ' + tu('Phone barcode scanner ready') : '⚠ ' + tu('Phone scanner not supported — AI fallback available')}
                </span>
                <input ref={fileRef} type="file" accept="image/*" capture="environment" style={{display:'none'}} onChange={handleFile} />
            </div>

            {open && (
                <div className="mark-camera-overlay">
                    <div className="mark-camera-modal">
                        <div className="mark-camera-head">
                            <strong><ScanLine size={16} /> {tu('Scan courier label')} — {tu('Phone scanner')}</strong>
                            <button onClick={stopCamera}><X size={16} /></button>
                        </div>

                        {!photo ? (
                            <div className="mark-camera-view">
                                <div style={{position:'relative', background:'#000', borderRadius:8, overflow:'hidden', minHeight:280}}>
                                    <video
                                        ref={videoRef}
                                        autoPlay
                                        playsInline
                                        muted
                                        style={{width:'100%', display:'block', minHeight:280, background:'#000', objectFit:'cover'}}
                                    />
                                    {!cameraReady && !error && (
                                        <div style={{position:'absolute', inset:0, display:'grid', placeItems:'center', color:'#fff', fontSize:13, background:'rgba(0,0,0,.6)', padding:20, textAlign:'center'}}>
                                            <div>
                                                <Camera size={28} style={{margin:'0 auto 8px', display:'block'}} />
                                                {tu('Requesting camera permission…')}<br/>
                                                <small style={{fontSize:11, opacity:.8}}>{tu('Tap Allow when phone asks')}</small>
                                            </div>
                                        </div>
                                    )}
                                    <div className="mark-camera-guide" style={{pointerEvents:'none'}}>
                                        <div className="mark-guide-box" style={{borderColor: detected ? '#22c55e' : '#fff'}}>
                                            <span>{detected ? '✓ ' + detected : tu('Point at barcode')}</span>
                                            <small>STO 773429255526095 · YT · SF · JT</small>
                                        </div>
                                    </div>
                                </div>

                                {barcodeSupported && cameraReady && !detected && (
                                    <p style={{fontSize:11, color:'#0a8f63', marginTop:8, textAlign:'center', fontWeight:600}}>
                                        <Zap size={12} style={{display:'inline'}} /> {tu('Phone scanner active — hold steady, barcode will auto-read')}
                                    </p>
                                )}

                                {error && <div className="ai-error-clean" style={{marginTop:10, whiteSpace:'pre-wrap', fontSize:12}}><AlertTriangle size={14} /> {error}</div>}

                                <div style={{display:'flex', gap:8, marginTop:12}}>
                                    <button className="btn btn-secondary" onClick={() => fileRef.current?.click()} style={{flex:1}}><Upload size={14} /> {tu('Upload')}</button>
                                    <button className="btn btn-primary" onClick={captureWithBarcode} disabled={!cameraReady} style={{flex:1}}><ScanLine size={16} /> {tu('Capture barcode')}</button>
                                </div>
                                <div style={{display:'flex', gap:8, marginTop:8}}>
                                    <button className="btn btn-secondary btn-sm" onClick={requestCamera} style={{flex:1}}>{tu('Retry camera')}</button>
                                    <button className="btn btn-secondary btn-sm" onClick={stopCamera} style={{flex:1}}>{tu('Close')}</button>
                                </div>
                                <canvas ref={canvasRef} style={{display:'none'}} />
                            </div>
                        ) : (
                            <div className="mark-camera-result">
                                <img src={photo} alt="Captured label" style={{width:'100%', borderRadius:8, maxHeight:360, objectFit:'contain', background:'#000'}} />
                                {loading && <div style={{marginTop:10, fontSize:12, color:'#55657d'}}>{usingAI ? tu('AI reading tracking number…') : tu('Scanning barcode…')}</div>}
                                {error && <div className="ai-error-clean" style={{marginTop:10, fontSize:12}}><AlertTriangle size={14} /> {error}</div>}

                                <div className="mark-detected" style={{marginTop:12}}>
                                    <label>{tu('Detected tracking (edit if needed)')}</label>
                                    <input value={detected} onChange={e => setDetected(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g,''))} placeholder="773429255526095" style={{width:'100%', height:42, padding:'0 12px', border:'1px solid #d9e0e8', borderRadius:8, marginTop:6, fontFamily:'monospace', fontSize:14, fontWeight:700}} />
                                </div>

                                <div style={{display:'flex', gap:8, marginTop:12, flexWrap:'wrap'}}>
                                    <button className="btn btn-secondary" onClick={() => { setPhoto(null); setDetected(''); setError(null); if (streamRef.current && videoRef.current) { videoRef.current.srcObject = streamRef.current; setCameraReady(true); startBarcodeLoop(); } else { requestCamera(); } }} style={{flex:1}}>{tu('Retake')}</button>
                                    <button className="btn btn-primary" onClick={apply} disabled={!detected || detected.length < 8} style={{flex:1}}><Check size={14} /> {tu('Use this number')}</button>
                                </div>

                                {!detected && (
                                    <button type="button" className="btn btn-secondary btn-sm" onClick={tryAiOcr} disabled={loading} style={{width:'100%', marginTop:8, display:'flex', alignItems:'center', justifyContent:'center', gap:6}}>
                                        <Zap size={12} /> {tu('Can\'t read? Try AI OCR (fallback)')}
                                    </button>
                                )}

                                <p style={{fontSize:10, color:'#64748b', marginTop:10, lineHeight:1.5}}>
                                    {barcodeSupported
                                        ? tu('Uses phone native BarcodeDetector (code_128, ean_13 etc). No AI used unless you tap AI fallback. Fastest for STO label.')
                                        : tu('Phone barcode scanner not supported on this device. Use AI fallback button.')}
                                </p>
                                <canvas ref={canvasRef} style={{display:'none'}} />
                            </div>
                        )}
                    </div>
                </div>
            )}
        </>
    );
}
