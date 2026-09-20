import { Camera, Check, ScanLine, Upload, X, AlertTriangle, Zap, Settings } from 'lucide-react';
import { useRef, useState, useEffect } from 'react';
import { tu } from '@/Hooks/useI18n';

/**
 * TrackingLabelScanner — phone-native barcode scanner first, AI only as fallback
 * Fixed for mobile Chrome where lock icon is now tune icon (two sliders)
 */
export default function TrackingLabelScanner({ onDetected }) {
    const [open, setOpen] = useState(false);
    const [stream, setStream] = useState(null);
    const [photo, setPhoto] = useState(null);
    const [detected, setDetected] = useState('');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [errorType, setErrorType] = useState(null); // 'blocked' | 'notfound' | 'busy' | 'unsupported'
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
                setErrorType('busy');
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
        setErrorType(null);
        setPhoto(null);
        setDetected('');
        setCameraReady(false);
        setUsingAI(false);
        setOpen(true);

        if (!navigator.mediaDevices?.getUserMedia) {
            setError(tu('Camera not supported on this browser. Use Upload photo — it scans barcode from the image using phone scanner.'));
            setErrorType('unsupported');
            return;
        }

        // Check permission state if API available (helps show correct message)
        try {
            if (navigator.permissions?.query) {
                const perm = await navigator.permissions.query({ name: 'camera' });
                if (perm.state === 'denied') {
                    // Will still try getUserMedia to trigger, but we know it's blocked
                    console.log('Camera permission already denied');
                }
            }
        } catch {}

        try {
            const s = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false
            });
            streamRef.current = s;
            setStream(s);
        } catch (e) {
            try {
                const s2 = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
                streamRef.current = s2;
                setStream(s2);
                return;
            } catch (e2) {
                console.error('Camera failed', e2);
                if (e2.name === 'NotAllowedError' || e2.name === 'PermissionDeniedError') {
                    setErrorType('blocked');
                    // Message tailored to screenshot: tune icon left of address bar
                    setError(
                        tu('Camera is blocked on this site.') + '\n\n' +
                        tu('On your phone (see your screenshot): Tap the icon left of the address bar — it\'s the tune/settings icon with two sliders next to "ff.techengysolutions.com" (old Chrome called it lock icon).') + '\n' +
                        '→ ' + tu('Permissions') + ' → ' + tu('Camera') + ' → ' + tu('Allow') + '\n' +
                        '→ ' + tu('Then tap "Retry camera" below.') + '\n\n' +
                        tu('Or just tap Upload — it scans barcode from photo without needing camera permission, and works with your STO photo.')
                    );
                } else if (e2.name === 'NotFoundError' || e2.name === 'DevicesNotFoundError') {
                    setErrorType('notfound');
                    setError(tu('No camera found on this device. Use Upload photo — it scans barcode from image.'));
                } else if (e2.name === 'NotReadableError' || e2.name === 'TrackStartError') {
                    setErrorType('busy');
                    setError(tu('Camera busy — another app is using it. Close other camera apps and tap Retry camera. Or use Upload photo.'));
                } else {
                    setErrorType('busy');
                    setError((e2.message || 'Camera error') + ' — ' + tu('Try Upload photo, it uses phone barcode scanner on the image.'));
                }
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
        setErrorType(null);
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
                        setErrorType(null);
                        return;
                    }
                }
                setError(tu('Barcode not found. Hold closer, make sure barcode is clear, then Retake. Or tap "Try AI OCR" if phone scanner not supported.'));
            } catch {
                setError(tu('Barcode scan failed. Try Retake with clearer image.'));
            }
        } else {
            setError(tu('Phone barcode scanner not supported. Tap "Try AI OCR" fallback.'));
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
        setErrorType(null);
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
                    setError(tu('No barcode found with phone scanner. Tap "Try AI OCR" if needed.'));
                    setLoading(false);
                } else {
                    setError(tu('Phone scanner not supported. Tap "Try AI OCR".'));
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
                    {barcodeSupported ? '✓ ' + tu('Phone barcode scanner ready') : '⚠ ' + tu('Phone scanner not supported — AI fallback')}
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
                                    {errorType !== 'blocked' && (
                                        <div className="mark-camera-guide" style={{pointerEvents:'none'}}>
                                            <div className="mark-guide-box" style={{borderColor: detected ? '#22c55e' : '#fff'}}>
                                                <span>{detected ? '✓ ' + detected : tu('Point at barcode')}</span>
                                                <small>STO 773429255526095 · YT · SF · JT</small>
                                            </div>
                                        </div>
                                    )}
                                </div>

                                {barcodeSupported && cameraReady && !detected && !error && (
                                    <p style={{fontSize:11, color:'#0a8f63', marginTop:8, textAlign:'center', fontWeight:600}}>
                                        <Zap size={12} style={{display:'inline'}} /> {tu('Phone scanner active — hold steady')}
                                    </p>
                                )}

                                {error && (
                                    <div className="ai-error-clean" style={{marginTop:12, whiteSpace:'pre-wrap', fontSize:12, lineHeight:1.6, borderColor: errorType==='blocked' ? '#f5c6cb' : undefined, background: errorType==='blocked' ? '#fff5f5' : undefined}}>
                                        <div style={{display:'flex', gap:8}}>
                                            <AlertTriangle size={16} style={{flex:'0 0 auto', marginTop:2}} />
                                            <div style={{flex:1}}>
                                                {error}
                                                {errorType==='blocked' && (
                                                    <div style={{marginTop:10, padding:10, background:'#fff', border:'1px solid #e2e8f0', borderRadius:8}}>
                                                        <strong style={{fontSize:11, display:'flex', alignItems:'center', gap:6}}><Settings size={12} /> {tu('Your screen shows only Notifications — Camera not listed yet')}</strong>
                                                        <div style={{marginTop:8, fontSize:11, lineHeight:1.6}}>
                                                            <div style={{background:'#fff7ed', border:'1px solid #fed7aa', borderRadius:6, padding:'8px 10px', marginBottom:8}}>
                                                                <strong style={{fontSize:11, color:'#9a3412'}}>{tu('Fix in 10 seconds:')}</strong><br/>
                                                                {tu('1. Tap "Reset permissions" at bottom of that screen (your screenshot shows it in blue).')}<br/>
                                                                {tu('2. Go back, tap Scan label again.')}<br/>
                                                                {tu('3. Phone will now pop up "Allow camera?" → Tap Allow.')}<br/>
                                                                {tu('If still blocked: Tap tune icon (two sliders) left of address → Permissions → Camera → Allow → Retry.')}
                                                            </div>
                                                            <div style={{display:'flex', gap:8, alignItems:'flex-start'}}>
                                                                <span style={{background:'#eef2ff', border:'1px solid #c7d2fe', borderRadius:6, padding:'4px 8px', fontSize:10, fontFamily:'monospace'}}>⊣⊢</span>
                                                                <span>{tu('Your screenshot tune icon is top left next to "ff.techengysolutions.com". New Chrome shows tune icon, not lock.')}</span>
                                                            </div>
                                                            <div style={{marginTop:8, fontSize:10, color:'#6b7a8e'}}>
                                                                {tu('Easiest: Use Upload button — it scans barcode from photo without camera permission at all.')}
                                                            </div>
                                                        </div>
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                )}

                                <div style={{display:'flex', gap:8, marginTop:12}}>
                                    <button className="btn btn-secondary" onClick={() => fileRef.current?.click()} style={{flex:1, background: errorType==='blocked' ? '#0a8f63' : undefined, color: errorType==='blocked' ? '#fff' : undefined, borderColor: errorType==='blocked' ? '#0a8f63' : undefined}}>
                                        <Upload size={14} /> {errorType==='blocked' ? tu('Use Upload instead (works now)') : tu('Upload')}
                                    </button>
                                    <button className="btn btn-primary" onClick={captureWithBarcode} disabled={!cameraReady} style={{flex:1, opacity: errorType==='blocked' ? 0.5 : 1}}><ScanLine size={16} /> {tu('Capture barcode')}</button>
                                </div>
                                <div style={{display:'flex', gap:8, marginTop:8}}>
                                    <button className="btn btn-secondary btn-sm" onClick={requestCamera} style={{flex:1}}><Camera size={12} /> {tu('Retry camera')}</button>
                                    <button className="btn btn-secondary btn-sm" onClick={stopCamera} style={{flex:1}}>{tu('Close')}</button>
                                </div>
                                <canvas ref={canvasRef} style={{display:'none'}} />
                            </div>
                        ) : (
                            <div className="mark-camera-result">
                                <img src={photo} alt="Captured label" style={{width:'100%', borderRadius:8, maxHeight:360, objectFit:'contain', background:'#000'}} />
                                {loading && <div style={{marginTop:10, fontSize:12, color:'#55657d'}}>{usingAI ? tu('AI reading…') : tu('Scanning barcode…')}</div>}
                                {error && <div className="ai-error-clean" style={{marginTop:10, fontSize:12}}><AlertTriangle size={14} /> {error}</div>}

                                <div className="mark-detected" style={{marginTop:12}}>
                                    <label>{tu('Detected tracking (edit if needed)')}</label>
                                    <input value={detected} onChange={e => setDetected(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g,''))} placeholder="773429255526095" style={{width:'100%', height:42, padding:'0 12px', border:'1px solid #d9e0e8', borderRadius:8, marginTop:6, fontFamily:'monospace', fontSize:14, fontWeight:700}} />
                                </div>

                                <div style={{display:'flex', gap:8, marginTop:12, flexWrap:'wrap'}}>
                                    <button className="btn btn-secondary" onClick={() => { setPhoto(null); setDetected(''); setError(null); setErrorType(null); if (streamRef.current && videoRef.current) { videoRef.current.srcObject = streamRef.current; setCameraReady(true); startBarcodeLoop(); } else { requestCamera(); } }} style={{flex:1}}>{tu('Retake')}</button>
                                    <button className="btn btn-primary" onClick={apply} disabled={!detected || detected.length < 8} style={{flex:1}}><Check size={14} /> {tu('Use this number')}</button>
                                </div>

                                {!detected && (
                                    <button type="button" className="btn btn-secondary btn-sm" onClick={tryAiOcr} disabled={loading} style={{width:'100%', marginTop:8, display:'flex', alignItems:'center', justifyContent:'center', gap:6}}>
                                        <Zap size={12} /> {tu('Can\'t read? Try AI OCR (fallback)')}
                                    </button>
                                )}
                                <canvas ref={canvasRef} style={{display:'none'}} />
                            </div>
                        )}
                    </div>
                </div>
            )}
        </>
    );
}
