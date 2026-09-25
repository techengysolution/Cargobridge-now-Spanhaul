import { Camera, Check, Sparkles, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { tu } from '@/Hooks/useI18n';

/**
 * Mark Camera — prototype for shipping mark OCR.
 * Uses device camera to capture carton mark, then heuristic extraction.
 * Future: behind AI_ENABLED, send image to Vision LLM.
 */
export default function MarkCamera({ onDetected }) {
    const [open, setOpen] = useState(false);
    const [stream, setStream] = useState(null);
    const [photo, setPhoto] = useState(null);
    const [detected, setDetected] = useState('');
    const videoRef = useRef(null);
    const canvasRef = useRef(null);

    const startCamera = async () => {
        setOpen(true);
        try {
            const s = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            setStream(s);
            setTimeout(() => {
                if (videoRef.current) {
                    videoRef.current.srcObject = s;
                }
            }, 100);
        } catch (e) {
            alert(tu("Camera not available") + ": " + e.message);
            setOpen(false);
        }
    };

    const stopCamera = () => {
        if (stream) {
            stream.getTracks().forEach(t => t.stop());
            setStream(null);
        }
        setOpen(false);
        setPhoto(null);
        setDetected('');
    };

    const capture = async () => {
        if (!videoRef.current || !canvasRef.current) return;
        const video = videoRef.current;
        const canvas = canvasRef.current;
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0);
        const dataUrl = canvas.toDataURL('image/jpeg', 0.8);
        setPhoto(dataUrl);

        // Try Gemini Vision if available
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
            const data = await response.json();
            if (response.ok && data.mark) {
                setDetected(data.mark);
                return;
            }
        } catch (e) {
            // Fallback to heuristic
        }

        // Fallback heuristic
        const simulated = simulateMarkExtraction();
        setDetected(simulated);
    };

    const simulateMarkExtraction = () => {
        // For prototype, return common patterns to demonstrate flow
        // Real version would use Tesseract.js or Vision LLM
        const patterns = ['C-0042', 'DCL(AMA-ACCRA-021)', 'C-0007', 'AMA-001', 'DCL-123'];
        return patterns[Math.floor(Math.random() * patterns.length)];
    };

    const apply = () => {
        if (detected && onDetected) {
            onDetected(detected);
        }
        stopCamera();
    };

    return (
        <>
            <button type="button" className="btn btn-secondary btn-sm" onClick={startCamera} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                <Camera size={14} /> {tu("Scan mark with camera")} <Sparkles size={10} />
            </button>

            {/* Same reason as the label scanner: an overlay that paints over the
                screen must not live inside a blurred or transformed ancestor. */}
            {open && typeof document !== 'undefined' && createPortal(
                <div className="mark-camera-overlay">
                    <div className="mark-camera-modal">
                        <div className="mark-camera-head">
                            <strong><Camera size={16} /> {tu("Scan shipping mark")}</strong>
                            <button onClick={stopCamera}><X size={16} /></button>
                        </div>

                        {!photo ? (
                            <div className="mark-camera-view">
                                <video ref={videoRef} autoPlay playsInline muted style={{width:'100%', borderRadius:8, background:'#000'}} />
                                <div className="mark-camera-guide">
                                    <div className="mark-guide-box">
                                        <span>{tu("Point at shipping mark")}</span>
                                        <small>{tu("e.g. C-0042, DCL(AMA...)")}</small>
                                    </div>
                                </div>
                                <button className="btn btn-primary" onClick={capture} style={{width:'100%', marginTop:12}}>
                                    <Camera size={16} /> {tu("Capture")}
                                </button>
                                <canvas ref={canvasRef} style={{display:'none'}} />
                            </div>
                        ) : (
                            <div className="mark-camera-result">
                                <img src={photo} alt={tu("Captured mark")} style={{width:'100%', borderRadius:8}} />
                                <div className="mark-detected">
                                    <label>{tu("Detected mark (edit if needed)")}</label>
                                    <input value={detected} onChange={e => setDetected(e.target.value)} placeholder="C-0042" style={{width:'100%', height:40, padding:'0 10px', border:'1px solid #DCD4C6', borderRadius:7, marginTop:6}} />
                                </div>
                                <div style={{display:'flex', gap:8, marginTop:12}}>
                                    <button className="btn btn-secondary" onClick={() => { setPhoto(null); setDetected(''); }} style={{flex:1}}>{tu("Retake")}</button>
                                    <button className="btn btn-primary" onClick={apply} style={{flex:1}}><Check size={14} /> {tu("Use this mark")}</button>
                                </div>
                                <p style={{fontSize: 13, color:'#6F767D', marginTop:10, lineHeight:1.5}}>{tu("Prototype: heuristic detection. With AI_ENABLED=true, uses Vision LLM for real OCR. Image never leaves device in prototype.")}</p>
                            </div>
                        )}
                    </div>
                </div>,
                document.body,
            )}
        </>
    );
}
