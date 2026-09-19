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
} from 'lucide-react';
import { Avatar, MethodBadge, PageHeading, PrimaryButton, StatusBadge } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import MarkCamera from '@/Components/MarkCamera';
import { useMemo, useState } from 'react';
import { tu } from '@/Hooks/useI18n';

/** Split pasted text the same way the server does, so the count shown to
 *  staff before they submit matches what will actually be processed. */
function parseTrackingNumbers(text = '') {
    // One package per line: the first value is the tracking number, the rest
    // of the line is the shipping mark. Count lines, not words.
    return [...new Set(
        text.split('\n')
            .map(line => (line.trim().split(/[\s,;]+/)[0] || '').trim())
            .filter(Boolean)
    )];
}

export default function Index({ tracking, matchedPackage, searched, warehouses, awaitingOwner = [] }) {
    const { bulk_result: bulkResult } = usePage().props;
    const [query, setQuery] = useState(tracking || '');
    const [bulkOpen, setBulkOpen] = useState(Boolean(bulkResult) || !searched);
    const [aiPreview, setAiPreview] = useState(null);
    const [aiLoading, setAiLoading] = useState(false);
    const [aiError, setAiError] = useState(null);

    const matchedForm = useForm({
        warehouse_id: warehouses[0]?.id || '',
        actual_weight: '',
        received_quantity: matchedPackage?.expected_quantity || 1,
        length_cm: '', width_cm: '', height_cm: '',
        condition: 'good',
        warehouse_location: '',
        internal_notes: '',
    });

    const unknownForm = useForm({
        courier_tracking_number: tracking || '',
        warehouse_id: warehouses[0]?.id || '',
        actual_weight: '', received_quantity: 1,
        description: '', shipping_mark: '', warehouse_location: 'UNK-01', internal_notes: '',
    });

    const bulkForm = useForm({
        warehouse_id: warehouses[0]?.id || '',
        tracking_numbers: '',
    });

    const pasted = useMemo(() => parseTrackingNumbers(bulkForm.data.tracking_numbers), [bulkForm.data.tracking_numbers]);

    const search = event => { event.preventDefault(); router.get(route('receive.index'), { tracking: query }, { preserveState: false }); };
    const receive = event => { event.preventDefault(); matchedForm.post(route('receive.store', matchedPackage.id)); };
    const saveUnknown = event => { event.preventDefault(); unknownForm.post(route('receive.unidentified')); };
    const submitBulk = event => { event.preventDefault(); bulkForm.post(route('receive.bulk'), { onSuccess: () => setBulkOpen(false) }); };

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
            if (!response.ok) {
                throw new Error(data.message || 'Parse failed');
            }
            setAiPreview(data);
        } catch (err) {
            setAiError(err.message || tu("AI parse failed"));
        } finally {
            setAiLoading(false);
        }
    };

    const applyAiResults = () => {
        if (!aiPreview?.rows?.length) return;
        // Convert AI rows back to textarea format: tracking + mark per line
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
                description={tu("Clear a whole day's arrivals from a packing list, or verify one package in detail.")}
                actions={<div className="warehouse-chip"><Warehouse size={16} /><span><strong>{warehouses[0]?.name || 'Configure warehouse'}</strong><small>{tu("Receiving desk")}</small></span></div>}
            />

            {/* ── Packing list ─────────────────────────────────────── */}
            <section className="panel bulk-panel">
                <button type="button" className="bulk-head" onClick={() => setBulkOpen(open => !open)}>
                    <span className="bulk-head-icon"><ClipboardList size={20} /></span>
                    <span className="bulk-head-copy">
                        <h2>{tu("Receive a whole packing list")}</h2>
                        <p>{tu("Paste one tracking number per line, or copy the tracking + shipping-mark columns straight from your sheet. A matching mark assigns the package to its importer automatically.")}</p>
                    </span>
                    <span className="bulk-head-toggle">{bulkOpen ? tu("Hide") : tu("Open")}</span>
                </button>

                {bulkOpen && (
                    <form className="bulk-body" onSubmit={submitBulk}>
                        <FormField label={tu("Receiving warehouse")} required error={bulkForm.errors.warehouse_id}>
                            <select
                                value={bulkForm.data.warehouse_id}
                                onChange={event => bulkForm.setData('warehouse_id', event.target.value)}
                            >
                                {warehouses.map(warehouse => (
                                    <option key={warehouse.id} value={warehouse.id}>{warehouse.name}</option>
                                ))}
                            </select>
                        </FormField>

                        <FormField
                            label={tu("Tracking numbers — one per line, or straight from a spreadsheet")}
                            required
                            error={bulkForm.errors.tracking_numbers}
                        >
                            <textarea
                                className="bulk-textarea"
                                rows={8}
                                value={bulkForm.data.tracking_numbers}
                                onChange={event => bulkForm.setData('tracking_numbers', event.target.value)}
                                placeholder={'Paste one tracking number per line,\nor copy two spreadsheet columns:\n\nYT893472501CN\tC-0042\nCN000000000893472502\tC-0007\n\nOr paste messy: 单号: YT893472501CN C-0042, 你的快递 YT... 已到'}
                            />
                        </FormField>

                        {/* AI Parse Prototype */}
                        <div className="ai-parse-section">
                            <div className="ai-parse-head">
                                <span className="ai-badge"><Sparkles size={14} /> {tu("AI Packing List Parser")} <small style={{marginLeft:6, opacity:0.7}}>{tu("Prototype")}</small></span>
                                <p className="ai-parse-hint">{tu("Paste anything — Excel, photo OCR text, WeChat, Chinese supplier list. AI extracts tracking + mark + suggests customer.")}</p>
                            </div>
                            <div className="ai-parse-actions">
                                <button type="button" className="btn btn-secondary btn-ai" onClick={aiParse} disabled={aiLoading || !bulkForm.data.tracking_numbers.trim()}>
                                    <Bot size={16} /> {aiLoading ? tu("AI parsing…") : tu("AI Parse & Preview")}
                                </button>
                                {aiPreview && (
                                    <button type="button" className="btn btn-primary btn-sm" onClick={applyAiResults}>
                                        <Check size={14} /> {tu("Apply cleaned list")}
                                    </button>
                                )}
                            </div>
                            {aiError && <div className="ai-error"><AlertTriangle size={14} /> {aiError}</div>}
                            {aiPreview && (
                                <div className="ai-preview">
                                    <div className="ai-summary">
                                        <span><strong>{aiPreview.summary.total}</strong> {tu("rows found")}</span>
                                        <span className="ai-tag high">{aiPreview.summary.high_confidence} {tu("high confidence")}</span>
                                        <span className="ai-tag customer">{aiPreview.summary.with_customer} {tu("with customer match")}</span>
                                        <span className="ai-tag valid">{aiPreview.summary.valid_tracking} {tu("valid tracking")}</span>
                                        {aiPreview.summary.already_exists > 0 && <span className="ai-tag exists">{aiPreview.summary.already_exists} {tu("already exists")}</span>}
                                    </div>
                                    <div className="ai-table-wrap">
                                        <table className="ai-table">
                                            <thead>
                                                <tr>
                                                    <th>{tu("Tracking")}</th>
                                                    <th>{tu("Mark")}</th>
                                                    <th>{tu("Suggested customer")}</th>
                                                    <th>{tu("Confidence")}</th>
                                                    <th>{tu("Status")}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {aiPreview.rows.map((row, idx) => (
                                                    <tr key={idx} className={row.already_exists ? 'row-exists' : row.confidence}>
                                                        <td><code>{row.tracking}</code> {!row.is_valid_tracking && <span className="ai-warn">⚠</span>}</td>
                                                        <td>{row.mark || '—'}</td>
                                                        <td>{row.suggested_customer ? <><strong>{row.suggested_customer.name}</strong><br/><small>{row.suggested_customer.code}</small></> : <span style={{opacity:0.5}}>—</span>}</td>
                                                        <td><span className={`confidence-badge ${row.confidence}`}>{row.confidence}</span></td>
                                                        <td>{row.already_exists ? <span className="status-badge status-exists">{row.existing_status || tu("Exists")}</span> : <span className="status-badge status-new">{tu("New")}</span>}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                    <p className="ai-footnote"><ShieldCheck size={12} /> {tu("AI is heuristic for now (no external API). When AI_ENABLED=true, it will use Vision LLM for photos/PDFs. All results are editable before receiving.")}</p>
                                </div>
                            )}
                        </div>

                        <div className="bulk-actions">
                            <span className="bulk-count">
                                <strong>{pasted.length}</strong> {pasted.length === 1 ? tu("tracking number ready") : tu("tracking numbers ready")}
                            </span>
                            <PrimaryButton type="submit" icon={CheckCircle2}>
                                {bulkForm.processing ? tu("Receiving…") : tu("Receive all and notify customers")}
                            </PrimaryButton>
                        </div>
                    </form>
                )}
            </section>

            {/* ── Result of the last paste ─────────────────────────── */}
            {bulkResult && (
                <section className="panel bulk-result">
                    <div className="bulk-result-head">
                        <CheckCircle2 size={19} />
                        <div>
                            <h2>{tu("Packing list processed")}</h2>
                            <p>
                                {bulkResult.received} received · {bulkResult.messages} customer message(s) queued
                            </p>
                        </div>
                    </div>

                    {bulkResult.assigned?.length > 0 && (
                        <div className="bulk-result-block success">
                            <h3><CheckCircle2 size={15} /> {tu("Matched to an importer by shipping mark")} ({bulkResult.assigned.length})</h3>
                            <p>{tu("These were received and attached to their owner automatically, and each owner was notified.")}</p>
                            <div className="bulk-chips">
                                {bulkResult.assigned.map(item => <span key={item.tracking}>{item.tracking} → {item.customer}</span>)}
                            </div>
                        </div>
                    )}

                    {bulkResult.marks_updated?.length > 0 && (
                        <div className="bulk-result-block success">
                            <h3><CheckCircle2 size={15} /> {tu("Shipping marks recorded")} ({bulkResult.marks_updated.length})</h3>
                            <p>{tu("These packages already existed with no owner; the pasted mark now represents each person and is flagged as not in system.")}</p>
                            <div className="bulk-chips">
                                {bulkResult.marks_updated.map(item => <span key={item.tracking}>{item.tracking} → {item.mark}</span>)}
                            </div>
                        </div>
                    )}

                    {bulkResult.unmatched?.length > 0 && (
                        <div className="bulk-result-block danger">
                            <h3><AlertTriangle size={15} /> {tu("Received but not yet matched to an importer")} ({bulkResult.unmatched.length})</h3>
                            <p>{tu('These were recorded as received. Open each one and use "Assign to importer" — the shipping mark on the carton tells you whose it is.')}</p>
                            <div className="bulk-chips">
                                {bulkResult.unmatched.map(number => <span key={number}>{number}</span>)}
                            </div>
                        </div>
                    )}

                    {bulkResult.already_received?.length > 0 && (
                        <div className="bulk-result-block">
                            <h3><Check size={15} /> {tu("Already received")} ({bulkResult.already_received.length})</h3>
                            <div className="bulk-chips">
                                {bulkResult.already_received.map(item => (
                                    <span key={item.tracking}>{item.tracking} · {item.status.replaceAll('_', ' ')}</span>
                                ))}
                            </div>
                        </div>
                    )}
                </section>
            )}

            {/* ── Single package receive ───────────────────────────── */}
            {awaitingOwner.length > 0 && (
                <div className="panel owner-alert">
                    <AlertTriangle size={19} />
                    <div className="owner-alert-copy">
                        <strong>{awaitingOwner.length} {awaitingOwner.length === 1 ? tu("received package with no owner yet") : tu("received packages with no owner yet")}</strong>
                        <p>{tu("These arrived but no importer registered them and no shipping mark matched. Open each one and match it to its owner.")}</p>
                    </div>
                    <Link className="btn btn-secondary" href={route('packages.index', { awaiting_owner: 1 })}>{tu("Review and match")}</Link>
                </div>
            )}

            <div className="receive-layout">
                <div className="receive-primary">
                    <div className="panel scan-panel">
                        <div className="scan-title">
                            <span className="scan-symbol"><ScanLine size={25} /></span>
                            <div><h2>{tu("Or verify one package in detail")}</h2><p>{tu("Chinese domestic courier number")}</p></div>
                        </div>
                        <form className="scan-form" onSubmit={search}>
                            <label><Search size={21} /><input aria-label={tu("Courier tracking number")} value={query} onChange={event => setQuery(event.target.value)} placeholder="e.g. YT893472501CN" /></label>
                            <PrimaryButton type="submit" icon={ArrowRight}>{tu("Find package")}</PrimaryButton>
                        </form>
                    </div>

                    {!searched && (
                        <div className="receive-idle">
                            <div className="idle-illustration"><Package size={54} /></div>
                            <h2>{tu("Ready to receive")}</h2>
                            <p>{tu("Paste a packing list above to clear the day's arrivals, or search a single tracking number to record full physical details.")}</p>
                        </div>
                    )}

                    {searched && matchedPackage && (
                        <form onSubmit={receive} className="matched-stack">
                            <div className="match-banner">
                                <CheckCircle2 size={19} />
                                <span><strong>{tu("Package matched automatically")}</strong><small>{tu("Expected registration found for")} {matchedPackage.customer?.name}</small></span>
                            </div>

                            <div className="panel package-match-card">
                                <div className="match-head">
                                    <div>
                                        <span className="eyebrow">{tu("Expected package")}</span>
                                        <h2>{matchedPackage.description}</h2>
                                        <p>{matchedPackage.internal_package_id} · {matchedPackage.courier_tracking_number}</p>
                                    </div>
                                    <StatusBadge status={matchedPackage.current_status} />
                                </div>
                                <div className="matched-details">
                                    <div className="matched-customer">
                                        <Avatar name={matchedPackage.customer?.name} tone="violet" />
                                        <span><small>{tu("Customer")}</small><strong>{matchedPackage.customer?.name}</strong><em>{matchedPackage.current_shipping_mark || matchedPackage.customer?.shipping_mark || matchedPackage.customer?.customer_code} · {matchedPackage.customer?.customer_code}</em></span>
                                    </div>
                                    <div><small>{tu("Supplier")}</small><strong>{matchedPackage.supplier || '—'}</strong></div>
                                    <div><small>{tu("Shipping method")}</small><MethodBadge method={matchedPackage.shipping_method} /></div>
                                    <div><small>{tu("Expected quantity")}</small><strong>{matchedPackage.expected_quantity} {matchedPackage.quantity_unit}</strong></div>
                                </div>
                            </div>

                            <div className="panel verification-card">
                                <div className="section-title"><div><span>2</span><h2>{tu("Record physical details")}</h2></div></div>
                                <div className="form-grid measurement-grid">
                                    <FormField label={tu("China warehouse")} required error={matchedForm.errors.warehouse_id}>
                                        <select value={matchedForm.data.warehouse_id} onChange={event => matchedForm.setData('warehouse_id', event.target.value)}>
                                            {warehouses.map(warehouse => <option key={warehouse.id} value={warehouse.id}>{warehouse.name}</option>)}
                                        </select>
                                    </FormField>
                                    <FormField label={tu("Actual weight (kg)")} required error={matchedForm.errors.actual_weight}>
                                        <input type="number" step="0.01" value={matchedForm.data.actual_weight} onChange={event => matchedForm.setData('actual_weight', event.target.value)} />
                                    </FormField>
                                    <FormField label={tu("Quantity received")} required error={matchedForm.errors.received_quantity}>
                                        <input type="number" min="1" value={matchedForm.data.received_quantity} onChange={event => matchedForm.setData('received_quantity', event.target.value)} />
                                    </FormField>
                                    <FormField label={tu("Length (cm)")}><input type="number" step="0.1" value={matchedForm.data.length_cm} onChange={event => matchedForm.setData('length_cm', event.target.value)} /></FormField>
                                    <FormField label={tu("Width (cm)")}><input type="number" step="0.1" value={matchedForm.data.width_cm} onChange={event => matchedForm.setData('width_cm', event.target.value)} /></FormField>
                                    <FormField label={tu("Height (cm)")}><input type="number" step="0.1" value={matchedForm.data.height_cm} onChange={event => matchedForm.setData('height_cm', event.target.value)} /></FormField>
                                    <FormField label={tu("Storage location")} required error={matchedForm.errors.warehouse_location}>
                                        <input value={matchedForm.data.warehouse_location} onChange={event => matchedForm.setData('warehouse_location', event.target.value)} placeholder={tu("e.g. A-04")} />
                                    </FormField>
                                    <FormField label={tu("Condition")} required error={matchedForm.errors.condition}>
                                        <select value={matchedForm.data.condition} onChange={event => matchedForm.setData('condition', event.target.value)}>
                                            <option value="good">{tu("Good condition")}</option>
                                            <option value="damaged">{tu("Damaged")}</option>
                                            <option value="incomplete">{tu("Incomplete")}</option>
                                            <option value="prohibited_hold">{tu("Prohibited / hold")}</option>
                                        </select>
                                    </FormField>
                                    <FormField label={tu("Internal note")} className="span-2">
                                        <textarea value={matchedForm.data.internal_notes} onChange={event => matchedForm.setData('internal_notes', event.target.value)} placeholder={tu("Optional warehouse note")} />
                                    </FormField>
                                </div>
                                <div className="form-actions">
                                    <PrimaryButton type="submit" icon={CheckCircle2}>{tu("Confirm warehouse receipt")}</PrimaryButton>
                                </div>
                            </div>
                        </form>
                    )}

                    {searched && !matchedPackage && (
                        <form onSubmit={saveUnknown} className="panel unknown-result">
                            <span className="unknown-icon"><AlertTriangle size={28} /></span>
                            <div>
                                <span className="eyebrow eyebrow-danger">{tu("No matching registration")}</span>
                                <h2>{tu("Save unidentified package")}</h2>
                                <p>{tu("No expected package was found for")} <strong>{tracking}</strong>. Record the package for later matching.</p>
                            </div>
                            <div className="unknown-fields form-grid">
                                <FormField label={tu("Warehouse")} required error={unknownForm.errors.warehouse_id}>
                                    <select value={unknownForm.data.warehouse_id} onChange={event => unknownForm.setData('warehouse_id', event.target.value)}>
                                        {warehouses.map(warehouse => <option key={warehouse.id} value={warehouse.id}>{warehouse.name}</option>)}
                                    </select>
                                </FormField>
                                <FormField label={tu("Recorded weight (kg)")} error={unknownForm.errors.actual_weight}>
                                    <input type="number" step="0.01" value={unknownForm.data.actual_weight} onChange={event => unknownForm.setData('actual_weight', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Storage location")} required error={unknownForm.errors.warehouse_location}>
                                    <input value={unknownForm.data.warehouse_location} onChange={event => unknownForm.setData('warehouse_location', event.target.value)} />
                                </FormField>
                                <FormField label={tu("Shipping mark")} error={unknownForm.errors.shipping_mark}>
                                    <div style={{display:'flex', gap:8, alignItems:'center'}}>
                                        <input style={{flex:1}} value={unknownForm.data.shipping_mark} onChange={event => unknownForm.setData('shipping_mark', event.target.value)} placeholder={tu("e.g. C-0042 (the importer's code on the carton)")} />
                                        <MarkCamera onDetected={(mark) => unknownForm.setData('shipping_mark', mark)} />
                                    </div>
                                </FormField>
                                <FormField label={tu("Description")} error={unknownForm.errors.description}>
                                    <input value={unknownForm.data.description} onChange={event => unknownForm.setData('description', event.target.value)} placeholder={tu("Sealed brown carton")} />
                                </FormField>
                            </div>
                            <div className="form-actions">
                                <PrimaryButton type="submit" icon={AlertTriangle}>{tu("Save to exceptions queue")}</PrimaryButton>
                            </div>
                        </form>
                    )}
                </div>

                <aside className="receive-aside">
                    <div className="panel receive-checklist">
                        <h3>{tu("Receiving checklist")}</h3>
                        <ol>
                            {[tu("Match the tracking number"), tu("Count all physical cartons"), tu("Weigh and measure package"), tu("Check condition carefully"), tu("Capture evidence photographs")].map(item => (
                                <li key={item}><Check size={13} />{item}</li>
                            ))}
                        </ol>
                    </div>
                    <div className="help-note">
                        <ShieldCheck size={19} />
                        <span><strong>{tu("Important status rule")}</strong><p>{tu("Courier \"delivered\" does not mean warehouse verified. Confirm only when the physical package is in hand.")}</p></span>
                    </div>
                </aside>
            </div>
        </OperationsLayout>
    );
}
