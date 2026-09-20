import { Camera, Check, ScanLine, Upload, X, AlertTriangle } from 'lucide-react';
import { useRef, useState, useEffect } from 'react';
import { tu } from '@/Hooks/useI18n';

/**
 * TrackingLabelScanner — scans Chinese courier label (STO, YTO, SF, etc)
 * to extract tracking number.
 * 
 * 1. Tries native BarcodeDetector (Chrome) for instant barcode read
 * 2. Falls back to photo capture + Gemini Vision tracking-ocr endpoint
 * 3. Also supports file upload (like the STO photo user shared)
 * 
 * After detection, calls onDetected(trackingNumber) which should fill
 * the single-receive search box and trigger lookup.
 */
export default function TrackingLabelScanner({ onDetected }) {
    const [open, setOpen] = useState(false);
    const [stream, setStream] = useState(null);
    const [photo, setPhoto] = useState(null);
    const [detected, setDetected] = useState('');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [barcodeSupported, setBarcodeSupported] = useState(false);
    const videoRef = useRef(null);
    const canvasRef = useRef(null);
    const fileRef = useRef(null);
    const detectorRef = useRef(null);
    const scanIntervalRef = useRef(null);

    useEffect(() => {
        if ('BarcodeDetector' in window) {
            setBarcodeSupported(true);
            try {
                detectorRef.current = new window.BarcodeDetector({
                    formats: ['code_128', 'code_39', 'ean_13', 'ean_8', 'upc_a', 'upc_e', 'qr_code']
                });
            } catch {
                // Some browsers need no args
                try { detectorRef.current = new window.BarcodeDetector(); } catch { setBarcodeSupported(false); }
            }
        }
        return () => stopCamera();
    }, []);

    const startCamera = async () => {
        setOpen(true);
        setError(null);
        setPhoto(null);
        setDetected('');
        try {
            const s = await navigator.mediaDevices.getUserMedia({ 
                video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } } 
            });
            setStream(s);
            setTimeout(() => {
                if (videoRef.current) {
                    videoRef.current.srcObject = s;
                    videoRef.current.play().catch(()=>{});
                    if (barcodeSupported && detectorRef.current) startBarcodeLoop();
                }
            }, 200);
        } catch (e) {
            setError(tu("Camera not available") + ": " + e.message);
        }
    };

    const startBarcodeLoop = () => {
        if (scanIntervalRef.current) clearInterval(scanIntervalRef.current);
        scanIntervalRef.current = setInterval(async () => {
            if (!videoRef.current || videoRef.current.readyState !== 4) return;
            try {
                const barcodes = await detectorRef.current.detect(videoRef.current);
                if (barcodes.length > 0) {
                    const raw = barcodes[0].rawValue || '';
                    const cleaned = raw.replace(/[^A-Z0-9]/gi, '').toUpperCase();
                    if (cleaned.length >= 8 && /\d/.test(cleaned)) {
                        setDetected(cleaned);
                        // auto capture frame for preview
                        captureFrameOnly();
                        if (scanIntervalRef.current) clearInterval(scanIntervalRef.current);
                    }
                }
            } catch {}
        }, 400);
    };

    const stopCamera = () => {
        if (scanIntervalRef.current) { clearInterval(scanIntervalRef.current); scanIntervalRef.current = null; }
        if (stream) { stream.getTracks().forEach(t => t.stop()); setStream(null); }
        setOpen(false);
        setPhoto(null);
        setDetected('');
        setLoading(false);
        setError(null);
    };

    const captureFrameOnly = () => {
        if (!videoRef.current || !canvasRef.current) return;
        const video = videoRef.current;
        const canvas = canvasRef.current;
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0);
        const dataUrl = canvas.toDataURL('image/jpeg', 0.8);
        setPhoto(dataUrl);
    };

    const captureAndOcr = async () => {
        if (!videoRef.current || !canvasRef.current) return;
        const video = videoRef.current;
        const canvas = canvasRef.current;
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0);
        const dataUrl = canvas.toDataURL('image/jpeg', 0.8);
        setPhoto(dataUrl);
        await ocrImage(dataUrl);
    };

    const ocrImage = async (dataUrl) => {
        setLoading(true);
        setError(null);
        try {
            // First try barcode detector on the captured image if supported
            if (barcodeSupported && detectorRef.current) {
                try {
                    const img = new Image();
                    img.src = dataUrl;
                    await new Promise(res => { img.onload = res; img.onerror = res; });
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

            // Fallback to Gemini Vision tracking-ocr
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
            if (response.ok && data.tracking && data.tracking !== 'NO TRACKING') {
                setDetected(data.tracking);
            } else if (data.tracking === 'NO TRACKING' || data.tracking === 'NOTRACKING') {
                setError(tu("No tracking number found. Try clearer photo or type manually."));
            } else {
                setError(data.error || tu("OCR failed. Try again or type manually."));
            }
        } catch (e) {
            setError(e.message || tu("OCR failed"));
        } finally {
            setLoading(false);
        }
    };

    const handleFile = async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        setError(null);
        setLoading(true);
        const reader = new FileReader();
        reader.onload = async () => {
            const dataUrl = reader.result;
            setPhoto(dataUrl);
            setOpen(true);
            await ocrImage(dataUrl);
        };
        reader.readAsDataURL(file);
    };

    const apply = () => {
        if (detected && onDetected) onDetected(detected);
        stopCamera();
    };

    return (
        <>
            <div style={{display:'flex', gap:8, flexWrap:'wrap'}}>
                <button type="button" className="btn btn-secondary btn-sm" onClick={startCamera} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                    <Camera size={14} /> {tu("Scan label")} <ScanLine size={12} />
                </button>
                <button type="button" className="btn btn-secondary btn-sm" onClick={() => fileRef.current?.click()} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                    <Upload size={14} /> {tu("Upload photo")}
                </button>
                <input ref={fileRef} type="file" accept="image/*" capture="environment" style={{display:'none'}} onChange={handleFile} />
            </div>

            {open && (
                <div className="mark-camera-overlay">
                    <div className="mark-camera-modal">
                        <div className="mark-camera-head">
                            <strong><ScanLine size={16} /> {tu("Scan courier label")}</strong>
                            <button onClick={stopCamera}><X size={16} /></button>
                        </div>

                        {!photo ? (
                            <div className="mark-camera-view">
                                <video ref={videoRef} autoPlay playsInline muted style={{width:'100%', borderRadius:8, background:'#000', minHeight:220}} />
                                <div className="mark-camera-guide">
                                    <div className="mark-guide-box">
                                        <span>{tu("Point at barcode / tracking number")}</span>
                                        <small>STO 773429255526095 · YT · SF · JT</small>
                                    </div>
                                </div>
                                {barcodeSupported && <p style={{fontSize:10, color:'#0a8f63', marginTop:8, textAlign:'center'}}>{tu("Barcode auto-detect on — hold steady")}</p>}
                                <div style={{display:'flex', gap:8, marginTop:12}}>
                                    <button className="btn btn-secondary" onClick={() => fileRef.current?.click()} style={{flex:1}}><Upload size={14} /> {tu("Upload")}</button>
                                    <button className="btn btn-primary" onClick={captureAndOcr} style={{flex:1}}><Camera size={16} /> {tu("Capture & read")}</button>
                                </div>
                                <canvas ref={canvasRef} style={{display:'none'}} />
                                {error && <div className="ai-error-clean" style={{marginTop:10}}><AlertTriangle size={14} /> {error}</div>}
                            </div>
                        ) : (
                            <div className="mark-camera-result">
                                <img src={photo} alt="Captured label" style={{width:'100%', borderRadius:8, maxHeight:320, objectFit:'contain', background:'#000'}} />
                                {loading && <div style={{marginTop:10, fontSize:12, color:'#55657d'}}>{tu("Reading tracking number…")}</div>}
                                {error && <div className="ai-error-clean" style={{marginTop:10}}><AlertTriangle size={14} /> {error}</div>}
                                <div className="mark-detected" style={{marginTop:12}}>
                                    <label>{tu("Detected tracking (edit if needed)")}</label>
                                    <input value={detected} onChange={e => setDetected(e.target.value.toUpperCase().replace(/[^A-Z0-9]/g,''))} placeholder="773429255526095" style={{width:'100%', height:42, padding:'0 12px', border:'1px solid #d9e0e8', borderRadius:8, marginTop:6, fontFamily:'monospace', fontSize:14, fontWeight:700}} />
                                    <small style={{fontSize:10, color:'#6b7a8e', marginTop:6, display:'block'}}>{tu("Must be courier number, not phone. We filter phone numbers automatically.")}</small>
                                </div>
                                <div style={{display:'flex', gap:8, marginTop:12}}>
                                    <button className="btn btn-secondary" onClick={() => { setPhoto(null); setDetected(''); setError(null); if(stream) { if(videoRef.current) videoRef.current.srcObject = stream; startBarcodeLoop(); } }} style={{flex:1}}>{tu("Retake")}</button>
                                    <button className="btn btn-primary" onClick={apply} disabled={!detected || detected.length < 8} style={{flex:1}}><Check size={14} /> {tu("Use this number")}</button>
                                </div>
                                <p style={{fontSize:10, color:'#64748b', marginTop:10, lineHeight:1.5}}>{tu("Uses barcode detector + Gemini Vision (gemini-3.5-flash). For STO/YTO/SF labels like your photo, barcode is fastest.")}</p>
                                <canvas ref={canvasRef} style={{display:'none'}} />
                            </div>
                        )}
                    </div>
                </div>
            )}
        </>
    );
}
