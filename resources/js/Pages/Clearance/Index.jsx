import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { ExternalLink, Landmark, Plus, Ship, X } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import React, { useMemo, useState } from 'react';
import { tu } from '@/Hooks/useI18n';

/**
 * The Ghana team's customs worklist.
 *
 * Clearing happens standing at the port with a phone, not at a desk with a
 * form. So: one row per consignment, one button per stage that just happened,
 * and the declaration number asked for once — when the row is opened.
 *
 * The importer is told from this screen, which is why every stage button says
 * whether it texts them. Recording a stage is never just a note to self.
 */
export default function ClearanceIndex({ clearances, stages, riskChannels, icums, focus, openable, isAgent = false, agents = [] }) {
    const [openId, setOpenId] = useState(focus || null);
    const [opening, setOpening] = useState(false);
    const rows = clearances?.data || [];

    return (
        <OperationsLayout>
            <Head title={tu("Customs clearance")} />
            <div className="page">
                <PageHeading
                    title={isAgent ? tu("Your consignments at the port") : tu("Customs clearance")}
                    subtitle={isAgent
                        ? tu("The consignments the office has handed to you. Record each stage as it happens; the importer and the office are told from here.")
                        : tu("What is clearing at the port, and what each importer has been told.")}
                    actions={
                        isAgent ? null : (
                            <button type="button" className="btn btn-primary" onClick={() => setOpening(true)}>
                                <Plus size={17} />{' '}{tu("Record a declaration")}{' '}</button>
                        )
                    }
                />

                <div className="clearance-note">
                    <Landmark size={17} />
                    <p>
                        {isAgent
                            ? tu("This login is limited to clearing: the consignments assigned to you, and the stages you record on them. Everything you record here appears in the importer’s portal and on the company’s screens.")
                            : tu("Clearance stages are recorded by the Ghana team, a company administrator or the clearing agent. They are not read from ICUMS — there is no feed — so anything shown here was recorded by a person who was there. Every stage appears in the importer’s portal, and the stages marked “texts the importer” also go out as an SMS.")}
                    </p>
                </div>

                {rows.length === 0 ? (
                    <div className="empty-state">
                        <Landmark size={30} />
                        <h3>{tu("No consignment is in clearing")}</h3>
                        <p>{tu("When cargo arrives and a declaration is lodged, record it here.")}</p>
                    </div>
                ) : (
                    <div className="clearance-list">
                        {rows.map((row) => (
                            <ClearanceRow
                                key={row.id}
                                clearance={row}
                                stages={stages}
                                riskChannels={riskChannels}
                                icums={icums}
                                open={openId === row.id}
                                onToggle={() => setOpenId(openId === row.id ? null : row.id)}
                                isAgent={isAgent}
                                agents={agents}
                            />
                        ))}
                    </div>
                )}

                {clearances?.links?.length > 3 && (
                    <nav className="pagination" aria-label={tu("Clearance pages")}>
                        {clearances.links.map((link, index) =>
                            link.url ? (
                                <Link key={index} href={link.url} className={link.active ? 'active' : ''} dangerouslySetInnerHTML={{ __html: link.label }} />
                            ) : (
                                <span key={index} className="disabled" dangerouslySetInnerHTML={{ __html: link.label }} />
                            ),
                        )}
                    </nav>
                )}

                {opening && (
                    <OpenClearanceModal openable={openable} riskChannels={riskChannels} onClose={() => setOpening(false)} />
                )}
            </div>
        </OperationsLayout>
    );
}

function ClearanceRow({ clearance, stages, riskChannels, icums, open, onToggle, isAgent = false, agents = [] }) {
    const latest = clearance.events?.[0];
    const importer = clearance.customer?.name || 'Importer';
    const reference = clearance.batch?.reference || '';
    const position = stages.findIndex((stage) => stage.key === clearance.stage);

    return (
        <div className={`clearance-card ${open ? 'is-open' : ''}`}>
            <button type="button" className="clearance-head" onClick={onToggle} aria-expanded={open}>
                <div className="clearance-who">
                    <strong>{importer}</strong>
                    <span className="clearance-ref">
                        <Ship size={13} /> {reference || tu("no shipment")}
                        {clearance.batch?.destination ? ` · ${clearance.batch.destination}` : ''}
                    </span>
                </div>
                <div className="clearance-state">
                    <span className={`stage-pill stage-${clearance.stage}`}>{labelFor(stages, clearance.stage)}</span>
                    <span className="clearance-boe">{clearance.boe_number}</span>
                </div>
            </button>

            {/* Where this consignment is in the journey, at a glance. */}
            <div className="stage-track" aria-hidden="true">
                {stages.map((stage, index) => (
                    <span key={stage.key} className={index <= position ? 'done' : ''} title={stage.label} />
                ))}
            </div>

            <div className="clearance-meta">
                {clearance.clearing_agent_name && <span>{tu("Agent:")} <strong>{clearance.clearing_agent_name}</strong></span>}
                {clearance.clearing_agent_id ? null : (!isAgent && <span className="clearance-unassigned">{tu("Not assigned to an agent")}</span>)}
                {clearance.risk_channel && <span>{riskChannels[clearance.risk_channel] || clearance.risk_channel}</span>}
                {clearance.duty_assessed !== null && (
                    <span>{tu("Duty assessed:")}{' '}<strong>{clearance.currency} {Number(clearance.duty_assessed).toFixed(2)}</strong></span>
                )}
                {clearance.collection_code && <span>{tu("Collection code:")}{' '}<strong>{clearance.collection_code}</strong></span>}
                {latest && (
                    <span> {tu("Last:")} {labelFor(stages, latest.stage)}
                        {latest.actor_name ? tu(" by :value1", { value1: latest.actor_name }) : ''}
                        {latest.source === 'agent' ? tu("(agent)") : ''}
                    </span>
                )}
            </div>

            {open && (
                <div className="clearance-body">
                    <AdvanceForm clearance={clearance} stages={stages} riskChannels={riskChannels} />

                    <div className="clearance-side">
                        {!isAgent && agents.length > 0 && (
                            <AgentAssign clearance={clearance} agents={agents} />
                        )}
                        <a className="btn btn-secondary" href={icums.tracking_url} target="_blank" rel="noreferrer noopener">
                            <ExternalLink size={15} /> {icums.label || tu("Check on ICUMS")}
                        </a>
                        <p className="muted-small">{tu("Opens the official customs declaration page. Search it with declaration")}{' '}
                            <strong>{clearance.boe_number}</strong>{' '}{tu("and the importer's code.")}{' '}</p>
                        {clearance.customer?.phone && <p className="muted-small">{tu("Importer:")} {clearance.customer.phone}</p>}
                    </div>
                </div>
            )}
        </div>
    );
}

/**
 * Hand the consignment to one of the company's clearing-agent logins — or take
 * it back. The agent then sees this consignment, and only this one, on their own
 * worklist.
 */
function AgentAssign({ clearance, agents }) {
    const form = useForm({ clearing_agent_id: clearance.clearing_agent_id || '' });

    const submit = (event) => {
        event.preventDefault();
        form.post(route('clearance.assign', clearance.id), { preserveScroll: true });
    };

    return (
        <form className="clearance-assign" onSubmit={submit}>
            <label htmlFor={`agent-${clearance.id}`}>{tu("Clearing agent")}</label>
            <div className="clearance-assign-row">
                <select
                    id={`agent-${clearance.id}`}
                    value={form.data.clearing_agent_id}
                    onChange={(event) => form.setData('clearing_agent_id', event.target.value)}
                >
                    <option value="">{tu("Office (nobody assigned)")}</option>
                    {agents.map((agent) => (
                        <option key={agent.id} value={agent.id}>{agent.name}{agent.phone ? ` — ${agent.phone}` : ''}</option>
                    ))}
                </select>
                <button type="submit" className="btn btn-secondary" disabled={form.processing}>{tu("Assign")}</button>
            </div>
            {form.errors.clearing_agent_id && <p className="field-error">{form.errors.clearing_agent_id}</p>}
            <p className="muted-small">{tu("An agent sees only what is assigned to them.")}</p>
        </form>
    );
}

function AdvanceForm({ clearance, stages, riskChannels }) {
    const nextStages = useMemo(() => {
        const position = stages.findIndex((stage) => stage.key === clearance.stage);
        // The next stage forward, and every stage before it (a correction is
        // allowed — recorded as a new event, never by editing the old one).
        return {
            forward: stages.filter((_, index) => index > position),
            back: stages.filter((_, index) => index <= position),
        };
    }, [clearance.stage, stages]);

    const form = useForm({
        stage: nextStages.forward[0]?.key || clearance.stage,
        note: '',
        risk_channel: clearance.risk_channel || '',
        duty_assessed: clearance.duty_assessed ?? '',
        duty_paid: clearance.duty_paid ?? '',
        currency: clearance.currency || 'GHS',
        collection_code: clearance.collection_code || '',
        collection_point: clearance.collection_point || '',
        collection_hours: clearance.collection_hours || '',
        collection_instructions: clearance.collection_instructions || '',
    });

    const selected = stages.find((stage) => stage.key === form.data.stage);
    const isReady = form.data.stage === 'ready_for_collection';
    const needsDuty = ['duty_assessed', 'duty_paid', 'examination', 'released', 'ready_for_collection'].includes(form.data.stage);

    const submit = (event) => {
        event.preventDefault();
        form.post(route('clearance.advance', clearance.id), { preserveScroll: true });
    };

    return (
        <form className="clearance-form" onSubmit={submit}>
            <FormField label={tu("Stage")} error={form.errors.stage}>
                <select value={form.data.stage} onChange={(event) => form.setData('stage', event.target.value)}>
                    <optgroup label={tu("Move forward")}>
                        {nextStages.forward.map((stage) => (
                            <option key={stage.key} value={stage.key}>{stage.label}</option>
                        ))}
                    </optgroup>
                    {nextStages.back.length > 0 && (
                        <optgroup label={tu("Correct an earlier stage")}>
                            {nextStages.back.map((stage) => (
                                <option key={stage.key} value={stage.key}>{stage.label}</option>
                            ))}
                        </optgroup>
                    )}
                </select>
            </FormField>

            {selected && (
                <p className={`channel-hint ${selected.texts_importer ? 'loud' : 'quiet'}`}>
                    {selected.texts_importer
                        ? tu("The importer is texted this stage as well as seeing it in their portal.")
                        : tu("The importer sees this stage in their portal. No text message is sent.")}
                </p>
            )}

            <div className="form-grid-2">
                <FormField label={tu("Risk channel")} hint={tu("What customs assigned, if known.")}>
                    <select value={form.data.risk_channel} onChange={(event) => form.setData('risk_channel', event.target.value)}>
                        <option value="">{tu("Not known yet")}</option>
                        {Object.entries(riskChannels).map(([key, label]) => (
                            <option key={key} value={key}>{label}</option>
                        ))}
                    </select>
                </FormField>
                <FormField label={tu("Currency")}>
                    <input value={form.data.currency} onChange={(event) => form.setData('currency', event.target.value)} maxLength={8} />
                </FormField>
            </div>

            {needsDuty && (
                <div className="form-grid-2">
                    <FormField label={tu("Duty assessed")} error={form.errors.duty_assessed} hint={tu("Leave blank if not yet assessed.")}>
                        <input type="number" step="0.01" min="0" value={form.data.duty_assessed}
                            onChange={(event) => form.setData('duty_assessed', event.target.value)} />
                    </FormField>
                    <FormField label={tu("Duty paid")} error={form.errors.duty_paid}>
                        <input type="number" step="0.01" min="0" value={form.data.duty_paid}
                            onChange={(event) => form.setData('duty_paid', event.target.value)} />
                    </FormField>
                </div>
            )}

            {isReady && (
                <>
                    <div className="form-grid-2">
                        <FormField label={tu("Collection code")} error={form.errors.collection_code} hint={tu("What the importer presents at the gate.")}>
                            <input value={form.data.collection_code} onChange={(event) => form.setData('collection_code', event.target.value)} maxLength={32} />
                        </FormField>
                        <FormField label={tu("Collect from")} error={form.errors.collection_point}>
                            <input value={form.data.collection_point} onChange={(event) => form.setData('collection_point', event.target.value)}
                                placeholder={tu("e.g. Tema warehouse, gate 2")} maxLength={190} />
                        </FormField>
                    </div>
                    <div className="form-grid-2">
                        <FormField label={tu("Opening hours")} hint={tu("Sent to the importer with the collection notice.")}>
                            <input value={form.data.collection_hours} onChange={(event) => form.setData('collection_hours', event.target.value)}
                                placeholder={tu("e.g. Mon–Sat, 8:00–17:00")} maxLength={120} />
                        </FormField>
                        <FormField label={tu("What to bring")} hint={tu("Sent to the importer too — say it once, here.")}>
                            <input value={form.data.collection_instructions} onChange={(event) => form.setData('collection_instructions', event.target.value)}
                                placeholder={tu("e.g. ID and this code")} maxLength={1000} />
                        </FormField>
                    </div>
                </>
            )}

            <FormField label={tu("Note (optional)")} hint={tu("Kept with the stage, for the record.")}>
                <input value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} maxLength={1000} />
            </FormField>

            <button type="submit" className="btn btn-primary" disabled={form.processing}>
                {form.processing ? tu("Recording…") : tu("Record this stage")}
            </button>
        </form>
    );
}

function OpenClearanceModal({ openable, riskChannels, onClose }) {
    const form = useForm({
        customer_id: '', shipment_batch_id: '', boe_number: '', ucr_number: '',
        clearing_agent_name: '', clearing_agent_phone: '', risk_channel: '', notes: '',
    });

    const choose = (row) => {
        form.setData((data) => ({
            ...data,
            customer_id: row.customer_id,
            shipment_batch_id: row.shipment_batch_id,
        }));
    };

    const submit = (event) => {
        event.preventDefault();
        form.post(route('clearance.store'), { onSuccess: () => onClose() });
    };

    return (
        <div className="modal-layer" role="dialog" aria-modal="true" aria-label={tu("Record a declaration")}>
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal" onSubmit={submit}>
                <div className="modal-head">
                    <h2>{tu("Record a declaration")}</h2>
                    <button type="button" className="icon-btn" aria-label={tu("Close")} onClick={onClose}><X size={18} /></button>
                </div>

                {openable.length === 0 ? (
                    <div className="modal-body"><p className="muted-small">{tu("Every arrived consignment already has a customs record.")}</p></div>
                ) : (
                    <div className="modal-body">
                        <FormField label={tu("Which consignment?")} error={form.errors.customer_id || form.errors.shipment_batch_id}>
                            <div className="openable-list">
                                {openable.map((row) => {
                                    const chosen = form.data.customer_id === row.customer_id && form.data.shipment_batch_id === row.shipment_batch_id;
                                    return (
                                        <button type="button" key={`${row.customer_id}-${row.shipment_batch_id}`}
                                            className={`openable-row ${chosen ? 'chosen' : ''}`} onClick={() => choose(row)}>
                                            <strong>{row.customer_name}</strong>
                                            <span>{row.batch_reference} · {row.package_count} package{row.package_count === 1 ? '' : 's'}</span>
                                        </button>
                                    );
                                })}
                            </div>
                        </FormField>

                        <FormField label={tu("Declaration number (BOE)")} error={form.errors.boe_number}
                            hint={tu("Required — it is what links this record to the official ICUMS page.")}>
                            <input value={form.data.boe_number} onChange={(event) => form.setData('boe_number', event.target.value)}
                                placeholder={tu("From the clearing agent")} maxLength={64} />
                        </FormField>

                        <div className="form-grid-2">
                            <FormField label={tu("UCR number")}>
                                <input value={form.data.ucr_number} onChange={(event) => form.setData('ucr_number', event.target.value)} maxLength={64} />
                            </FormField>
                            <FormField label={tu("Risk channel")}>
                                <select value={form.data.risk_channel} onChange={(event) => form.setData('risk_channel', event.target.value)}>
                                    <option value="">{tu("Not known yet")}</option>
                                    {Object.entries(riskChannels).map(([key, label]) => (
                                        <option key={key} value={key}>{label}</option>
                                    ))}
                                </select>
                            </FormField>
                        </div>

                        <div className="form-grid-2">
                            <FormField label={tu("Clearing agent")} error={form.errors.clearing_agent_name}>
                                <input value={form.data.clearing_agent_name} onChange={(event) => form.setData('clearing_agent_name', event.target.value)} maxLength={190} />
                            </FormField>
                            <FormField label={tu("Agent phone")}>
                                <input value={form.data.clearing_agent_phone} onChange={(event) => form.setData('clearing_agent_phone', event.target.value)} maxLength={40} />
                            </FormField>
                        </div>

                        <div className="modal-footer">
                            <button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button>
                            <button type="submit" className="btn btn-primary" disabled={form.processing || !form.data.customer_id || !form.data.boe_number}>
                                {form.processing ? tu("Recording…") : tu("Record declaration")}
                            </button>
                        </div>
                    </div>
                )}
            </form>
        </div>
    );
}

function labelFor(stages, key) {
    return stages.find((stage) => stage.key === key)?.label || key;
}
