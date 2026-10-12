import { useEffect, useState } from 'react';
import { ERROR_NOTICE_EVENT } from '@/lib/errorNotice';
import { tu } from '@/Hooks/useI18n';

/* Shows a visible alert for any failed or rejected action. Mounted once, at the
   app root, so every page gets it. Auto-dismisses; the person can close it. */
export default function ErrorNotice() {
    const [notice, setNotice] = useState(null);

    useEffect(() => {
        let timer = null;
        const onNotice = event => {
            setNotice({ id: Date.now(), message: event.detail.message });
            clearTimeout(timer);
            timer = setTimeout(() => setNotice(null), 12000);
        };
        window.addEventListener(ERROR_NOTICE_EVENT, onNotice);
        return () => { window.removeEventListener(ERROR_NOTICE_EVENT, onNotice); clearTimeout(timer); };
    }, []);

    if (!notice) return null;

    return (
        <div
            role="alert"
            aria-live="assertive"
            style={{
                position: 'fixed', left: '50%', bottom: 20, transform: 'translateX(-50%)', zIndex: 9999,
                maxWidth: 'min(560px, calc(100vw - 32px))', display: 'flex', alignItems: 'flex-start', gap: 12,
                padding: '12px 16px', borderRadius: 10, background: '#7A1F1F', color: '#fff',
                boxShadow: '0 8px 24px rgba(0,0,0,0.25)', fontSize: 15, lineHeight: 1.4,
            }}
        >
            <span style={{ flex: 1 }}>
                <strong>{tu('Not saved.')}</strong> {notice.message}
            </span>
            <button
                type="button"
                onClick={() => setNotice(null)}
                aria-label={tu('Dismiss')}
                style={{ background: 'transparent', border: 0, color: '#fff', fontSize: 18, lineHeight: 1, cursor: 'pointer', padding: 0 }}
            >
                ×
            </button>
        </div>
    );
}
