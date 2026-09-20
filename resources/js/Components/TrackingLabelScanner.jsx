import { Camera, Check, ScanLine, Upload, X, AlertTriangle } from 'lucide-react';
import { useRef, useState, useEffect } from 'react';
import { tu } from '@/Hooks/useI18n';

/**
 * TrackingLabelScanner — robust version
 * - Fixes blank dark camera by attaching stream via useEffect
 * - Handles permission errors, insecure context, fallback to upload
 * - BarcodeDetector fast path + Gemini Vision fallback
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

    const videoRef = useRef(null);
    const canvasRef = useRef(null);
    const fileRef = useRef(null);
    const detectorRef = useRef(null);
    const scanIntervalRef = useRef(null);
    const streamRef = useRef(null); // keep latest for cleanup

    useEffect(() => {
        if ('BarcodeDetector' in window) {
            setBarcodeSupported(true);
            try {
                detectorRef.current = new window.BarcodeDetector({
                    formats: ['code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'qr_code', 'itf']
                });
            } catch {
                try { detectorRef.current = new window.BarcodeDetector(); } catch { setBarcodeSupported(false); }
            }
        }
        return () => cleanup();
    }, []);

    // Attach stream to video whenever open + stream + videoRef exist
    useEffect(() => {
        if (!open || !stream || !videoRef.current) return;
        const video = videoRef.current;
        video.srcObject = stream;
        video.muted = true;
        video.playsInline = true;
        const onMeta = () => {
            video.play().then(() => setCameraReady(true)).catch((e) => {
                setError('Autoplay blocked: ' + e.message + '. Tap Capture anyway.');
                setCameraReady(true);
            });
            if (barcodeSupported && detectorRef.current) startBarcodeLoop();
        };
        video.addEventListener('loadedmetadata', onMeta, { once: true });
        // In case metadata already loaded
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

    const startCamera = async () => {
        setError(null);
        setPhoto(null);
        setDetected('');
        setCameraReady(false);
        setOpen(true);

        if (!navigator.mediaDevices?.getUserMedia) {
            setError(tu('Camera API not available. Use HTTPS or Upload photo instead.'));
            return;
        }
        if (!window.isSecureContext && location.hostname !== 'localhost') {
            // Still try, but warn
            setError(tu('Camera needs HTTPS. If blank, use Upload photo — it works with your STO photo.'));
        }

        try {
            let s;
            try {
                s = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
            } catch {
                // fallback to any camera
                s = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
            }
            streamRef.current = s;
            setStream(s);
        } catch (e) {
            console.error('getUserMedia failed', e);
            let msg = e.message || 'Permission denied';
            if (e.name === 'NotAllowedError') msg = tu('Camera permission denied. Allow camera in browser settings, or use Upload photo.');
            else if (e.name === 'NotFoundError') msg = tu('No camera found. Use Upload photo.');
            else if (e.name === 'NotReadableError') msg = tu('Camera busy (used by another app). Close other apps or use Upload.');
            setError(msg);
        }
    };

    const stopCamera = () => {
        cleanup();
        setOpen(false);
        setPhoto(null);
        setDetected('');
        setLoading(false);
        setError(null);
    };

    const startBarcodeLoop = () => {
        if (scanIntervalRef.current) clearInterval(scanIntervalRef.current);
        scanIntervalRef.current = setInterval(async () => {
            if (!videoRef.current || videoRef.current.readyState < 2) return;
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
        }, 400);
    };

    const captureFrameOnly = () => {
        if (!videoRef.current || !canvasRef.current) return;
        const video = videoRef.current;
        const canvas = canvasRef.current;
        canvas.width = video.videoWidth || 1280;
        canvas.height = video.videoHeight || 720;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        setPhoto(canvas.toDataURL('image/jpeg', 0.75));
    };

    const captureAndOcr = async () => {
        if (!videoRef.current || !canvasRef.current) return;
        const video = videoRef.current;
        const canvas = canvasRef.current;
        canvas.width = video.videoWidth || 1280;
        canvas.height = video.videoHeight || 720;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        const dataUrl = canvas.toDataURL('image/jpeg', 0.70);
        setPhoto(dataUrl);
        await ocrImage(dataUrl);
    };

    const ocrImage = async (dataUrl) => {
        setLoading(true);
        setError(null);
        try {
            if (barcodeSupported && detectorRef.current) {
                try {
                    const img = new Image();
                    img.src = dataUrl;
                    await new Promise(res => { img.onload = res; img.onerror = res; setTimeout(res, 800); });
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
            }

            const response = await fetch(route('receive.tracking-ocr'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ image: dataUrl }),
            });
            const data = await response.json();
            if (response.ok && data.tracking && data.tracking !== 'NO TRACKING' && data.tracking !== 'NOTRACKING') {
                setDetected(data.tracking);
            } else if (data.tracking === 'NO TRACKING' || data.tracking === 'NOTRACKING') {
                setError(tu('No tracking number found. Try clearer photo or type manually.'));
            } else {
                setError(data.error || data.message || tu('OCR failed. Try again or type manually.'));
            }
        } catch (e) {
            setError(e.message || tu('OCR failed'));
        } finally {
            setLoading(false);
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
        const reader = new FileReader();
        reader.onload = async () => {
            const dataUrl = reader.result;
            // compress if huge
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
                const compressed = canvas.toDataURL('image/jpeg', 0.70);
                setPhoto(compressed);
                await ocrImage(compressed);
            } catch {
                setPhoto(dataUrl);
                await ocrImage(dataUrl);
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
            <div style={{display:'flex', gap:8, flexWrap:'wrap'}}>
                <button type="button" className="btn btn-secondary btn-sm" onClick={startCamera} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                    <Camera size={14} /> {tu('Scan label')} <ScanLine size={12} />
                </button>
                <button type="button" className="btn btn-secondary btn-sm" onClick={() => fileRef.current?.click()} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                    <Upload size={14} /> {tu('Upload photo')}
                </button>
                <input ref={fileRef} type="file" accept="image/*" capture="environment" style={{display:'none'}} onChange={handleFile} />
            </div>

            {open && (
                <div className="mark-camera-overlay">
                    <div className="mark-camera-modal">
                        <div className="mark-camera-head">
                            <strong><ScanLine size={16} /> {tu('Scan courier label')}</strong>
                            <button onClick={stopCamera}><X size={16} /></button>
                        </div>

                        {!photo ? (
                            <div className="mark-camera-view">
                                <div style={{position:'relative', background:'#000', borderRadius:8, overflow:'hidden', minHeight:260}}>
                                    <video
                                        ref={videoRef}
                                        autoPlay
                                        playsInline
                                        muted
                                        style={{width:'100%', display:'block', minHeight:260, background:'#000', objectFit:'cover'}}
                                    />
                                    {!cameraReady && !error && (
                                        <div style={{position:'absolute', inset:0, display:'grid', placeItems:'center', color:'#fff', fontSize:12, background:'rgba(0,0,0,.5)'}}>
                                            {tu('Starting camera… allow permission')}
                                        </div>
                                    )}
                                    <div className="mark-camera-guide" style={{pointerEvents:'none'}}>
                                        <div className="mark-guide-box" style={{borderColor: cameraReady ? '#22c55e' : '#fff'}}>
                                            <span>{tu('Point at barcode / tracking number')}</span>
                                            <small>STO 773429255526095 · YT · SF · JT</small>
                                        </div>
                                    </div>
                                </div>

                                {barcodeSupported && cameraReady && <p style={{fontSize:10, color:'#0a8f63', marginTop:8, textAlign:'center'}}>{tu('Barcode auto-detect on — hold steady')}</p>}

                                {error && <div className="ai-error-clean" style={{marginTop:10, whiteSpace:'pre-wrap'}}><AlertTriangle size={14} /> {error}</div>}

                                <div style={{display:'flex', gap:8, marginTop:12}}>
                                    <button className="btn btn-secondary" onClick={() => fileRef.current?.click()} style={{flex:1}}><Upload size={14} /> {tu('Upload instead')}</button>
                                    <button className="btn btn-primary" onClick={captureAndOcr} disabled={!cameraReady && !error} style={{flex:1}}><Camera size={16} /> {tu('Capture & read')}</button>
                                </div>
                                <div style={{display:'flex', gap:8, marginTop:8}}>
                                    <button className="btn btn-secondary btn-sm" onClick={startCamera} style={{flex:1}}>{tu('Retry camera')}</button>
                                    <button className="btn btn-secondary btn-sm" onClick={stopCamera} style={{flex:1}}>{tu('Close')}</button>
                                </div>
                                <canvas ref={canvasRef} style={{display:'none'}} />
                                <small style={{fontSize:10, color:'#8a95a4', display:'block', marginTop:10, lineHeight:1.5}}>
                                    {tu('If camera stays dark: 1) Use HTTPS, 2) Allow camera permission, 3) Close other apps using camera, 4) Use Upload photo — it works with your STO photo.')}
                                </small>
                            </div>
                        ) : (
                            <div className="mark-camera-result">
                                <img src={photo} alt="Captured label" style={{width:'100%', borderRadius:8, maxHeight:360, objectFit:'contain', background:'#000'}} />
                                {loading && <div style={{marginTop:10, fontSize:12, color:'#55657d'}}>{tu('Reading tracking number…')}</div>}
                                {error && <div className="ai-error-clean" style={{marginTop:10}}><AlertTriangle size={14} /> {error}</div>}
                                <div className="mark-detected" style={{marginTop:12}}>
                                    <label>{tu('Detected tracking (edit if needed)')}</label>
                                    <input value={detected} onChange={e => setDetected(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g,''))} placeholder="773429255526095" style={{width:'100%', height:42, padding:'0 12px', border:'1px solid #d9e0e8', borderRadius:8, marginTop:6, fontFamily:'monospace', fontSize:14, fontWeight:700}} />
                                    <small style={{fontSize:10, color:'#6b7a8e', marginTop:6, display:'block'}}>{tu('Must be courier number, not phone. We filter phone numbers automatically.')}</small>
                                </div>
                                <div style={{display:'flex', gap:8, marginTop:12}}>
                                    <button className="btn btn-secondary" onClick={() => { setPhoto(null); setDetected(''); setError(null); if (streamRef.current && videoRef.current) { videoRef.current.srcObject = streamRef.current; setCameraReady(true); startBarcodeLoop(); } else { startCamera(); } }} style={{flex:1}}>{tu('Retake')}</button>
                                    <button className="btn btn-primary" onClick={apply} disabled={!detected || detected.length < 8} style={{flex:1}}><Check size={14} /> {tu('Use this number')}</button>
                                </div>
                                <canvas ref={canvasRef} style={{display:'none'}} />
                            </div>
                        )}
                    </div>
                </div>
            )}
        </>
    );
}
