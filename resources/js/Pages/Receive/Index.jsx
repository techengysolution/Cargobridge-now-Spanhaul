import OperationsLayout from '@/Layouts/OperationsLayout';
import CartonPriceNote from '@/Components/CartonPriceNote';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRight,
    Bot,
    Boxes,
    Check,
    CheckCircle2,
    ClipboardList,
    Edit3,
    Package,
    ScanLine,
    Search,
    ShieldCheck,
    Sparkles,
    Warehouse,
    Info,
    Wand2,
    Camera,
    Trash2,
} from 'lucide-react';
import { Avatar, MethodBadge, PackageStatusBadge, PageHeading, PrimaryButton, StatusBadge } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import ImporterPicker from '@/Components/ImporterPicker';
import MarkCamera from '@/Components/MarkCamera';
import OfflineQueuePanel from '@/Components/OfflineQueuePanel';
import TrackingLabelScanner from '@/Components/TrackingLabelScanner';
import { useEffect, useMemo, useRef, useState } from 'react';
import { tu } from '@/Hooks/useI18n';
import useReceivingQueue from '@/Hooks/useReceivingQueue';

function parseTrackingNumbers(text = '') {
    return [...new Set(
        text.split('\n')
            .map(line => (line.trim().split(/[\s,;]+/)[0] || '').trim())
            .filter(Boolean)
    )];
}

const FIELD_LABELS = {
    warehouse_id: 'China warehouse',
    actual_weight: 'Actual weight (kg)',
    received_quantity: 'Quantity received',
    warehouse_location: 'Storage location',
    condition: 'Condition',
    description: tu("Description"),
};

const humanField = field => field.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
const warehouseOptionLabel = w => {
    const mode = w.country_code === 'CN'
        ? (w.shipping_method === 'air' ? 'Air' : w.shipping_method === 'sea' ? 'Sea' : 'Air & Sea')
        : (w.country_code || 'Local');
    return `${w.name} (${mode})`;
};

/* Scan & Confirm: once a package is matched, the screen is one package.
   Fields are compact, condition is pills, and confirm is pinned to the thumb. */
const RV_CSS = `
.rv-topbar{position:sticky;top:0;z-index:30;display:flex;align-items:center;gap:12px;padding:10px 4px;background:#EFE8DC;}
.rv-cancel{display:inline-flex;align-items:center;gap:6px;min-height:44px;padding:0 12px;border-radius:999px;border:1px solid #E4DDD1;background:#fff;color:#16324F;font-weight:600;font-size:14px;text-decoration:none;flex:0 0 auto;}
.rv-topbar-title{min-width:0;display:flex;flex-direction:column;}
.rv-topbar-title small{font-size:11px;color:#6F767D;text-transform:uppercase;letter-spacing:.05em;}
.rv-topbar-title strong{font-size:17px;overflow-wrap:anywhere;color:#16212A;}
.rv-fields{display:flex;flex-direction:column;gap:12px;}
.rv-row2{display:grid;grid-template-columns:1fr 1fr;gap:10px;}
.rv-label{font-size:13px;color:#4A5560;font-weight:600;display:block;margin-bottom:6px;}
.rv-dims-row{display:grid;grid-template-columns:1fr auto 1fr auto 1fr;gap:6px;align-items:center;}
.rv-dims-row input{min-width:0;width:100%;text-align:center;}
.rv-dims-row span{color:#6F767D;}
.rv-pills{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;}
.rv-pill{min-height:48px;border-radius:12px;border:1px solid #D8D0C2;background:#fff;font-size:15px;font-weight:600;color:#4A5560;}
.rv-pill[aria-pressed="true"]{background:#16324F;color:#fff;border-color:#16324F;}
.rv-error{color:#A33A32;font-size:13px;}
.rv-fields input,.rv-fields select,.rv-fields textarea{width:100%;min-width:0;box-sizing:border-box;}
.rv-row2>*{min-width:0;}
.rv-sheet{position:fixed;left:0;right:0;bottom:0;z-index:60;max-height:80vh;display:flex;flex-direction:column;border-radius:18px 18px 0 0;margin:0;padding:12px 16px calc(env(safe-area-inset-bottom,0px) + 12px);box-shadow:0 -10px 30px rgba(0,0,0,.2);background:#fff;}
.rv-sheet.rv-inline{position:static;max-height:none;z-index:auto;border-radius:12px;box-shadow:none;margin-top:16px;}
.rv-sheet-body{flex:1 1 auto;min-height:0;overflow:auto;padding-bottom:12px;}
.rv-sheet-foot{flex:0 0 auto;padding-top:10px;border-top:1px solid #EDE7DC;}
.rv-sheet-foot button{width:100%;min-height:54px;justify-content:center;font-size:16px;border-radius:14px;}
.rv-sheet .rv-fields{display:grid;grid-template-columns:1fr 1.25fr;gap:10px;}
.rv-sheet .rv-mark input{width:100%;min-width:0;}
.rv-sheet .rv-pills{grid-template-columns:repeat(3,1fr);}
.rv-sheet .rv-pill{min-height:44px;font-size:14px;}
@media (max-width:680px){.rv-sheet{bottom:calc(env(safe-area-inset-bottom,0px) + 72px);max-height:calc(100vh - 72px - 110px);}}
.rv-sheet .span-2{grid-column:span 2;}
.rv-helper{font-size:13px;color:#6F767D;margin:-6px 0 0;}
.rv-track{font-size:20px;font-weight:800;color:#16212A;overflow-wrap:anywhere;margin:2px 0 10px;}
.rv-confirm-bar{position:fixed;left:10px;right:10px;bottom:calc(env(safe-area-inset-bottom,0px) + 16px);z-index:50;max-width:800px;margin:0 auto;}
.rv-confirm-bar button{width:100%;min-height:54px;justify-content:center;font-size:16px;border-radius:14px;box-shadow:0 10px 24px rgba(22,50,79,.25);}
.matched-stack{padding-bottom:120px;}
@media (max-width:680px){.rv-confirm-bar{bottom:calc(env(safe-area-inset-bottom,0px) + 98px);}}
.bulk-head-title{display:flex;flex-direction:column;gap:8px;position:relative;}
.bulk-textarea-wrap{margin-bottom:14px;}
.ai-assist-bar{margin-top:4px;}
.bulk-head-tools{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.receive-help-toggle{width:32px;height:32px;border-radius:50%;border:1px solid #CFC6B7;background:#fff;font-weight:700;color:#4A4A4A;cursor:pointer;}
.receive-help-pop{position:absolute;top:100%;left:0;z-index:40;margin:6px 0 0;padding:12px 14px 12px 30px;background:#fff;border:1px solid #E2DACB;border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.12);font-size:13px;min-width:260px;}
.receive-help-pop li{margin:4px 0;}
.bulk-sticky-footer{position:sticky;bottom:0;z-index:25;background:#fff;padding:8px 10px;box-shadow:0 -6px 14px rgba(0,0,0,.06);display:flex;}
.bulk-sticky-footer .bulk-receive-all{width:100%;justify-content:center;min-height:46px;}
/* On a phone the panel clips (overflow hidden), so the footer pinned to the panel and
   scrolled away. Let the panel show its overflow, and pin the footer above the bottom bar. */
@media (max-width: 760px) {
  .bulk-clean-card.bulk-panel { overflow: visible; }
  .bulk-sticky-footer { bottom: calc(98px + env(safe-area-inset-bottom)); }
}
`;

const RV_CONDITIONS = [
    { value: 'good', label: 'Good' },
    { value: 'damaged', label: 'Damaged' },
    { value: 'wet', label: 'Wet' },
    { value: 'incomplete', label: 'Incomplete' },
    { value: 'prohibited_hold', label: 'Hold' },
];

export default function Index({ tracking, matchedPackage, group = null, searched, suggestions = [], warehouses, awaitingOwner = [], importers = [] }) {
    const { bulk_result: bulkResult, just_verified: justVerified } = usePage().props;

    // Companies that weigh and measure on arrival in Ghana do not have the
    // numbers at this desk, so the desk does not ask for them: the carton is
    // logged here and measured later at Cargo details.
    const detailsInGhana = usePage().props.auth?.company?.cargo_detail_stage === 'ghana';
    const [query, setQuery] = useState(tracking || '');
    const [activeTab, setActiveTab] = useState(searched ? 'single' : 'bulk');
    const [aiPreview, setAiPreview] = useState(null);
    const [aiLoading, setAiLoading] = useState(false);
    const [aiError, setAiError] = useState(null);
    /* A photograph the scanner took that held no barcode. It is offered back
       as a page, one tap away from being read as a list — never filed as a
       label photo, which is what it is not. */
    const [pageCandidate, setPageCandidate] = useState(null);
    /* The page reader: a photograph of a packing list, and what it rendered.
       The photo is kept on screen beside the rows, so the desk checks the
       rendering against the paper it came from rather than trusting it. */
    const [notePhoto, setNotePhoto] = useState(null);
    const [noteLoading, setNoteLoading] = useState(false);
    const noteInput = useRef(null);
    const [showExample, setShowExample] = useState(false);
    const [showHelp, setShowHelp] = useState(false);
    const [scannedLabelPhoto, setScannedLabelPhoto] = useState(null);
    const [scannedLabelMethod, setScannedLabelMethod] = useState('');
    const [correcting, setCorrecting] = useState(null);
    const [offlineBlocked, setOfflineBlocked] = useState(null);
    const errorRef = useRef(null);
    /* The queue of cartons this phone captured with no signal — one list, one
       set of states, shared with the panel below. */
    const queue = useReceivingQueue();
    const defaultWarehouseId = useMemo(() => (warehouses.find(w => w.country_code === "CN") || warehouses[0])?.id || "", [warehouses]);

    const matchedForm = useForm({
        warehouse_id: defaultWarehouseId,
        actual_weight: '',
        received_quantity: matchedPackage?.expected_quantity || 1,
        length_cm: '', width_cm: '', height_cm: '',
        condition: 'good',
        warehouse_location: '',
        internal_notes: '',
        label_photo: '',
        label_scan_method: '',
    });

    const unknownForm = useForm({
        courier_tracking_number: tracking || '',
        warehouse_id: defaultWarehouseId,
        actual_weight: '', received_quantity: 1,
        description: '', shipping_mark: '', warehouse_location: 'UNK-01', internal_notes: '',
        condition: '',
        // Empty means "nobody yet": the carton goes to the exceptions queue and
        // belongs to no portal until someone names its importer.
        customer_id: '',
        label_photo: '',
        label_scan_method: '',
    });

    const bulkForm = useForm({
        warehouse_id: defaultWarehouseId,
        tracking_numbers: '',
        /* What a photographed page said about each line, as JSON, keyed by the
           number the desk applies. Empty for every pasted list — which is why
           the paste path is untouched by its existence. */
        page_rows: '',
    });

    const correctForm = useForm({
        scanned_tracking: tracking || '',
        warehouse_id: defaultWarehouseId,
        actual_weight: '',
        received_quantity: 1,
        length_cm: '', width_cm: '', height_cm: '',
        condition: 'good',
        warehouse_location: '',
        internal_notes: '',
        label_photo: '',
        label_scan_method: '',
    });

    useEffect(() => {
        if (tracking) {
            setQuery(tracking);
            unknownForm.setData('courier_tracking_number', tracking);
            correctForm.setData('scanned_tracking', tracking);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [tracking]);

    useEffect(() => {
        if (scannedLabelPhoto) {
            matchedForm.setData('label_photo', scannedLabelPhoto);
            matchedForm.setData('label_scan_method', scannedLabelMethod);
            unknownForm.setData('label_photo', scannedLabelPhoto);
            unknownForm.setData('label_scan_method', scannedLabelMethod);
            correctForm.setData('label_photo', scannedLabelPhoto);
            correctForm.setData('label_scan_method', scannedLabelMethod);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [scannedLabelPhoto]);

    const pasted = useMemo(() => parseTrackingNumbers(bulkForm.data.tracking_numbers), [bulkForm.data.tracking_numbers]);

    const search = event => { event.preventDefault(); router.get(route('receive.index'), { tracking: query }, { preserveState: false }); };
    /* With no signal the capture is kept on the phone instead of being lost to
       a failed request: the same fields, the same photo, sent when the network
       returns. Online nothing changes at all. */
    const receive = event => {
        event.preventDefault();
        if (!queue.online) {
            queue.capture('receive', {
                packageId: matchedPackage.id,
                payload: matchedForm.data,
                mark: matchedPackage.courier_tracking_number || matchedPackage.internal_package_id,
            });
            return;
        }
        matchedForm.post(route('receive.store', matchedPackage.id));
    };

    const resultsRef = useRef(null);

    /* A search or a scan answers below the search card. Bring the answer to the
       reader: on a phone the card can be a full screen down from where they tapped. */
    useEffect(() => {
        if (searched && resultsRef.current) {
            resultsRef.current.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }, [searched, tracking, matchedPackage?.id, suggestions.length]);

    // Errors arrive after a round trip, so the operator is already past the top
    // of the form. Bring the failure to where they are looking.
    useEffect(() => {
        if (errorRef.current && Object.keys(matchedForm.errors).length > 0) {
            errorRef.current.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }, [matchedForm.errors]);
    const saveUnknown = event => {
        event.preventDefault();
        if (!queue.online) {
            queue.capture('unidentified', {
                payload: unknownForm.data,
                mark: unknownForm.data.shipping_mark || unknownForm.data.courier_tracking_number,
            });
            return;
        }
        unknownForm.post(route('receive.unidentified'));
    };

    /* A pasted list is parsed against the office's own records, so it waits for
       a signal — and says so, rather than failing silently at the desk. */
    const submitBulk = event => {
        event.preventDefault();
        if (!queue.online) {
            setOfflineBlocked(tu('A pasted list needs the office to match it. With no signal, capture the cartons one by one — they queue here and are sent when the network returns.'));
            return;
        }
        bulkForm.post(route('receive.bulk'));
    };
    const submitCorrection = event => {
        event.preventDefault();
        if (!correcting) return;
        if (!queue.online) {
            setOfflineBlocked(tu('Correcting a number needs the office to compare both numbers. With no signal, capture the carton and the office will reconcile it when the queue is sent.'));
            return;
        }
        correctForm.post(route('receive.correct-receive', correcting.id));
    };

    const startCorrection = (suggestion) => {
        setCorrecting(suggestion);
        correctForm.setData({
            scanned_tracking: tracking,
            warehouse_id: defaultWarehouseId,
            actual_weight: '',
            received_quantity: suggestion.expected_quantity || 1,
            length_cm: '', width_cm: '', height_cm: '',
            condition: 'good',
            warehouse_location: '',
            internal_notes: `Auto-suggested: typed ${suggestion.courier_tracking_number} vs scanned ${tracking}. ${suggestion.hint || ''}`,
            label_photo: scannedLabelPhoto || '',
            label_scan_method: scannedLabelMethod || '',
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    const fillExample = () => {
        bulkForm.setData('tracking_numbers', 'YT893472501CN\tC-0042\nCN000000000893472502\tC-0007\nYT1234567890123\tDCL(AMA-ACCRA-021)');
    };

    /* One reader, one call. The rules read the list first and the server asks
       the model only about the lines the rules could not read; the response
       says which lines those were, and the desk may ask again for exactly those
       lines — the fallback is theirs to press as well as the server's to use. */
    const runAiParse = async (text) => {
        const payload = text ?? bulkForm.data.tracking_numbers;
        if (!String(payload).trim()) {
            setAiError(tu("Paste a packing list first"));
            return null;
        }
        setAiLoading(true);
        setAiError(null);
        try {
            const response = await fetch(route('receive.ai-parse'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    tracking_numbers: payload,
                    warehouse_id: bulkForm.data.warehouse_id,
                }),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Parse failed');
            setAiPreview(data);
            return data;
        } catch (err) {
            setAiError(err.message || tu("AI parse failed"));
            return null;
        } finally {
            setAiLoading(false);
        }
    };

    const aiParse = () => runAiParse();

    /* Photograph a packing list, and render what the page says.
       The owner, 29 September 2026: "When I use take photo instead during
       scanning, I will take a photo of a packing list and then I use the ai to
       analyze the photo of that note book and then give me a proper rendering
       of the packing list." A phone opens its own camera for this; a laptop
       offers its files. */
    const readPage = async (dataUrl) => {
        setNotePhoto(dataUrl);
        setNoteLoading(true);
        setAiError(null);
        try {
            const response = await fetch(route('receive.note-parse'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ image: dataUrl }),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || data.error || tu('The page reader could not read that photograph.'));
            setAiPreview(data);
            return data;
        } catch (err) {
            setAiError(err.message || tu('The page reader could not read that photograph.'));
            return null;
        } finally {
            setNoteLoading(false);
        }
    };

    const photographPage = event => {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) return;

        const reader = new FileReader();
        reader.onload = () => {
            /* Same downscale the scanner uses: a phone photograph is 3–5 MB and
               the reader does not need more pixels than the paper has ink. */
            const img = new Image();
            img.onload = () => {
                const canvas = document.createElement('canvas');
                const maxW = 1920;
                let w = img.width;
                let h = img.height;
                if (w > maxW) { h = Math.round(h * (maxW / w)); w = maxW; }
                canvas.width = w;
                canvas.height = h;
                canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                readPage(canvas.toDataURL('image/jpeg', 0.85));
            };
            img.onerror = () => readPage(reader.result);
            img.src = reader.result;
        };
        reader.readAsDataURL(file);
    };

    /* A photo the scanner took that held no barcode is very often a page. The
       desk's own photograph is offered back to them, one tap from being read as
       a list — walk to the notebook, photograph it, and see it rendered. */
    const readScannedPhotoAsPage = photo => {
        readPage(photo);
        document.getElementById('bulk-receive')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    /* Ask the server read again for the lines nothing could read. The rows
       already in front of the desk are kept — the answer is merged into them,
       never swapped for them, so a second attempt cannot make the first one's
       work disappear from the screen. */
    const retryUnread = async () => {
        const lines = aiPreview?.unread_lines || [];
        if (!lines.length) return;
        const data = await runAiParse(lines.join("\n"));
        if (!data) return;
        setAiPreview(previous => {
            const rows = [...(previous?.rows || [])];
            for (const row of data.rows || []) {
                if (row.tracking && !rows.some(existing => existing.tracking === row.tracking)) rows.push(row);
            }
            return {
                ...data,
                rows,
                unread_lines: data.unread_lines || [],
                summary: { ...data.summary, total: rows.length },
            };
        });
    };

    const applyAiResults = () => {
        if (!aiPreview?.rows?.length) return;

        /* The rows the desk just checked and corrected. Blank tracks are lines
           they removed; a page's blank number is not a package. */
        const rows = aiPreview.rows
            .map(row => ({
                tracking: String(row.tracking || '').trim(),
                mark: row.mark ? String(row.mark).trim() : null,
                description: row.description ? String(row.description).trim() : null,
                cartons: Number.isFinite(parseInt(row.cartons, 10)) ? parseInt(row.cartons, 10) : null,
                weight_kg: Number.isFinite(parseFloat(row.weight_kg)) ? parseFloat(row.weight_kg) : null,
            }))
            .filter(row => row.tracking !== '');

        const text = rows.map(r => r.mark ? `${r.tracking}\t${r.mark}` : r.tracking).join('\n');

        bulkForm.setData({
            ...bulkForm.data,
            tracking_numbers: text,
            /* A pasted list carries no page columns: the desk typed those
               numbers, so there is no page to carry them from. */
            page_rows: aiPreview.source === 'photo' ? JSON.stringify(rows) : '',
        });
        setAiPreview(null);
    };

    /* A row of the rendering, corrected in place. The number is what the door
       acts on and handwriting is read imperfectly, so every field the page
       stated can be put right before it is applied. */
    const editPageRow = (index, field, value) => {
        setAiPreview(previous => {
            if (!previous?.rows) return previous;
            return { ...previous, rows: previous.rows.map((row, i) => (i === index ? { ...row, [field]: value } : row)) };
        });
    };

    const removePageRow = index => {
        setAiPreview(previous => {
            if (!previous?.rows) return previous;
            return { ...previous, rows: previous.rows.filter((_, i) => i !== index) };
        });
    };

    const [noteOpen, setNoteOpen] = useState(false);
    const matchedMode = Boolean(searched && matchedPackage);

    return (
        <OperationsLayout hasPageScanner={activeTab === 'single' && !matchedMode}>
            <Head title={tu("Fast warehouse receive")} />
            <style>{RV_CSS}</style>
            {!matchedMode && <PageHeading
                eyebrow={tu("China warehouse")}
                title={tu("Fast warehouse receive")}
                description={tu("Clear a whole day's arrivals quickly, or verify one package in detail.")}
                actions={<div className="warehouse-chip"><Warehouse size={16} /><span><strong>{warehouses[0]?.name || tu("Configure warehouse")}</strong><small>{tu("Receiving desk")}</small></span></div>}
            />}

            <OfflineQueuePanel queue={queue} />

            {offlineBlocked && (
                <div className="panel offline-blocked" role="status">
                    <AlertTriangle size={17} />
                    <p>{offlineBlocked}</p>
                    <button type="button" className="text-button" onClick={() => setOfflineBlocked(null)}>{tu("Close")}</button>
                </div>
            )}

            {awaitingOwner.length > 0 && (
                <div className="panel owner-alert-clean">
                    <div className="owner-alert-icon"><AlertTriangle size={18} /></div>
                    <div className="owner-alert-copy">
                        <strong>{tu("Lost & Found")}: {awaitingOwner.length} {awaitingOwner.length === 1 ? tu("package needs an importer") : tu("packages need an importer")}</strong>
                        <p>{tu("Unmatched packages wait here until an importer is named.")}</p>
                    </div>
                    <Link className="btn btn-secondary btn-sm" href={route('packages.index', { awaiting_owner: 1 })}>{tu("Review and match")}</Link>
                </div>
            )}

            {justVerified && (
                <section className="panel receive-confirmed" role="status">
                    <CheckCircle2 size={20} />
                    <div>
                        <strong>{tu("Verified")} {justVerified.internal_package_id}</strong>
                        <p>
                            {justVerified.customer ? `${justVerified.customer} · ` : ''}
                            {justVerified.courier_tracking_number}
                            {justVerified.quantity ? ` · ${justVerified.quantity} ${tu("received")}` : ''}
                            {justVerified.weight ? ` · ${justVerified.weight} kg` : ''}
                            {justVerified.location ? ` · ${justVerified.location}` : ''}
                        </p>
                        <small>
                            {new Date(justVerified.verified_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}
                            {justVerified.verified_by ? ` · ${tu("by")} ${justVerified.verified_by}` : ''} · {tu("customer updates queued")}
                        </small>
                        {/* This carton was just measured, so its price can be
                            worked out for the first time — and the desk that
                            typed the numbers is the right audience for it. */}
                        <CartonPriceNote price={justVerified.price} />
                    </div>
                </section>
            )}

            {bulkResult && (
                <section className="panel bulk-result-clean">
                    <div className="bulk-result-head">
                        <CheckCircle2 size={18} />
                        <div>
                            <h2>{tu("Packing list processed")}</h2>
                            <p>{bulkResult.total_received ?? bulkResult.received} {tu("received")} · {bulkResult.assigned?.length || 0} {tu("assigned")} · {bulkResult.messages} {tu("customer message(s) queued")}</p>
                        </div>
                    </div>
                    <div className="bulk-result-grid">
                        {bulkResult.assigned?.length > 0 && (
                            <div className="bulk-result-block success">
                                <h3><CheckCircle2 size={14} /> {tu("Auto-matched")} ({bulkResult.assigned.length})</h3>
                                <div className="bulk-chips">{bulkResult.assigned.map(item => <span key={item.tracking}>{item.tracking} → {item.customer}</span>)}</div>
                            </div>
                        )}
                        {bulkResult.unmatched?.length > 0 && (
                            <div className="bulk-result-block danger">
                                <h3><AlertTriangle size={14} /> {tu("Needs owner")} ({bulkResult.unmatched.length})</h3>
                                <div className="bulk-chips">{bulkResult.unmatched.map(item => <span key={item.tracking}>{item.tracking}{item.mark ? ` · ${item.mark}` : ''}</span>)}</div>
                            </div>
                        )}
                        {bulkResult.duplicates?.length > 0 && (
                            <div className="bulk-result-block danger">
                                {/* A row the records refused. It is named here rather
                                    than dropped: "the list was taken, except these two"
                                    is something a desk can act on. */}
                                <h3><AlertTriangle size={14} /> {tu("Refused by the records")} ({bulkResult.duplicates.length})</h3>
                                <div className="bulk-chips">{bulkResult.duplicates.map(item => <span key={item.tracking}>{item.tracking}{item.mark ? ` · ${item.mark}` : ''}</span>)}</div>
                                <small>{tu("These numbers are already on file under a different spelling, or in a form the records will not accept twice. Nothing was filed for them.")}</small>
                            </div>
                        )}
                        {bulkResult.already_received?.length > 0 && (
                            <div className="bulk-result-block neutral">
                                <h3><Check size={14} /> {tu("Already received")} ({bulkResult.already_received.length})</h3>
                                <div className="bulk-chips">{bulkResult.already_received.map(item => <span key={item.tracking}>{item.tracking}</span>)}</div>
                            </div>
                        )}
                    </div>
                </section>
            )}

            {!matchedMode && <div className="receive-tabs">
                <button type="button" className={activeTab === 'bulk' ? 'active' : ''} onClick={() => setActiveTab('bulk')}>
                    <ClipboardList size={16} /> {tu("Bulk receive")}
                    {pasted.length > 0 && <b>{pasted.length}</b>}
                </button>
                <button type="button" className={activeTab === 'single' ? 'active' : ''} onClick={() => setActiveTab('single')}>
                    <ScanLine size={16} /> {tu("Single package")}
                </button>
            </div>}

            {activeTab === 'bulk' && (
                <div className="receive-layout-clean receive-layout">
                    <div className="receive-main receive-primary">
                        <div className="panel bulk-clean-card bulk-panel">
                            <div className="bulk-clean-head">
                                <div className="bulk-head-title">
                                    <h2>{tu("Paste packing list")}</h2>
                                    <div className="bulk-head-tools">
                                        <button
                                            type="button"
                                            className="btn btn-primary btn-sm"
                                            onClick={() => noteInput.current?.click()}
                                            disabled={noteLoading}
                                            data-photograph-page
                                        >
                                            <Camera size={14} /> {noteLoading ? tu("Reading the page…") : tu("Photograph a packing list")}
                                        </button>
                                        <button
                                            type="button"
                                            className="receive-help-toggle"
                                            onClick={() => setShowHelp(v => !v)}
                                            aria-label={tu("How receiving works")}
                                            aria-expanded={showHelp}
                                            title={tu("How receiving works")}
                                        >?</button>
                                    </div>
                                    {showHelp && (
                                        <ol className="receive-help-pop">
                                            <li><strong>{tu("Paste list")}</strong> {tu("From Excel or supplier")}</li>
                                            <li><strong>{tu("Add mark")}</strong> {tu("C-0042 helps auto-match")}</li>
                                            <li><strong>{tu("Receive")}</strong> {tu("Notify customers auto")}</li>
                                        </ol>
                                    )}
                                </div>
                                <FormField label={tu("Warehouse")} className="bulk-warehouse-select">
                                    <select value={bulkForm.data.warehouse_id} onChange={e => bulkForm.setData('warehouse_id', e.target.value)}>
                                        {warehouses.map(w => <option key={w.id} value={w.id}>{warehouseOptionLabel(w)}</option>)}
                                    </select>
                                </FormField>
                            </div>

                            <div className="bulk-textarea-wrap">
                                <textarea
                                    className="bulk-textarea-clean bulk-textarea"
                                    rows={16}
                                    value={bulkForm.data.tracking_numbers}
                                    onChange={e => bulkForm.setData({ ...bulkForm.data, tracking_numbers: e.target.value, page_rows: '' })}
                                    placeholder={tu("One tracking number per line. Add shipping mark after space or tab.")}
                                />
                            </div>

                            <div className="ai-assist-bar">
                                <div className="ai-assist-label">
                                    <Wand2 size={14} /> <strong>{tu("Smart assist")}</strong> <span>{tu("For messy lists, WeChat, Chinese text, photos")}</span>
                                </div>
                                <div className="ai-assist-actions">
                                    <button type="button" className="btn btn-secondary btn-sm" onClick={aiParse} disabled={aiLoading || !bulkForm.data.tracking_numbers.trim()}>
                                        <Bot size={14} /> {aiLoading ? tu("Parsing…") : tu("AI Parse")}
                                    </button>
                                    {/* The page reader. A photograph of a packing list —
                                        the notebook page, the supplier's sheet — rendered as rows. */}
                                    <input
                                        ref={noteInput}
                                        type="file"
                                        accept="image/*"
                                        capture="environment"
                                        onChange={photographPage}
                                        style={{ display: 'none' }}
                                        data-note-input
                                    />
                                    {aiPreview && (
                                        <button type="button" className="btn btn-primary btn-sm" onClick={applyAiResults}>
                                            <Check size={14} /> {tu("Apply")}
                                        </button>
                                    )}
                                </div>
                            </div>
                            {aiError && <div className="ai-error-clean"><AlertTriangle size={14} /> {aiError}</div>}
                            {aiPreview && (
                                <div className="ai-preview-clean">
                                    {aiPreview.source === 'photo' && notePhoto && (
                                        <div className="ai-photo-row" data-page-rendering>
                                            <img src={notePhoto} alt={tu("The page you photographed")} className="ai-photo-thumb" />
                                            <div className="ai-photo-copy">
                                                <strong>{tu("Read from your photograph")}</strong>
                                                {aiPreview.page?.kind && <span>{aiPreview.page.kind}</span>}
                                                {aiPreview.summary.total > 0 && (
                                                    <small>
                                                        {tu("Descriptions, cartons and weights stay here for you to check against the page. Apply carries the numbers and marks into the receiving list.")}
                                                    </small>
                                                )}
                                            </div>
                                        </div>
                                    )}
                                    {aiPreview.page?.note && (
                                        <div className="ai-error-clean" data-page-note>
                                            <AlertTriangle size={14} /> {aiPreview.page.note}
                                        </div>
                                    )}
                                    <div className="ai-summary-clean">
                                        <span><strong>{aiPreview.summary.total}</strong> {tu("found")}</span>
                                        <span className="ai-tag high">{aiPreview.summary.high_confidence} {tu("high")}</span>
                                        <span className="ai-tag customer">{aiPreview.summary.with_customer} {tu("matched")}</span>
                                        {aiPreview.summary.already_exists > 0 && <span className="ai-tag exists">{aiPreview.summary.already_exists} {tu("exists")}</span>}
                                        {(aiPreview.summary.needs_review || 0) > 0 && <span className="ai-tag check">{aiPreview.summary.needs_review} {tu("to check")}</span>}
                                    </div>
                                    <div className="ai-table-wrap">
                                        {aiPreview.source === 'photo' ? (
                                            /* THE PAGE'S OWN COLUMNS, AND EVERY ROW EDITABLE.
                                               ──────────────────────────────────────────────────
                                               A photographed notebook page carries what a pasted
                                               number cannot: the goods, how many cartons, the
                                               weight. It is also the reading most likely to be
                                               wrong somewhere, because it is a handwriting read
                                               by a machine — so each line is a field the desk can
                                               correct, not a picture they must re-type. A table
                                               of inputs would be unreadable on the phone this desk
                                               actually uses, so a line is one block of labelled
                                               fields that wraps, and the same block is a table row
                                               when there is room. */
                                            <div className="page-rows" data-page-rows>
                                                <div className="page-row page-row-head" aria-hidden="true">
                                                    <span>{tu("Tracking")}</span>
                                                    <span>{tu("Mark")}</span>
                                                    <span>{tu("Goods")}</span>
                                                    <span>{tu("Ctns")}</span>
                                                    <span>{tu("Weight")}</span>
                                                    <span>{tu("Customer")}</span>
                                                </div>
                                                {aiPreview.rows.slice(0, 40).map((row, idx) => (
                                                    <div
                                                        className={`page-row ${row.already_exists ? 'row-exists' : row.confidence}`}
                                                        key={idx}
                                                        data-page-row
                                                        data-tracking={row.tracking}
                                                    >
                                                        <label className="page-cell page-cell-tracking">
                                                            <span>{tu("Tracking")}</span>
                                                            <input
                                                                value={row.tracking || ''}
                                                                onChange={e => editPageRow(idx, 'tracking', e.target.value)}
                                                                inputMode="text"
                                                                autoComplete="off"
                                                                spellCheck={false}
                                                                data-edit="tracking"
                                                            />
                                                            {row.is_valid_tracking === false && (
                                                                <small className="ai-tag check">{tu("Not a courier number")}</small>
                                                            )}
                                                            {row.already_exists && (
                                                                <small className="ai-tag exists">
                                                                    {tu("Already received")}
                                                                    {row.existing_status ? ` · ${row.existing_status}` : ''}
                                                                </small>
                                                            )}
                                                        </label>
                                                        <label className="page-cell">
                                                            <span>{tu("Mark")}</span>
                                                            <input
                                                                value={row.mark || ''}
                                                                onChange={e => editPageRow(idx, 'mark', e.target.value)}
                                                                placeholder={tu("No mark on this line")}
                                                                autoComplete="off"
                                                                spellCheck={false}
                                                                data-edit="mark"
                                                            />
                                                        </label>
                                                        <label className="page-cell page-cell-goods">
                                                            <span>{tu("Goods")}</span>
                                                            <input
                                                                value={row.description || ''}
                                                                onChange={e => editPageRow(idx, 'description', e.target.value)}
                                                                placeholder={tu("Not stated on the page")}
                                                                autoComplete="off"
                                                                data-edit="description"
                                                            />
                                                        </label>
                                                        <label className="page-cell page-cell-number">
                                                            <span>{tu("Ctns")}</span>
                                                            <input
                                                                value={row.cartons ?? ''}
                                                                onChange={e => editPageRow(idx, 'cartons', e.target.value)}
                                                                inputMode="numeric"
                                                                placeholder="—"
                                                                data-edit="cartons"
                                                            />
                                                        </label>
                                                        <label className="page-cell page-cell-number">
                                                            <span>{tu("Weight")}</span>
                                                            <input
                                                                value={row.weight_kg ?? ''}
                                                                onChange={e => editPageRow(idx, 'weight_kg', e.target.value)}
                                                                inputMode="decimal"
                                                                placeholder="—"
                                                                data-edit="weight_kg"
                                                            />
                                                        </label>
                                                        <div className="page-cell page-cell-customer">
                                                            <span>{tu("Customer")}</span>
                                                            <div>
                                                                {row.suggested_customer
                                                                    ? <><strong>{row.suggested_customer.name}</strong> <small>({row.suggested_customer.code})</small></>
                                                                    : <small>{tu("No importer matched yet")}</small>}
                                                                <span className={`confidence-badge ${row.confidence}`}>{row.confidence}</span>
                                                            </div>
                                                            <button type="button" className="text-button page-row-remove" onClick={() => removePageRow(idx)}>
                                                                <Trash2 size={13} /> {tu("Remove line")}
                                                            </button>
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        ) : (
                                            <div className="ai-tiles" data-ai-list="preview">
                                                {aiPreview.rows.slice(0, 20).map((row, idx) => (
                                                    <article key={idx} className={`ai-tile ${row.already_exists ? 'row-exists' : row.confidence}`}>
                                                        <div className="ai-tile-top">
                                                            <code>{row.tracking}</code>
                                                            <span className={`confidence-badge ${row.confidence}`}>{row.confidence}</span>
                                                        </div>
                                                        <div className="ai-tile-bot">
                                                            <span>{row.mark || '—'}</span>
                                                            <span>{row.suggested_customer ? <><strong>{row.suggested_customer.name}</strong> <small>({row.suggested_customer.code})</small></> : '—'}</span>
                                                        </div>
                                                    </article>
                                                ))}
                                            </div>
                                        )}
                                        {aiPreview.rows.length > (aiPreview.source === 'photo' ? 40 : 20) && (
                                            <div className="ai-more">+ {aiPreview.rows.length - (aiPreview.source === 'photo' ? 40 : 20)} {tu("more rows")}</div>
                                        )}
                                    </div>
                                    {(aiPreview.unread_lines?.length || 0) > 0 && (
                                        <div className="ai-unread">
                                            <div className="ai-unread-head">
                                                <AlertTriangle size={14} />
                                                <strong>{tu("Unread lines")}</strong>
                                                <span>{aiPreview.unread_lines.length}</span>
                                            </div>
                                            <ul>
                                                {aiPreview.unread_lines.slice(0, 5).map((line, idx) => (
                                                    <li key={idx}>{line}</li>
                                                ))}
                                            </ul>
                                            {aiPreview.unread_lines.length > 5 && (
                                                <div className="ai-more">+ {aiPreview.unread_lines.length - 5} {aiPreview.unread_lines.length - 5 === 1 ? tu("more line") : tu("more lines")}</div>
                                            )}
                                            <small>{tu("Nothing is invented for these lines. If you know the number, add it by hand.")}</small>
                                            {aiPreview.ai_enabled && (
                                                <button
                                                    type="button"
                                                    className="btn btn-secondary btn-sm"
                                                    onClick={retryUnread}
                                                    disabled={aiLoading}
                                                    style={{ marginTop: 10, width: '100%', minHeight: 44 }}
                                                >
                                                    {aiLoading ? tu("Parsing…") : tu("Ask the server read again")}
                                                </button>
                                            )}
                                        </div>
                                    )}
                                </div>
                            )}

                            {aiPreview?.rows?.length > 0 && (
                                <div className="bulk-apply-warning">
                                    {/* The owner, 29 September 2026, after a failed batch:
                                        "After using the AI parser, I didn't apply before
                                        receiving all." The reading is not the only thing
                                        Apply does — it is what turns the AI's rows into the
                                        list — so a desk that skips it must be told, not
                                        guessed at. Receiving still works (the door reads the
                                        paste by itself), but the desk should know which list
                                        it is about to receive. */}
                                    <AlertTriangle size={14} />
                                    <span>{tu("You have not applied the AI result. Receive all will read the list exactly as you pasted it.")}</span>
                                    <button type="button" className="btn btn-secondary btn-sm" onClick={applyAiResults}>
                                        {tu("Apply it first")}
                                    </button>
                                </div>
                            )}
                            <div className="bulk-clean-footer bulk-sticky-footer">
                                <PrimaryButton onClick={submitBulk} disabled={bulkForm.processing || pasted.length === 0} icon={CheckCircle2} className="bulk-receive-all">
                                    {bulkForm.processing ? tu("Receiving…") : tu("Receive all")}
                                </PrimaryButton>
                            </div>
                        </div>
                    </div>

                </div>
            )}

            {activeTab === 'single' && (
                <div className="single-layout">
                    {!matchedMode && <div className="panel scan-clean-card scan-panel">
                        <div className="scan-clean-head">
                            <span className="scan-symbol"><ScanLine size={20} /></span>
                            <div><h2>{tu("Verify one package")}</h2><p>{tu("Enter Chinese domestic courier number or scan the sticker")}</p></div>
                        </div>
                        <form className="scan-clean-form" onSubmit={search}>
                            <div className="scan-input-wrap">
                                <Search size={18} />
                                <input value={query} onChange={e => setQuery(e.target.value)} placeholder={tu("e.g. 773429255526095 or YT893472501CN")} />
                            </div>
                            <PrimaryButton type="submit" icon={ArrowRight}>{tu("Find package")}</PrimaryButton>
                        </form>
                        <div style={{marginTop:14, paddingTop:14, borderTop:'1px solid #F0ECE3', display:'flex', flexDirection:'column', gap:10}}>
                            <div style={{display:'flex', alignItems:'center', gap:8, fontSize: 14.5, color:'#6F767D', fontWeight:600}}>
                                <ScanLine size={14} /> {tu("Or scan the courier label")}
                            </div>
                            <TrackingLabelScanner
                                listenOpenEvent
                                /* A photograph that held no barcode is very often a
                                   page. The desk's own photograph is offered straight
                                   back to them, one tap from being read as a list. */
                                onPhotoUnread={(photo) => setPageCandidate(photo)}
                                onDetected={(result) => {
                                const trackingNumber = typeof result === 'string' ? result : result.tracking;
                                const photo = typeof result === 'object' ? result.photo : null;
                                const method = typeof result === 'object' ? result.method : '';
                                setQuery(trackingNumber);
                                if (photo) {
                                    setScannedLabelPhoto(photo);
                                    setScannedLabelMethod(method);
                                    matchedForm.setData('label_photo', photo);
                                    matchedForm.setData('label_scan_method', method);
                                    unknownForm.setData('label_photo', photo);
                                    unknownForm.setData('label_scan_method', method);
                                    correctForm.setData('label_photo', photo);
                                    correctForm.setData('label_scan_method', method);
                                    if (matchedPackage?.id) {
                                        fetch(route('receive.label-photo', matchedPackage.id), {
                                            method: 'POST',
                                            headers: {
                                                'Content-Type': 'application/json',
                                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                                'Accept': 'application/json',
                                            },
                                            body: JSON.stringify({ label_photo: photo, label_scan_method: method, tracking_number: trackingNumber }),
                                        }).catch(()=>{});
                                    }
                                }
                                router.get(route('receive.index'), { tracking: trackingNumber }, { preserveState: true, preserveScroll: true, only: ['tracking','matchedPackage','searched','suggestions'] });
                            }} />
                            {pageCandidate && (
                                /* The desk took a photo and the phone found no barcode
                                   on it — which, at this desk, usually means the paper
                                   is a packing list. Their own photograph is offered
                                   straight back, one tap from being read as a page. */
                                <div className="receive-label-preview" data-page-candidate style={{display:'flex', gap:10, alignItems:'center', background:'#FFF8E7', border:'1px solid #F0DFB5', borderRadius:10, padding:10}}>
                                    <img src={pageCandidate} alt={tu("The photo you took")} style={{width:64, height:64, objectFit:'cover', borderRadius:6, border:'1px solid #d1d5db', flex:'0 0 auto'}} />
                                    <div style={{fontSize: 14.5, lineHeight:1.4, minWidth:0}}>
                                        <strong style={{color:'#8A5A00'}}>{tu('No barcode on that photo')}</strong><br/>
                                        <span style={{color:'#6F767D'}}>{tu('If it is a packing list, read the whole page with the AI.')}</span><br/>
                                        <div style={{display:'flex', gap:8, marginTop:6, flexWrap:'wrap'}}>
                                            <button type="button" className="btn btn-secondary btn-sm" style={{minHeight:36}} onClick={() => { const photo = pageCandidate; setPageCandidate(null); readScannedPhotoAsPage(photo); }}>
                                                <Camera size={14} /> {tu('Read it as a packing list')}
                                            </button>
                                            <button type="button" className="text-button" style={{fontSize:15, minHeight:32}} onClick={() => setPageCandidate(null)}>{tu('Not a list')}</button>
                                        </div>
                                    </div>
                                </div>
                            )}
                            {scannedLabelPhoto && (
                                <div className="receive-label-preview" style={{display:'flex', gap:10, alignItems:'center', background:'#E6F1EB', border:'1px solid #CFE4D8', borderRadius:10, padding:10}}>
                                    <img src={scannedLabelPhoto} alt={tu("Scanned label")} style={{width:64, height:64, objectFit:'cover', borderRadius:6, border:'1px solid #d1d5db', flex:'0 0 auto'}} />
                                    <div style={{fontSize: 14.5, lineHeight:1.4, minWidth:0}}>
                                        <strong style={{color:'#16714F'}}>{tu('Photo saved with this package')}</strong><br/>
                                        <span style={{color:'#6F767D', wordBreak:'break-all'}}>{tu('Attached to')} {query}</span><br/>
                                        <button type="button" className="text-button" style={{fontSize: 15, minHeight:32}} onClick={()=>{setScannedLabelPhoto(null); setScannedLabelMethod(''); matchedForm.setData('label_photo',''); unknownForm.setData('label_photo',''); correctForm.setData('label_photo','');}}>{tu('Remove photo')}</button>
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>}

                    {/* Everything a search produces — the match, the near-miss list, the
                        idle card — starts here. On a phone this is below the fold, so the
                        answer is brought up under the sticky header instead of leaving the
                        reader looking at the search box wondering whether it worked. */}
                    <div ref={resultsRef} className="receive-result-anchor" />

                    {!searched && (
                        <div className="receive-idle-clean">
                            <div className="idle-illustration"><Package size={42} /></div>
                            <h3>{tu("Ready to verify")}</h3>
                            <p>{tu("Search a tracking number to record weight, size, condition and location.")}</p>
                        </div>
                    )}

                    {searched && matchedPackage && (
                        <form onSubmit={receive} className="matched-stack">
                            <div className="rv-topbar">
                                <Link href={route('receive.index')} className="rv-cancel"><ArrowLeft size={18} /> {tu("Cancel scan")}</Link>
                                <div className="rv-topbar-title"><small>{tu("Receiving")}</small><strong>{matchedPackage.courier_tracking_number || matchedPackage.internal_package_id}</strong></div>
                            </div>
                            <div className="match-banner">
                                <CheckCircle2 size={18} />
                                <span><strong>{tu("Package matched")}</strong><small>{matchedPackage.customer ? `${tu("Expected for")} ${matchedPackage.customer.name}` : tu("No importer assigned yet")}</small></span>
                            </div>

                            {/* A verification that did not save must never look like one that did.
                                Standing at the rack with a phone, "the form is still here" is not a
                                signal — this is. */}
                            {Object.keys(matchedForm.errors).length > 0 && (
                                <div className="panel receive-failed" ref={errorRef} role="alert">
                                    <AlertTriangle size={18} />
                                    <div>
                                        <strong>{tu("NOT verified — this carton is still expected")}</strong>
                                        <ul>
                                            {Object.entries(matchedForm.errors).map(([field, message]) => (
                                                <li key={field}><span>{FIELD_LABELS[field] || humanField(field)}</span> — {message}</li>
                                            ))}
                                        </ul>
                                        <small>{tu("Fill the items above and save again. Nothing has been sent to the customer.")}</small>
                                    </div>
                                </div>
                            )}
                            <div className="panel package-match-card">
                                <div className="match-head">
                                    <div><span className="eyebrow">{tu("Package")}</span><h2>{matchedPackage.description}</h2><p>{matchedPackage.internal_package_id} · {matchedPackage.courier_tracking_number}</p></div>
                                    <PackageStatusBadge status={matchedPackage.current_status} />
                                </div>
                                <div className="matched-details">
                                    <div className="matched-customer">
                                        <Avatar name={matchedPackage.customer?.name} tone="violet" />
                                        <span><small>{tu("Customer")}</small><strong>{matchedPackage.customer?.name}</strong><em>{matchedPackage.current_shipping_mark || matchedPackage.customer?.shipping_mark || matchedPackage.customer?.customer_code} · {matchedPackage.customer?.customer_code}</em></span>
                                    </div>
                                    <div><small>{tu("Supplier")}</small><strong>{matchedPackage.supplier || '—'}</strong></div>
                                    <div><small>{tu("Method")}</small><MethodBadge method={matchedPackage.shipping_method} /></div>
                                    <div><small>{tu("Qty")}</small><strong>{matchedPackage.expected_quantity} {matchedPackage.quantity_unit}</strong></div>
                                </div>
                            </div>
                            {scannedLabelPhoto && (
                                <div className="panel receive-label-preview" style={{padding:12, display:'flex', gap:12, alignItems:'center', border:'1px solid #CFE4D8', background:'#E6F1EB', borderRadius:10}}>
                                    <img src={scannedLabelPhoto} alt={tu("Label proof")} style={{width:96, height:96, objectFit:'cover', borderRadius:8, flex:'0 0 auto'}} />
                                    <div style={{fontSize: 15, lineHeight:1.5, minWidth:0}}>
                                        <strong>{tu('Label photo attached')}</strong><br/>
                                        <span style={{color:'#6F767D', wordBreak:'break-all'}}>{tu('Saved with')} {matchedPackage?.courier_tracking_number}</span>
                                    </div>
                                </div>
                            )}
                            <div className="panel verification-card">
                                <div className="section-title"><div><span>2</span><h2>{tu("Record physical details")}</h2></div></div>
                                                                {detailsInGhana && (
                                    <p className="form-note">{tu("Your company records weight and measurements when the cargo reaches Ghana. Receive the carton here with its tracking number; the details are recorded later on the Cargo details page.")}</p>
                                )}
<div className="rv-fields">
                                    <FormField label={tu("China warehouse")} required error={matchedForm.errors.warehouse_id}>
                                        <select value={matchedForm.data.warehouse_id} onChange={e => matchedForm.setData('warehouse_id', e.target.value)}>
                                            {warehouses.map(w => <option key={w.id} value={w.id}>{warehouseOptionLabel(w)}</option>)}
                                        </select>
                                    </FormField>
                                    {!detailsInGhana && <>
                                        <div className="rv-row2">
                                            <FormField label={tu("Weight (kg)")} required error={matchedForm.errors.actual_weight}>
                                                <input type="number" inputMode="decimal" step="0.01" value={matchedForm.data.actual_weight} onChange={e => matchedForm.setData('actual_weight', e.target.value)} />
                                            </FormField>
                                            <FormField label={tu("Qty")} required error={matchedForm.errors.received_quantity}>
                                                <input type="number" inputMode="numeric" min="1" value={matchedForm.data.received_quantity} onChange={e => matchedForm.setData('received_quantity', e.target.value)} />
                                            </FormField>
                                        </div>
                                        <div>
                                            <span className="rv-label">{tu("Dimensions (cm)")}</span>
                                            <div className="rv-dims-row">
                                                <input type="number" inputMode="decimal" step="0.1" aria-label={tu("Length (cm)")} placeholder="L" value={matchedForm.data.length_cm} onChange={e => matchedForm.setData('length_cm', e.target.value)} />
                                                <span>×</span>
                                                <input type="number" inputMode="decimal" step="0.1" aria-label={tu("Width (cm)")} placeholder="W" value={matchedForm.data.width_cm} onChange={e => matchedForm.setData('width_cm', e.target.value)} />
                                                <span>×</span>
                                                <input type="number" inputMode="decimal" step="0.1" aria-label={tu("Height (cm)")} placeholder="H" value={matchedForm.data.height_cm} onChange={e => matchedForm.setData('height_cm', e.target.value)} />
                                            </div>
                                        </div>
                                        <FormField label={tu("Storage location")} required error={matchedForm.errors.warehouse_location}>
                                            <input value={matchedForm.data.warehouse_location} onChange={e => matchedForm.setData('warehouse_location', e.target.value)} placeholder={tu("e.g. A-04")} />
                                        </FormField>
                                        <div>
                                            <span className="rv-label">{tu("Condition")} *</span>
                                            <div className="rv-pills" role="group" aria-label={tu("Condition")}>
                                                {RV_CONDITIONS.map(c => (
                                                    <button key={c.value} type="button" className="rv-pill" aria-pressed={matchedForm.data.condition === c.value} onClick={() => matchedForm.setData('condition', c.value)}>{tu(c.label)}</button>
                                                ))}
                                            </div>
                                            {matchedForm.errors.condition && <small className="rv-error">{matchedForm.errors.condition}</small>}
                                        </div>
                                    </>}
                                    <div>
                                        {noteOpen || matchedForm.data.internal_notes ? (
                                            <FormField label={tu("Internal note")}>
                                                <textarea value={matchedForm.data.internal_notes} onChange={e => matchedForm.setData('internal_notes', e.target.value)} placeholder={tu("Optional warehouse note")} />
                                            </FormField>
                                        ) : (
                                            <button type="button" className="text-button" onClick={() => setNoteOpen(true)}>+ {tu("Add note")}</button>
                                        )}
                                    </div>
                                </div>
                                <div className="rv-confirm-bar">
                                    <PrimaryButton type="submit" icon={CheckCircle2}>{tu("Confirm warehouse receipt")}</PrimaryButton>
                                </div>
                            </div>
                        </form>
                    )}

                    {/* A scanned group barcode: the whole shipment, listed and
                        ready to book in one action. 200 cartons is 200 scans
                        otherwise, which is the thing the owner asked about. */}
                    {searched && !matchedPackage && group && (
                        <div className="panel receive-group-panel">
                            <div className="receive-group-head">
                                <span className="receive-group-badge"><Boxes size={20} /></span>
                                <div>
                                    <h3>{tu("Group :value1 — :value2 cartons", { value1: group.reference, value2: group.cartons })}</h3>
                                    <p>
                                        {group.importer}
                                        {group.importer_code ? ` · ${group.importer_code}` : ''}
                                        {group.destination ? ` · ${tu("to")} ${group.destination}` : ''}
                                    </p>
                                </div>
                            </div>

                            {group.awaiting.length === 0 ? (
                                <p className="receive-group-done">{tu("Every carton in this group has already been booked in.")}</p>
                            ) : (
                                <>
                                    <p className="receive-group-note">
                                        {group.awaiting.length === group.cartons
                                            ? tu("Nothing in this group has arrived yet. Confirm once and every carton below is booked in together.")
                                            : tu(":value1 of :value2 cartons are still waiting to be booked in.", { value1: group.awaiting.length, value2: group.cartons })}
                                    </p>
                                    <ul className="receive-group-list">
                                        {group.awaiting.map(number => <li key={number}>{number}</li>)}
                                    </ul>
                                    {group.booked.length > 0 && (
                                        <p className="receive-group-booked">{tu("Already booked in")}: {group.booked.join(', ')}</p>
                                    )}
                                    <div className="receive-group-actions">
                                        <label>
                                            {tu("Warehouse")}
                                            <select value={bulkForm.data.warehouse_id} onChange={event => bulkForm.setData('warehouse_id', event.target.value)}>
                                                {warehouses.map(house => <option key={house.id} value={house.id}>{warehouseOptionLabel(house)}</option>)}
                                            </select>
                                        </label>
                                        <PrimaryButton
                                            icon={CheckCircle2}
                                            disabled={bulkForm.processing || !bulkForm.data.warehouse_id}
                                            onClick={() => {
                                                // Reuses the tested bulk-receive path: the
                                                // group is not a second way to change a
                                                // status, it is a shortcut into the one
                                                // that already exists.
                                                bulkForm.transform(() => ({
                                                    warehouse_id: bulkForm.data.warehouse_id,
                                                    tracking_numbers: group.awaiting.join('\n'),
                                                }));
                                                submitBulk({ preventDefault() {} });
                                            }}
                                        >
                                            {tu("Book in :value1 cartons", { value1: group.awaiting.length })}
                                        </PrimaryButton>
                                    </div>
                                </>
                            )}
                        </div>
                    )}

                    {searched && !matchedPackage && !group && (
                        <>
                            {suggestions.length > 0 && (
                                <div className="panel receive-suggestion-panel" style={{border:'2px solid #C08A22', background:'#F8F0DD', padding:16}}>
                                    <div style={{display:'flex', gap:12, alignItems:'flex-start', marginBottom:14}}>
                                        <span style={{background:'#F8F0DD', borderRadius:8, padding:8, display:'inline-flex', flex:'0 0 auto'}}><Sparkles size={20} color="#A5761B" /></span>
                                        <div style={{flex:1, minWidth:0}}>
                                            <h3 style={{margin:0, fontSize: 17, fontWeight:700, color:'#8A6116', lineHeight:1.3}}>{tu("Did you mean?")} {suggestions.length} {suggestions.length===1 ? tu("close match") : tu("close matches")} {tu("for")} <code style={{background:'#F8F0DD', padding:'2px 6px', borderRadius:4, wordBreak:'break-all'}}>{tracking}</code></h3>
                                            <p style={{margin:'6px 0 0', fontSize: 15, color:'#a16207', lineHeight:1.5}}>{tu("A single missing or extra digit is common. The scan is the label. The typed Expected may have a typo.")}</p>
                                        </div>
                                    </div>

                                    <div style={{display:'flex', flexDirection:'column', gap:12}}>
                                        {suggestions.map(s => (
                                            <div key={s.id} className="receive-suggestion-card" style={{background:'#fff', border:'1px solid #EBD9B4', borderRadius:10, padding:14, display:'flex', flexDirection:'column', gap:10}}>
                                                <div style={{display:'flex', justifyContent:'space-between', gap:12, flexWrap:'wrap'}}>
                                                    <div style={{flex:1, minWidth:220}}>
                                                        <div style={{display:'flex', gap:8, alignItems:'center', flexWrap:'wrap'}}>
                                                            <strong style={{fontSize: 16}}>{s.internal_package_id}</strong>
                                                            <StatusBadge status="package_expected" />
                                                            {s.is_one_char_off && <span style={{background:'#dcfce7', color:'#16714F', fontSize: 13, padding:'3px 8px', borderRadius:999, fontWeight:700}}>{tu("1 digit off")}</span>}
                                                            <span style={{fontSize: 14.5, color:'#6F767D'}}>dist {s.distance}</span>
                                                        </div>
                                                        <div style={{marginTop:8, fontSize: 15, lineHeight:1.5}}>
                                                            <div style={{display:'flex', flexWrap:'wrap', gap:6, alignItems:'center'}}><span style={{color:'#6F767D', fontSize: 14.5}}>{tu("Scanned (label):")}</span> <code style={{background:'#F0ECE3', padding:'3px 8px', borderRadius:6, fontWeight:700, fontSize: 15, wordBreak:'break-all'}}>{s.scanned}</code> <span style={{color:'#6F767D', fontSize: 14.5}}>({s.scanned.length}{' '}{tu("digits)")}</span></div>
                                                            <div style={{display:'flex', flexWrap:'wrap', gap:6, alignItems:'center', marginTop:6}}><span style={{color:'#6F767D', fontSize: 14.5}}>{tu("Expected (typed):")}</span> <code style={{background:'#F8F0DD', padding:'3px 8px', borderRadius:6, fontSize: 15, wordBreak:'break-all'}}>{s.courier_tracking_number}</code> <span style={{color:'#6F767D', fontSize: 14.5}}>({s.courier_tracking_number.length}{' '}{tu("digits)")}</span></div>
                                                            {s.hint && <div style={{marginTop:8, color:'#A5761B', fontSize: 14.5, lineHeight:1.5, background:'#F8F0DD', padding:'6px 8px', borderRadius:6, border:'1px dashed #C08A22'}}><Info size={12} style={{display:'inline', verticalAlign:'middle', marginRight:4}} /> {s.hint}</div>}
                                                            <div style={{marginTop:8, display:'flex', flexWrap:'wrap', gap:6, alignItems:'center'}}><strong>{s.customer_name}</strong> <small style={{color:'#6F767D'}}>({s.customer_code})</small> <span style={{color:'#8B9299'}}>·</span> <span>{s.description || '—'}</span> <span style={{color:'#8B9299'}}>·</span> <span>{s.expected_quantity} cartons</span> <MethodBadge method={s.shipping_method} /></div>
                                                        </div>
                                                    </div>
                                                    <div className="receive-suggestion-actions" style={{display:'flex', gap:8, alignItems:'flex-start', flexWrap:'wrap'}}>
                                                        <Link href={route('packages.show', s.id)} className="btn btn-secondary" style={{minHeight:44}}>{tu("View")}</Link>
                                                        <button type="button" className="btn btn-primary" style={{minHeight:44}} onClick={()=>startCorrection(s)}><Edit3 size={14} /> {tu("Correct & Receive")}</button>
                                                    </div>
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    {correcting && (
                                        <form onSubmit={submitCorrection} className="panel receive-correction-form" style={{marginTop:16, background:'#fff', border:'1px solid #E4DDD1', borderRadius:12, padding:16}}>
                                            <h4 style={{margin:'0 0 8px', fontSize: 16, fontWeight:700, lineHeight:1.3}}><CheckCircle2 size={16} style={{display:'inline', verticalAlign:'middle', marginRight:6}} /> {tu("Correct")} {correcting.internal_package_id} {tu("and receive")}</h4>
                                            <p style={{margin:'0 0 12px', fontSize: 15, color:'#6F767D', lineHeight:1.5}}>{tu("This will update")} <code style={{wordBreak:'break-all'}}>{correcting.courier_tracking_number}</code> → <code style={{fontWeight:700, wordBreak:'break-all'}}>{tracking}</code> {tu("and mark as received. The old number is kept in internal notes.")}</p>

                                            {scannedLabelPhoto && (
                                                <div className="receive-label-preview" style={{marginBottom:12, display:'flex', gap:10, alignItems:'center', background:'#E6F1EB', border:'1px solid #CFE4D8', borderRadius:8, padding:10}}>
                                                    <img src={scannedLabelPhoto} alt={tu("Label proof")} style={{width:80, height:80, objectFit:'cover', borderRadius:6, flex:'0 0 auto'}} />
                                                    <div style={{fontSize: 14.5}}><strong>{tu('Photo will be saved with package')}</strong></div>
                                                </div>
                                            )}

                                            <div className="form-grid measurement-grid">
                                                <FormField label={tu("Scanned tracking (label)")} required error={correctForm.errors.scanned_tracking}>
                                                    <input value={correctForm.data.scanned_tracking} onChange={e=>correctForm.setData('scanned_tracking', e.target.value)} style={{minHeight:44}} />
                                                </FormField>
                                                <FormField label={tu("China warehouse")} required error={correctForm.errors.warehouse_id}>
                                                    <select value={correctForm.data.warehouse_id} onChange={e=>correctForm.setData('warehouse_id', e.target.value)} style={{minHeight:44}}>
                                                        {warehouses.map(w=><option key={w.id} value={w.id}>{warehouseOptionLabel(w)}</option>)}
                                                    </select>
                                                </FormField>
                                                <FormField label={tu("Actual weight (kg)")} required error={correctForm.errors.actual_weight}>
                                                    <input type="number" step="0.01" value={correctForm.data.actual_weight} onChange={e=>correctForm.setData('actual_weight', e.target.value)} style={{minHeight:44}} />
                                                </FormField>
                                                <FormField label={tu("Quantity received")} required error={correctForm.errors.received_quantity}>
                                                    <input type="number" min="1" value={correctForm.data.received_quantity} onChange={e=>correctForm.setData('received_quantity', e.target.value)} style={{minHeight:44}} />
                                                </FormField>
                                                <FormField label={tu("Storage location")} required error={correctForm.errors.warehouse_location}>
                                                    <input value={correctForm.data.warehouse_location} onChange={e=>correctForm.setData('warehouse_location', e.target.value)} placeholder={tu("e.g. A-04")} style={{minHeight:44}} />
                                                </FormField>
                                                <FormField label={tu("Condition")} required error={correctForm.errors.condition}>
                                                    <select value={correctForm.data.condition} onChange={e=>correctForm.setData('condition', e.target.value)} style={{minHeight:44}}>
                                                        <option value="good">{tu("Good condition")}</option>
                                                        <option value="damaged">{tu("Damaged")}</option>
                                                        <option value="wet">{tu("Wet")}</option>
                                                        <option value="incomplete">{tu("Incomplete")}</option>
                                                        <option value="prohibited_hold">{tu("Prohibited / hold")}</option>
                                                    </select>
                                                </FormField>
                                                <FormField label={tu("Internal note")} className="span-2" error={correctForm.errors.internal_notes}>
                                                    <textarea value={correctForm.data.internal_notes} onChange={e=>correctForm.setData('internal_notes', e.target.value)} style={{minHeight:88}} />
                                                </FormField>
                                            </div>
                                            <div className="form-actions" style={{display:'flex', gap:8, marginTop:14, flexWrap:'wrap'}}>
                                                <button type="button" className="btn btn-secondary" style={{minHeight:44, flex:'1 1 120px'}} onClick={()=>setCorrecting(null)}>{tu("Cancel")}</button>
                                                <PrimaryButton type="submit" icon={CheckCircle2} disabled={correctForm.processing} style={{minHeight:44, flex:'2 1 200px'}}>{correctForm.processing ? tu("Receiving…") : tu("Correct and receive")}</PrimaryButton>
                                            </div>
                                        </form>
                                    )}
                                </div>
                            )}

                            <form onSubmit={saveUnknown} className={`panel unknown-clean-card rv-sheet${suggestions.length > 0 ? ' rv-inline' : ''}`}>
                                <div className="rv-sheet-body">
                                <div className="unknown-clean-head">
                                    <span className="unknown-icon"><AlertTriangle size={22} /></span>
                                    <div><span className="eyebrow eyebrow-danger">{tu("Package not found")}</span><h2>{tu("Log Unmatched Package")}</h2><div className="rv-track">{tracking}</div><p>{tu("No expected package found for")} <strong>{tracking}</strong> {suggestions.length>0 && <span style={{color:'#6F767D'}}>— {tu("check suggestions above first")}</span>}</p></div>
                                </div>
                                {scannedLabelPhoto && (
                                    <div className="receive-label-preview" style={{marginBottom:12, display:'flex', gap:10, alignItems:'center', background:'#E6F1EB', border:'1px solid #CFE4D8', borderRadius:8, padding:10}}>
                                        <img src={scannedLabelPhoto} alt={tu("Label proof")} style={{width:80, height:80, objectFit:'cover', borderRadius:6, flex:'0 0 auto'}} />
                                        <div style={{fontSize: 14.5}}><strong>{tu('Photo will be saved with package')}</strong></div>
                                    </div>
                                )}
                                <div className="unknown-fields rv-fields">
                                    <FormField label={tu("Warehouse")} required className="span-2" error={unknownForm.errors.warehouse_id}>
                                        <select value={unknownForm.data.warehouse_id} onChange={e => unknownForm.setData('warehouse_id', e.target.value)}>
                                            {warehouses.map(w => <option key={w.id} value={w.id}>{warehouseOptionLabel(w)}</option>)}
                                        </select>
                                    </FormField>
                                    <FormField label={tu("Weight (kg)")} error={unknownForm.errors.actual_weight}>
                                        <input type="number" step="0.01" value={unknownForm.data.actual_weight} onChange={e => unknownForm.setData('actual_weight', e.target.value)} />
                                    </FormField>
                                    <FormField label={tu("Storage location")} required error={unknownForm.errors.warehouse_location}>
                                        <input value={unknownForm.data.warehouse_location} onChange={e => unknownForm.setData('warehouse_location', e.target.value)} />
                                    </FormField>
                                    <FormField label={tu("Shipping mark")} className="span-2 rv-mark" error={unknownForm.errors.shipping_mark}>
                                        <div style={{display:'flex', gap:8}}>
                                            <input style={{flex:1}} value={unknownForm.data.shipping_mark} onChange={e => unknownForm.setData('shipping_mark', e.target.value)} placeholder={tu("e.g. C-0042")} />
                                            <MarkCamera onDetected={(mark) => unknownForm.setData('shipping_mark', mark)} />
                                        </div>
                                    </FormField>
                                    <FormField
                                        label={tu("Assign to Importer (Optional)")} className="span-2"
                                        hint={tu("Leave blank to put in the Lost & Found queue")}
                                        error={unknownForm.errors.customer_id}
                                    >
                                        <ImporterPicker
                                            id="receive-importer"
                                            importers={importers}
                                            value={unknownForm.data.customer_id}
                                            onChange={id => unknownForm.setData('customer_id', id)}
                                        />
                                    </FormField>
                                    <div className="span-2"><span className="rv-label">{tu("Condition")}</span>
                                        <div className="rv-pills" role="group" aria-label={tu("Condition")}>
                                            {RV_CONDITIONS.map(c => (
                                                <button key={c.value} type="button" className="rv-pill" aria-pressed={unknownForm.data.condition === c.value} onClick={() => unknownForm.setData('condition', c.value)}>{tu(c.label)}</button>
                                            ))}
                                        </div>
                                    </div>
                                    <FormField label={tu("Package Description")} className="span-2" error={unknownForm.errors.description}>
                                        <input value={unknownForm.data.description} onChange={e => unknownForm.setData('description', e.target.value)} placeholder={tu("Sealed brown carton")} />
                                    </FormField>
                                </div>
                                </div>
                                <div className="rv-sheet-foot"><PrimaryButton type="submit" icon={AlertTriangle}>{tu("Log Unmatched Package")}</PrimaryButton></div>
                            </form>
                        </>
                    )}
                </div>
            )}
        </OperationsLayout>
    );
}
