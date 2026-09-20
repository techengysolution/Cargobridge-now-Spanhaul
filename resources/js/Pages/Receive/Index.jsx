import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    Bot,
    Check,
    CheckCircle2,
    ClipboardList,
    Package,
    ScanLine,
    Search,
    ShieldCheck,
    Sparkles,
    Warehouse,
    Info,
    Wand2,
} from 'lucide-react';
import { Avatar, MethodBadge, PageHeading, PrimaryButton, StatusBadge } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import MarkCamera from '@/Components/MarkCamera';
import TrackingLabelScanner from '@/Components/TrackingLabelScanner';
import { useMemo, useState } from 'react';
import { tu } from '@/Hooks/useI18n';

function parseTrackingNumbers(text = '') {
    return [...new Set(
        text.split('\n')
            .map(line => (line.trim().split(/[\s,;]+/)[0] || '').trim())
            .filter(Boolean)
    )];
}

export default function Index({ tracking, matchedPackage, searched, warehouses, awaitingOwner = [] }) {
    const { bulk_result: bulkResult } = usePage().props;
    const [query, setQuery] = useState(tracking || '');
    const [activeTab, setActiveTab] = useState(searched ? 'single' : 'bulk');
    const [aiPreview, setAiPreview] = useState(null);
    const [aiLoading, setAiLoading] = useState(false);
    const [aiError, setAiError] = useState(null);
    const [showExample, setShowExample] = useState(false);
    const [scannedLabelPhoto, setScannedLabelPhoto] = useState(null);
    const [scannedLabelMethod, setScannedLabelMethod] = useState('');

    const matchedForm = useForm({
        warehouse_id: warehouses[0]?.id || '',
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
        warehouse_id: warehouses[0]?.id || '',
        actual_weight: '', received_quantity: 1,
        description: '', shipping_mark: '', warehouse_location: 'UNK-01', internal_notes: '',
        label_photo: '',
        label_scan_method: '',
    });

    const bulkForm = useForm({
        warehouse_id: warehouses[0]?.id || '',
        tracking_numbers: '',
    });

    const pasted = useMemo(() => parseTrackingNumbers(bulkForm.data.tracking_numbers), [bulkForm.data.tracking_numbers]);

    const search = event => { event.preventDefault(); router.get(route('receive.index'), { tracking: query }, { preserveState: false }); };
    const receive = event => { event.preventDefault(); matchedForm.post(route('receive.store', matchedPackage.id)); };
    const saveUnknown = event => { event.preventDefault(); unknownForm.post(route('receive.unidentified')); };
    const submitBulk = event => { event.preventDefault(); bulkForm.post(route('receive.bulk')); };

    const fillExample = () => {
        bulkForm.setData('tracking_numbers', 'YT893472501CN\tC-0042\nCN000000000893472502\tC-0007\nYT1234567890123\tDCL(AMA-ACCRA-021)');
    };

    const aiParse = async () => {
        if (!bulkForm.data.tracking_numbers.trim()) {
            setAiError(tu("Paste a packing list first"));
            return;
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
                    tracking_numbers: bulkForm.data.tracking_numbers,
                    warehouse_id: bulkForm.data.warehouse_id,
                }),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Parse failed');
            setAiPreview(data);
        } catch (err) {
            setAiError(err.message || tu("AI parse failed"));
        } finally {
            setAiLoading(false);
        }
    };

    const applyAiResults = () => {
        if (!aiPreview?.rows?.length) return;
        const text = aiPreview.rows.map(r => r.mark ? `${r.tracking}\t${r.mark}` : r.tracking).join('\n');
        bulkForm.setData('tracking_numbers', text);
        setAiPreview(null);
    };

    return (
        <OperationsLayout>
            <Head title={tu("Fast warehouse receive")} />
            <PageHeading
                eyebrow={tu("China warehouse")}
                title={tu("Fast warehouse receive")}
                description={tu("Clear a whole day's arrivals quickly, or verify one package in detail.")}
                actions={<div className="warehouse-chip"><Warehouse size={16} /><span><strong>{warehouses[0]?.name || 'Configure warehouse'}</strong><small>{tu("Receiving desk")}</small></span></div>}
            />

            {/* Unmatched alert - top, clean */}
            {awaitingOwner.length > 0 && (
                <div className="panel owner-alert-clean">
                    <div className="owner-alert-icon"><AlertTriangle size={18} /></div>
                    <div className="owner-alert-copy">
                        <strong>{awaitingOwner.length} {awaitingOwner.length === 1 ? tu("package needs owner") : tu("packages need owner")}</strong>
                        <p>{tu("Arrived but no importer matched. Assign by shipping mark.")}</p>
                    </div>
                    <Link className="btn btn-secondary btn-sm" href={route('packages.index', { awaiting_owner: 1 })}>{tu("Review and match")}</Link>
                </div>
            )}

            {/* Last bulk result */}
            {bulkResult && (
                <section className="panel bulk-result-clean">
                    <div className="bulk-result-head">
                        <CheckCircle2 size={18} />
                        <div>
                            <h2>{tu("Packing list processed")}</h2>
                            <p>{bulkResult.received} {tu("received")} · {bulkResult.messages} {tu("customer message(s) queued")}</p>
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
                                <div className="bulk-chips">{bulkResult.unmatched.map(n => <span key={n}>{n}</span>)}</div>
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

            {/* Tabs */}
            <div className="receive-tabs">
                <button type="button" className={activeTab === 'bulk' ? 'active' : ''} onClick={() => setActiveTab('bulk')}>
                    <ClipboardList size={16} /> {tu("Bulk receive")}
                    {pasted.length > 0 && <b>{pasted.length}</b>}
                </button>
                <button type="button" className={activeTab === 'single' ? 'active' : ''} onClick={() => setActiveTab('single')}>
                    <ScanLine size={16} /> {tu("Single package")}
                </button>
            </div>

            {/* BULK TAB */}
            {activeTab === 'bulk' && (
                <div className="receive-layout-clean receive-layout">
                    <div className="receive-main receive-primary">
                        <div className="panel bulk-clean-card bulk-panel">
                            <div className="bulk-clean-head">
                                <div>
                                    <h2>{tu("Paste packing list")}</h2>
                                    <p>{tu("One tracking number per line. Add shipping mark after space or tab.")}</p>
                                </div>
                                <FormField label={tu("Warehouse")} className="bulk-warehouse-select">
                                    <select value={bulkForm.data.warehouse_id} onChange={e => bulkForm.setData('warehouse_id', e.target.value)}>
                                        {warehouses.map(w => <option key={w.id} value={w.id}>{w.name}</option>)}
                                    </select>
                                </FormField>
                            </div>

                            <div className="bulk-textarea-wrap">
                                <textarea
                                    className="bulk-textarea-clean bulk-textarea"
                                    rows={10}
                                    value={bulkForm.data.tracking_numbers}
                                    onChange={e => bulkForm.setData('tracking_numbers', e.target.value)}
                                    placeholder={"YT893472501CN  C-0042\nCN000000000893472502  C-0007\nYT1234567890"}
                                />
                                <div className="bulk-textarea-help">
                                    <span><Info size={12} /> {tu("Format: tracking + optional mark. Tabs from Excel work.")}</span>
                                    <button type="button" className="text-button" onClick={() => setShowExample(v => !v)}>{showExample ? tu("Hide example") : tu("See example")}</button>
                                    <button type="button" className="text-button" onClick={fillExample}>{tu("Fill example")}</button>
                                </div>
                                {showExample && (
                                    <div className="bulk-example">
                                        <code>YT893472501CN {"\t"} C-0042</code>
                                        <code>CN000000000893472502 {"\t"} C-0007</code>
                                        <code>YT1234567890123 {"\t"} DCL(AMA-ACCRA-021)</code>
                                        <small>{tu("Copy two columns from Excel, or paste messy text and use AI Parse.")}</small>
                                    </div>
                                )}
                            </div>

                            {/* AI assist - subtle */}
                            <div className="ai-assist-bar">
                                <div className="ai-assist-label">
                                    <Wand2 size={14} /> <strong>{tu("Smart assist")}</strong> <span>{tu("For messy lists, WeChat, Chinese text, photos")}</span>
                                </div>
                                <div className="ai-assist-actions">
                                    <button type="button" className="btn btn-secondary btn-sm" onClick={aiParse} disabled={aiLoading || !bulkForm.data.tracking_numbers.trim()}>
                                        <Bot size={14} /> {aiLoading ? tu("Parsing…") : tu("AI Parse")}
                                    </button>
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
                                    <div className="ai-summary-clean">
                                        <span><strong>{aiPreview.summary.total}</strong> {tu("found")}</span>
                                        <span className="ai-tag high">{aiPreview.summary.high_confidence} {tu("high")}</span>
                                        <span className="ai-tag customer">{aiPreview.summary.with_customer} {tu("matched")}</span>
                                        {aiPreview.summary.already_exists > 0 && <span className="ai-tag exists">{aiPreview.summary.already_exists} {tu("exists")}</span>}
                                    </div>
                                    <div className="ai-table-wrap">
                                        <table className="ai-table">
                                            <thead><tr><th>{tu("Tracking")}</th><th>{tu("Mark")}</th><th>{tu("Customer")}</th><th>{tu("Confidence")}</th></tr></thead>
                                            <tbody>
                                                {aiPreview.rows.slice(0, 20).map((row, idx) => (
                                                    <tr key={idx} className={row.already_exists ? 'row-exists' : row.confidence}>
                                                        <td><code>{row.tracking}</code></td>
                                                        <td>{row.mark || '—'}</td>
                                                        <td>{row.suggested_customer ? <><strong>{row.suggested_customer.name}</strong> <small>({row.suggested_customer.code})</small></> : '—'}</td>
                                                        <td><span className={`confidence-badge ${row.confidence}`}>{row.confidence}</span></td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                        {aiPreview.rows.length > 20 && <div className="ai-more">+ {aiPreview.rows.length - 20} {tu("more rows")}</div>}
                                    </div>
                                </div>
                            )}

                            <div className="bulk-clean-footer">
                                <span className="bulk-count-clean">
                                    <strong>{pasted.length}</strong> {pasted.length === 1 ? tu("package ready") : tu("packages ready")}
                                </span>
                                <PrimaryButton onClick={submitBulk} disabled={bulkForm.processing || pasted.length === 0} icon={CheckCircle2}>
                                    {bulkForm.processing ? tu("Receiving…") : tu("Receive all")}
                                </PrimaryButton>
                            </div>
                        </div>
                    </div>

                    <aside className="receive-aside-clean receive-aside">
                        <div className="panel checklist-clean receive-checklist">
                            <h3>{tu("How it works")}</h3>
                            <ol>
                                <li><span>1</span><div><strong>{tu("Paste list")}</strong><small>{tu("From Excel or supplier")}</small></div></li>
                                <li><span>2</span><div><strong>{tu("Add mark")}</strong><small>{tu("C-0042 helps auto-match")}</small></div></li>
                                <li><span>3</span><div><strong>{tu("Receive")}</strong><small>{tu("Notify customers auto")}</small></div></li>
                            </ol>
                        </div>
                        <div className="help-note-clean help-note">
                            <ShieldCheck size={16} />
                            <div><strong>{tu("Status rule")}</strong><p>{tu("Courier delivered ≠ warehouse verified. Confirm only when package in hand.")}</p></div>
                        </div>
                    </aside>
                </div>
            )}

            {/* SINGLE TAB — now with label scanner for STO/YTO/SF stickers */}
            {activeTab === 'single' && (
                <div className="single-layout">
                    <div className="panel scan-clean-card scan-panel">
                        <div className="scan-clean-head">
                            <span className="scan-symbol"><ScanLine size={20} /></span>
                            <div><h2>{tu("Verify one package")}</h2><p>{tu("Enter Chinese domestic courier number or scan the sticker")}</p></div>
                        </div>
                        <form className="scan-clean-form" onSubmit={search}>
                            <div className="scan-input-wrap">
                                <Search size={18} />
                                <input value={query} onChange={e => setQuery(e.target.value)} placeholder="e.g. 773429255526095 or YT893472501CN" />
                            </div>
                            <PrimaryButton type="submit" icon={ArrowRight}>{tu("Find package")}</PrimaryButton>
                        </form>
                        <div style={{marginTop:14, paddingTop:14, borderTop:'1px solid #eef1f5', display:'flex', flexDirection:'column', gap:10}}>
                            <div style={{display:'flex', alignItems:'center', gap:8, fontSize:11, color:'#6b7a8e', fontWeight:600}}>
                                <ScanLine size={14} /> {tu("Or scan the courier label (STO/YTO/SF)")} — {tu("like your photo")}
                            </div>
                            <TrackingLabelScanner onDetected={(result) => {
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
                                    // If package already matched, attach photo immediately for reference
                                    if (matchedPackage?.id) {
                                        fetch(route('receive.label-photo', matchedPackage.id), {
                                            method: 'POST',
                                            headers: {
                                                'Content-Type': 'application/json',
                                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                                'Accept': 'application/json',
                                            },
                                            body: JSON.stringify({ label_photo: photo, label_scan_method: method, tracking_number: trackingNumber }),
                                        }).then(r=>r.json()).then(d=>console.log('Label photo attached', d)).catch(()=>{});
                                    }
                                }
                                router.get(route('receive.index'), { tracking: trackingNumber }, { preserveState: true, preserveScroll: true, only: ['tracking','matchedPackage','searched'] });
                            }} />
                            {scannedLabelPhoto && (
                                <div style={{display:'flex', gap:10, alignItems:'center', background:'#f0fdf4', border:'1px solid #bbf7d0', borderRadius:8, padding:8}}>
                                    <img src={scannedLabelPhoto} alt="Scanned label" style={{width:64, height:64, objectFit:'cover', borderRadius:6, border:'1px solid #d1d5db'}} />
                                    <div style={{fontSize:11, lineHeight:1.4}}>
                                        <strong style={{color:'#065f46'}}>{tu('Label photo captured — will be saved as reference')}</strong><br/>
                                        <span style={{color:'#6b7a8e'}}>{scannedLabelMethod} · {tu('Attached to')} {query} · {tu('Used for WhatsApp when enabled')}</span><br/>
                                        <button type="button" className="text-button" style={{fontSize:11}} onClick={()=>{setScannedLabelPhoto(null); setScannedLabelMethod(''); matchedForm.setData('label_photo',''); unknownForm.setData('label_photo','');}}>{tu('Remove photo')}</button>
                                    </div>
                                </div>
                            )}
                            <small style={{fontSize:10, color:'#8a95a4', lineHeight:1.5}}>
                                {tu("Photo shows STO 773429255526095 with barcode. Scanner reads barcode instantly via browser BarcodeDetector, or uses Gemini Vision (gemini-3.5-flash) for OCR. Handwritten Binka is ignored, only tracking kept. Photo is saved to package as reference and can be attached to WhatsApp automated messages.")}
                            </small>
                        </div>
                    </div>

                    {!searched && (
                        <div className="receive-idle-clean">
                            <div className="idle-illustration"><Package size={42} /></div>
                            <h3>{tu("Ready to verify")}</h3>
                            <p>{tu("Search a tracking number to record weight, size, condition and location.")}</p>
                        </div>
                    )}

                    {searched && matchedPackage && (
                        <form onSubmit={receive} className="matched-stack">
                            <div className="match-banner">
                                <CheckCircle2 size={18} />
                                <span><strong>{tu("Package matched")}</strong><small>{tu("Expected for")} {matchedPackage.customer?.name}</small></span>
                            </div>
                            <div className="panel package-match-card">
                                <div className="match-head">
                                    <div><span className="eyebrow">{tu("Expected package")}</span><h2>{matchedPackage.description}</h2><p>{matchedPackage.internal_package_id} · {matchedPackage.courier_tracking_number}</p></div>
                                    <StatusBadge status={matchedPackage.current_status} />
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
                                <div className="panel" style={{padding:12, display:'flex', gap:12, alignItems:'center', border:'1px solid #bbf7d0', background:'#f0fdf4'}}>
                                    <img src={scannedLabelPhoto} alt="Label proof" style={{width:96, height:96, objectFit:'cover', borderRadius:8}} />
                                    <div style={{fontSize:12, lineHeight:1.5}}>
                                        <strong>{tu('Courier label photo attached')}</strong><br/>
                                        <span style={{color:'#6b7a8e'}}>{scannedLabelMethod} · {tu('This photo will be saved to')} {matchedPackage?.courier_tracking_number} {tu('as reference and available for WhatsApp notifications.')}</span>
                                    </div>
                                </div>
                            )}
                            <div className="panel verification-card">
                                <div className="section-title"><div><span>2</span><h2>{tu("Record physical details")}</h2></div></div>
                                <div className="form-grid measurement-grid">
                                    <FormField label={tu("China warehouse")} required error={matchedForm.errors.warehouse_id}>
                                        <select value={matchedForm.data.warehouse_id} onChange={e => matchedForm.setData('warehouse_id', e.target.value)}>
                                            {warehouses.map(w => <option key={w.id} value={w.id}>{w.name}</option>)}
                                        </select>
                                    </FormField>
                                    <FormField label={tu("Actual weight (kg)")} required error={matchedForm.errors.actual_weight}>
                                        <input type="number" step="0.01" value={matchedForm.data.actual_weight} onChange={e => matchedForm.setData('actual_weight', e.target.value)} />
                                    </FormField>
                                    <FormField label={tu("Quantity received")} required error={matchedForm.errors.received_quantity}>
                                        <input type="number" min="1" value={matchedForm.data.received_quantity} onChange={e => matchedForm.setData('received_quantity', e.target.value)} />
                                    </FormField>
                                    <FormField label={tu("Length (cm)")}><input type="number" step="0.1" value={matchedForm.data.length_cm} onChange={e => matchedForm.setData('length_cm', e.target.value)} /></FormField>
                                    <FormField label={tu("Width (cm)")}><input type="number" step="0.1" value={matchedForm.data.width_cm} onChange={e => matchedForm.setData('width_cm', e.target.value)} /></FormField>
                                    <FormField label={tu("Height (cm)")}><input type="number" step="0.1" value={matchedForm.data.height_cm} onChange={e => matchedForm.setData('height_cm', e.target.value)} /></FormField>
                                    <FormField label={tu("Storage location")} required error={matchedForm.errors.warehouse_location}>
                                        <input value={matchedForm.data.warehouse_location} onChange={e => matchedForm.setData('warehouse_location', e.target.value)} placeholder={tu("e.g. A-04")} />
                                    </FormField>
                                    <FormField label={tu("Condition")} required error={matchedForm.errors.condition}>
                                        <select value={matchedForm.data.condition} onChange={e => matchedForm.setData('condition', e.target.value)}>
                                            <option value="good">{tu("Good condition")}</option>
                                            <option value="damaged">{tu("Damaged")}</option>
                                            <option value="incomplete">{tu("Incomplete")}</option>
                                            <option value="prohibited_hold">{tu("Prohibited / hold")}</option>
                                        </select>
                                    </FormField>
                                    <FormField label={tu("Internal note")} className="span-2">
                                        <textarea value={matchedForm.data.internal_notes} onChange={e => matchedForm.setData('internal_notes', e.target.value)} placeholder={tu("Optional warehouse note")} />
                                    </FormField>
                                </div>
                                <div className="form-actions"><PrimaryButton type="submit" icon={CheckCircle2}>{tu("Confirm warehouse receipt")}</PrimaryButton></div>
                            </div>
                        </form>
                    )}

                    {searched && !matchedPackage && (
                        <form onSubmit={saveUnknown} className="panel unknown-clean-card">
                            <div className="unknown-clean-head">
                                <span className="unknown-icon"><AlertTriangle size={22} /></span>
                                <div><span className="eyebrow eyebrow-danger">{tu("No matching registration")}</span><h2>{tu("Save unidentified package")}</h2><p>{tu("No expected package found for")} <strong>{tracking}</strong></p></div>
                            </div>
                            {scannedLabelPhoto && (
                                <div style={{marginBottom:12, display:'flex', gap:10, alignItems:'center', background:'#f0fdf4', border:'1px solid #bbf7d0', borderRadius:8, padding:10}}>
                                    <img src={scannedLabelPhoto} alt="Label proof" style={{width:80, height:80, objectFit:'cover', borderRadius:6}} />
                                    <div style={{fontSize:11}}><strong>{tu('Label photo will be saved as reference')}</strong><br/><span style={{color:'#6b7a8e'}}>{scannedLabelMethod}</span></div>
                                </div>
                            )}
                            <div className="unknown-fields form-grid">
                                <FormField label={tu("Warehouse")} required error={unknownForm.errors.warehouse_id}>
                                    <select value={unknownForm.data.warehouse_id} onChange={e => unknownForm.setData('warehouse_id', e.target.value)}>
                                        {warehouses.map(w => <option key={w.id} value={w.id}>{w.name}</option>)}
                                    </select>
                                </FormField>
                                <FormField label={tu("Recorded weight (kg)")} error={unknownForm.errors.actual_weight}>
                                    <input type="number" step="0.01" value={unknownForm.data.actual_weight} onChange={e => unknownForm.setData('actual_weight', e.target.value)} />
                                </FormField>
                                <FormField label={tu("Storage location")} required error={unknownForm.errors.warehouse_location}>
                                    <input value={unknownForm.data.warehouse_location} onChange={e => unknownForm.setData('warehouse_location', e.target.value)} />
                                </FormField>
                                <FormField label={tu("Shipping mark")} error={unknownForm.errors.shipping_mark}>
                                    <div style={{display:'flex', gap:8}}>
                                        <input style={{flex:1}} value={unknownForm.data.shipping_mark} onChange={e => unknownForm.setData('shipping_mark', e.target.value)} placeholder={tu("e.g. C-0042")} />
                                        <MarkCamera onDetected={(mark) => unknownForm.setData('shipping_mark', mark)} />
                                    </div>
                                </FormField>
                                <FormField label={tu("Description")} error={unknownForm.errors.description}>
                                    <input value={unknownForm.data.description} onChange={e => unknownForm.setData('description', e.target.value)} placeholder={tu("Sealed brown carton")} />
                                </FormField>
                            </div>
                            <div className="form-actions"><PrimaryButton type="submit" icon={AlertTriangle}>{tu("Save to exceptions queue")}</PrimaryButton></div>
                        </form>
                    )}
                </div>
            )}
        </OperationsLayout>
    );
}
