/* The real scanner component, wired to a stub page that records what it
   returns — so the harness beside this file can check the live path end to end
   rather than checking a copy of it. */
import { createRoot } from 'react-dom/client';
import { useState } from 'react';
import TrackingLabelScanner from '@/Components/TrackingLabelScanner';

/* Ziggy's route(): the component calls receive.tracking-ocr only on the server
   read, which the live path never reaches, but the module-level use has to
   resolve. A plain string is enough for what is exercised here. */
globalThis.route = (name, params) => `/stub/${name}${params ? `/${params}` : ''}`;

function Page() {
    const [handed, setHanded] = useState(null);

    return (
        <div style={{ padding: 16, fontFamily: 'system-ui, sans-serif' }}>
            <h1 style={{ fontSize: 18, margin: '0 0 10px' }} id="trigger-label">Receiving desk</h1>
            <TrackingLabelScanner
                onDetected={(result) => {
                    window.__LAST_DETECTED = result;
                    setHanded(result);
                }}
                renderTrigger={({ open }) => (
                    <button type="button" id="trigger" className="btn btn-primary" onClick={open}>
                        Scan label
                    </button>
                )}
            />
            {handed && (
                <p id="handed" style={{ marginTop: 12, fontSize: 14 }}>
                    {handed.tracking}
                </p>
            )}
        </div>
    );
}

createRoot(document.getElementById('root')).render(<Page />);
window.__HARNESS_READY = true;
