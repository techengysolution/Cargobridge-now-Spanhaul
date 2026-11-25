import { Camera, Check, Sparkles, Upload, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { tu } from '@/Hooks/useI18n';

/**
 * Shipping mark OCR helper.
 * Supports live camera capture and file-upload fallback, posting the image to
 * /receive/mark-ocr. Never fabricates sample shipping marks when OCR fails.
 */
export default function MarkCamera({ onDetected }) {
    const [open, setOpen] = useState(false);
    const [stream, setStream] = useState(null);
    const [cameraUnavailable, setCameraUnavailable] = useState(false);
    const [photo, setPhoto] = useState(null);
    const [detected, setDetected] = useState('');
    const [busy, setBusy] = useState(false);
    const [ocrError, setOcrError] = useState(null);
    const videoRef = useRef(null);
    const canvasRef = useRef(null);
    const fileRef = useRef(null);

    const startCamera = async () => {
        setOpen(true);
        setOcrError(null);
        setCameraUnavailable(false);
        if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
            setCameraUnavailable(true);
            return;
        }
        try {
            const s = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            setStream(s);
            setTimeout(() => {
                if (videoRef.current) {
                    videoRef.current.srcObject = s;
                }
            }, 100);
        } catch (e) {
            setCameraUnavailable(true);
            setOcrError(tu("Camera not available — upload or take a photo below, or type the mark manually."));
        }
    };

    const stopCamera = () => {
        if (stream) {
            stream.getTracks().forEach(t => t.stop());
            setStream(null);
        }
        setOpen(false);
        setCameraUnavailable(false);
        setPhoto(null);
        setDetected('');
        setBusy(false);
        setOcrError(null);
    };

    const sendForOcr = async (dataUrl) => {
        setBusy(true);
        setOcrError(null);
        try {
            const response = await fetch(route('receive.mark-ocr'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ image: dataUrl }),
            });
            const data = await response.json().catch(() => ({}));
            if (response.ok && data.mark && data.mark !== 'NO MARK') {
                setDetected(data.mark);
            } else if (response.ok) {
                setOcrError(tu("No shipping mark could be read from this photo — type it below or retake."));
            } else {
                setOcrError(tu("Automatic mark reading is temporarily unavailable — enter the shipping mark manually below."));
            }
        } catch (e) {
            setOcrError(tu("Could not reach mark OCR — enter the shipping mark manually below."));
        } finally {
            setBusy(false);
        }
    };

    const capture = async () => {
        if (!videoRef.current || !canvasRef.current) return;
        const video = videoRef.current;
        const canvas = canvasRef.current;
        canvas.width = video.videoWidth || 960;
        canvas.height = video.videoHeight || 720;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0);
        const dataUrl = canvas.toDataURL('image/jpeg', 0.82);
        setPhoto(dataUrl);
        await sendForOcr(dataUrl);
    };

    const handleFile = (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = () => {
            const img = new Image();
            img.onload = async () => {
                const maxSide = 1280;
                const scale = Math.min(1, maxSide / Math.max(img.width, img.height));
                const w = Math.max(1, Math.round(img.width * scale));
                const h = Math.max(1, Math.round(img.height * scale));
                const canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                const dataUrl = canvas.toDataURL('image/jpeg', 0.82);
                setPhoto(dataUrl);
                await sendForOcr(dataUrl);
            };
            img.src = reader.result;
        };
        reader.readAsDataURL(file);
        e.target.value = '';
    };

    const apply = () => {
        const cleaned = detected.trim();
        if (cleaned && onDetected) {
            onDetected(cleaned);
        }
        stopCamera();
    };

    return (
        <>
            <button type="button" className="btn btn-secondary btn-sm" onClick={startCamera} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                <Camera size={14} /> {tu("Scan mark with camera")} <Sparkles size={10} />
            </button>
            <input ref={fileRef} type="file" accept="image/*" capture="environment" style={{display:'none'}} onChange={handleFile} />

            {open && typeof document !== 'undefined' && createPortal(
                <div className="mark-camera-overlay">
                    <div className="mark-camera-modal">
                        <div className="mark-camera-head">
                            <strong><Camera size={16} /> {tu("Scan shipping mark")}</strong>
                            <button type="button" onClick={stopCamera} aria-label={tu("Close dialog")}><X size={16} /></button>
                        </div>

                        {!photo ? (
                            <div className="mark-camera-view">
                                {!cameraUnavailable && (
                                    <>
                                        <video ref={videoRef} autoPlay playsInline muted style={{width:'100%', borderRadius:8, background:'#000'}} />
                                        <div className="mark-camera-guide">
                                            <div className="mark-guide-box">
                                                <span>{tu("Point at shipping mark")}</span>
                                                <small>{tu("e.g. AFRGH(AMA-TEMA-107)")}</small>
                                            </div>
                                        </div>
                                        <button type="button" className="btn btn-primary" onClick={capture} style={{width:'100%', marginTop:12}}>
                                            <Camera size={16} /> {tu("Capture")}
                                        </button>
                                        <canvas ref={canvasRef} style={{display:'none'}} />
                                    </>
                                )}
                                {ocrError && <p className="form-error" role="alert" style={{marginTop:10}}>{ocrError}</p>}
                                <button type="button" className="btn btn-secondary" onClick={() => fileRef.current?.click()} style={{width:'100%', marginTop:10}}>
                                    <Upload size={16} /> {tu("Choose or upload carton photo")}
                                </button>
                                <div className="mark-detected" style={{marginTop:12}}>
                                    <label>{tu("Or type shipping mark manually")}</label>
                                    <input value={detected} onChange={e => setDetected(e.target.value)} placeholder="e.g. AFRGH(AMA-TEMA-107)" style={{width:'100%', height:40, padding:'0 10px', border:'1px solid #DCD4C6', borderRadius:7, marginTop:6}} />
                                </div>
                                {detected.trim() && (
                                    <button type="button" className="btn btn-primary" onClick={apply} style={{width:'100%', marginTop:10}}>
                                        <Check size={14} /> {tu("Use this mark")}
                                    </button>
                                )}
                            </div>
                        ) : (
                            <div className="mark-camera-result">
                                <img src={photo} alt={tu("Captured mark")} style={{width:'100%', borderRadius:8}} />
                                {busy && <p style={{fontSize:13, color:'#4A5560', marginTop:8}}>{tu("Reading shipping mark…")}</p>}
                                {ocrError && <p className="form-error" role="alert" style={{marginTop:8}}>{ocrError}</p>}
                                <div className="mark-detected">
                                    <label>{tu("Detected mark (review or edit)")}</label>
                                    <input value={detected} onChange={e => setDetected(e.target.value)} placeholder="e.g. AFRGH(AMA-TEMA-107)" style={{width:'100%', height:40, padding:'0 10px', border:'1px solid #DCD4C6', borderRadius:7, marginTop:6}} />
                                </div>
                                <div style={{display:'flex', gap:8, marginTop:12}}>
                                    <button type="button" className="btn btn-secondary" onClick={() => { setPhoto(null); setDetected(''); setOcrError(null); }} style={{flex:1}}>{tu("Retake")}</button>
                                    <button type="button" className="btn btn-primary" disabled={busy || !detected.trim()} onClick={apply} style={{flex:1}}><Check size={14} /> {tu("Use this mark")}</button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>,
                document.body,
            )}
        </>
    );
}
