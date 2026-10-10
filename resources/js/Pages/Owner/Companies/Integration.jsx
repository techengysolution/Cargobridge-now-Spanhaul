import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, KeyRound, Play, RotateCw, Send, ShieldOff, Webhook } from 'lucide-react';
import { useState } from 'react';
import FormField from '@/Components/FormField';
import { PageHeading, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

// Mirrors ApiCredential::SCOPES (app/Models/ApiCredential.php). A new
// surface adds its scope there first, then here.
const SCOPES = [
    ['read:packages', 'Packages', tu("Packages and their current state")],
    ['read:statuses', 'Status history', tu("The full status timeline for a package")],
    ['read:batches', 'Batches / shipments', tu("Consolidation batches and their journey")],
    ['read:invoices', 'Invoices / charges', tu("Bills and confirmed payments")],
    ['write:packages', 'Write packages', tu("Create and correct expected cargo — never status")],
];

/**
 * Customer integration — slices 4-6. The operator's console for a company's
 * external systems: API credentials (tokens shown once), webhook endpoints
 * (secrets shown once), signed test events, and per-event replay. The server
 * (slice 4) does all the actual delivery; this page is the console over it.
 */
export default function Integration({ company, credentials = [], events = [], deliveries = [], queuedCount = 0, integration_secret: secret = null, credential_token: apiToken = null, widget = null }) {
    const { flash } = usePage().props;

    const bannerStyle = (tone) => ({
        display: 'flex', gap: 9, alignItems: 'flex-start', padding: '11px 14px', borderRadius: 6,
        marginBottom: 14, fontSize: 14, lineHeight: 1.45,
        ...(tone === 'error'
            ? { background: '#FDF2F2', border: '1px solid #F3C1C1', color: '#8A2B2B' }
            : { background: '#F1F8F1', border: '1px solid #BFDDBF', color: '#2C5E2C' }),
    });

    return (
        <OwnerLayout>
            <Head title={`${company.name} — ${tu("Customer integration")}`} />
            <PageHeading
                eyebrow={tu("Customer integration")}
                title={`${company.name} — ${tu("Integration")}`}
                description={tu("Where this company's systems connect: API keys for reading their cargo, and webhooks for live events.")}
                actions={<Link className="btn btn-secondary" href={route('owner.companies.show', company.id)}><ArrowLeft size={17} />{tu("Back to company")}</Link>}
            />

            {flash?.success && <div style={bannerStyle('success')}><Check size={16} style={{ marginTop: 2, flexShrink: 0 }} />{flash.success}</div>}
            {flash?.error && <div style={bannerStyle('error')}><Copy size={16} style={{ marginTop: 2, flexShrink: 0 }} />{flash.error}</div>}

            {secret && (
                <SecretBanner
                    secret={secret}
                    title={tu("Webhook signing secret — shown once")}
                    note={tu("The customer needs this to verify webhook signatures. It cannot be shown again — if it is lost, rotate it below.")}
                />
            )}
            {apiToken && (
                <SecretBanner
                    secret={apiToken}
                    title={tu("API token — shown once")}
                    note={tu("Send this to your customer. After this page it can never be shown again — only its hash is kept, so a lost token means issuing a new credential.")}
                />
            )}

            <h2 style={{ fontSize: 14, letterSpacing: '.6px', textTransform: 'uppercase', color: '#7a8698', margin: '22px 0 10px' }}>{tu("API credentials")}</h2>
            <IssueCredential company={company} />
            {credentials.length === 0 && (
                <div className="panel" style={{ padding: 18, color: '#7a8698', fontSize: 14 }}>
                    {tu("This company has no API credentials yet — issue one above. Each credential holds the API token and the webhook endpoint.")}
                </div>
            )}
            {credentials.map((c) => (
                <CredentialCard key={c.id} company={company} credential={c} />
            ))}

            <h2 style={{ fontSize: 14, letterSpacing: '.6px', textTransform: 'uppercase', color: '#7a8698', margin: '26px 0 10px' }}>
                {tu("Recent events")} {queuedCount > 0 && <span className="status status-warning" style={{ marginLeft: 8 }}><span className="status-dot" />{tu(":count queued", { count: queuedCount })}</span>}
            </h2>
            <div className="panel" style={{ padding: 0 }}>
                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr><th>{tu("Event")}</th><th>{tu("Reference")}</th><th>{tu("Created")}</th><th>{tu("Delivery")}</th><th /></tr>
                        </thead>
                        <tbody>
                            {events.length === 0 && (
                                <tr><td colSpan={5} style={{ color: '#7a8698' }}>{tu("No events yet — they appear as packages move, batches load, and invoices pay.")}</td></tr>
                            )}
                            {events.map((e) => (
                                <tr key={e.id}>
                                    <td><code style={{ fontSize: 12.5 }}>{e.event_type}</code></td>
                                    <td>{e.reference}</td>
                                    <td>{formatTime(e.created_at)}</td>
                                    <td>{e.dispatched_at ? <StatusBadge status="delivered" label={tu("Delivered")} /> : <StatusBadge status="queued" label={tu("Queued")} />}</td>
                                    <td style={{ textAlign: 'right' }}>
                                        <button type="button" className="btn btn-tiny btn-secondary" onClick={() => router.post(route('owner.company.integrations.replay', { company: company.id, event: e.id }), {}, { preserveScroll: true })}>
                                            <Play size={12} /> {tu("Replay")}
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            <h2 style={{ fontSize: 14, letterSpacing: '.6px', textTransform: 'uppercase', color: '#7a8698', margin: '26px 0 10px' }}>{tu("Delivery log (latest 50)")}</h2>
            <div className="panel" style={{ padding: 0 }}>
                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr><th>{tu("Time")}</th><th>{tu("Credential")}</th><th>{tu("Event")}</th><th>{tu("Attempt")}</th><th>{tu("Status")}</th><th>{tu("HTTP")}</th><th>{tu("Problem")}</th></tr>
                        </thead>
                        <tbody>
                            {deliveries.length === 0 && (
                                <tr><td colSpan={7} style={{ color: '#7a8698' }}>{tu("No delivery attempts yet. Register an endpoint and send a test event.")}</td></tr>
                            )}
                            {deliveries.map((d) => (
                                <tr key={d.id}>
                                    <td>{formatTime(d.created_at)}</td>
                                    <td>{d.credential_name}</td>
                                    <td><code style={{ fontSize: 12.5 }}>{d.event_type}</code></td>
                                    <td>#{d.attempt}</td>
                                    <td><StatusBadge status={d.status} label={d.status === 'exhausted' ? tu("Exhausted") : d.status} /></td>
                                    <td>{d.http_status ?? '—'}</td>
                                    <td style={{ whiteSpace: 'normal', maxWidth: 320, fontSize: 12.5, color: '#8A2B2B' }}>{d.error || ''}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            <h2 style={{ fontSize: 14, letterSpacing: '.6px', textTransform: 'uppercase', color: '#7a8698', margin: '26px 0 10px' }}>
                {tu("Website tracking widget")}
            </h2>
            <div style={{ padding: '16px 18px', borderRadius: 8, border: '1px solid #E4DDD1', background: '#FBFAF7' }}>
                <p style={{ fontSize: 13.5, lineHeight: 1.6, color: '#3c4658', margin: '0 0 10px' }}>
                    {tu("Paste this one line into the company's website: their customers enter a tracking number on their own site and get the live package card — the company's brand, powered by Spanhaul.")}
                </p>
                <SnippetCard text={widget.snippet} />
            </div>
            </div>
        </OwnerLayout>
    );
}

function SnippetCard({ text }) {
    const [copied, setCopied] = useState(false);

    const copy = () => {
        const done = () => { setCopied(true); setTimeout(() => setCopied(false), 2000); };
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(done);
        } else {
            done();
        }
    };

    return (
        <div>
            <pre style={{ margin: 0, padding: '12px 14px', background: '#101B21', color: '#D8E2EA', borderRadius: 6, fontSize: 12.5, lineHeight: 1.55, overflowX: 'auto', whiteSpace: 'pre' }}>{text}</pre>
            <button type="button" className="btn btn-tiny btn-secondary" style={{ marginTop: 8 }} onClick={copy}>
                {copied ? <Check size={12} /> : <Copy size={12} />} {copied ? tu("Copied") : tu("Copy snippet")}
            </button>
        </div>
    );
}

function SecretBanner({ secret, title, note }) {
    const [copied, setCopied] = useState(false);

    const copy = () => {
        const done = () => { setCopied(true); setTimeout(() => setCopied(false), 2000); };
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(secret).then(done).catch(done);
        } else {
            done();
        }
    };

    return (
        <div style={{ padding: '14px 16px', borderRadius: 8, border: '2px solid #2C5E2C', background: '#F1F8F1', marginBottom: 14 }}>
            <div style={{ fontSize: 14, fontWeight: 700, color: '#2C5E2C', marginBottom: 4 }}>{title}</div>
            <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
                <code style={{ fontSize: 14, background: '#fff', border: '1px solid #BFDDBF', borderRadius: 5, padding: '7px 10px', wordBreak: 'break-all' }}>{secret}</code>
                <button type="button" className="btn btn-tiny btn-primary" onClick={copy}>
                    {copied ? <Check size={12} /> : <Copy size={12} />} {copied ? tu("Copied") : tu("Copy")}
                </button>
            </div>
            <div style={{ fontSize: 12.5, color: '#2C5E2C', marginTop: 7 }}>{note}</div>
        </div>
    );
}

function IssueCredential({ company }) {
    const form = useForm({ name: '', scopes: ['read:packages'] });

    const toggle = (scope) => {
        const has = form.data.scopes.includes(scope);
        form.setData('scopes', has ? form.data.scopes.filter((s) => s !== scope) : [...form.data.scopes, scope]);
    };

    const submit = () => {
        if (form.processing) return;
        form.post(route('owner.company.integrations.credential.store', company.id), {
            name: form.data.name,
            scopes: form.data.scopes,
        }, { preserveScroll: true });
    };

    return (
        <div className="panel" style={{ padding: 16, marginBottom: 12 }}>
            <div style={{ display: 'flex', gap: 8, alignItems: 'center', marginBottom: 10 }}>
                <KeyRound size={16} style={{ color: '#7a8698' }} />
                <strong style={{ fontSize: 15 }}>{tu("Issue a new credential")}</strong>
            </div>
            <div style={{ display: 'flex', gap: 12, flexWrap: 'wrap', alignItems: 'flex-end' }}>
                <FormField label={tu("Name")} error={form.errors.name}>
                    <input
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        placeholder="Acme ERP"
                        style={{ width: 260, height: 38, padding: '0 11px', border: '1px solid #D8D2C6', borderRadius: 5, fontSize: 14, background: '#fff' }}
                    />
                </FormField>
                <div>
                    <div style={{ fontSize: 13, fontWeight: 650, marginBottom: 5 }}>{tu("Read access (scopes)")}</div>
                    <div style={{ display: 'flex', gap: 14, flexWrap: 'wrap' }}>
                        {SCOPES.map(([scope, label, hint]) => (
                            <label key={scope} title={hint} style={{ display: 'flex', gap: 6, alignItems: 'center', fontSize: 13.5, cursor: 'pointer' }}>
                                <input type="checkbox" checked={form.data.scopes.includes(scope)} onChange={() => toggle(scope)} />
                                {label}
                            </label>
                        ))}
                    </div>
                    {form.errors.scopes && <div style={{ fontSize: 12, color: '#8A2B2B', marginTop: 4 }}>{form.errors.scopes}</div>}
                </div>
                <button type="button" className="btn btn-primary" onClick={submit} disabled={form.processing || form.data.name.trim() === ''}>
                    <KeyRound size={15} /> {tu("Issue credential")}
                </button>
            </div>
        </div>
    );
}

function CredentialCard({ company, credential }) {
    const form = useForm({ url: credential.webhook_url || '', rotate_secret: false });
    const [confirming, setConfirming] = useState(false);

    const active = credential.is_active !== false;

    const submit = () => {
        if (form.processing || !active) return;
        form.put(route('owner.company.integrations.endpoint', company.id), {
            credential_id: credential.id,
            webhook_url: form.data.url,
            rotate_secret: form.data.rotate_secret,
        }, { preserveScroll: true, onSuccess: () => form.reset('rotate_secret') });
    };

    const sendTest = () => {
        if (form.processing || !active) return;
        router.post(route('owner.company.integrations.test', company.id), { credential_id: credential.id }, { preserveScroll: true });
    };

    const revoke = () => {
        if (!confirming) { setConfirming(true); return; }
        router.post(route('owner.company.integrations.credential.revoke', { company: company.id, credential: credential.id }), {}, { preserveScroll: true });
    };

    return (
        <div className="panel" style={{ padding: 16, marginBottom: 12, opacity: active ? 1 : 0.75 }}>
            <div style={{ display: 'flex', gap: 10, alignItems: 'center', flexWrap: 'wrap', marginBottom: 12 }}>
                <strong style={{ fontSize: 15.5 }}>{credential.name}</strong>
                {active
                    ? <StatusBadge status="active" label={tu("Active")} />
                    : <StatusBadge status="disabled" label={tu("Revoked")} />}
                {credential.scopes?.map((s) => (
                    <span key={s} style={{ fontSize: 11.5, background: '#F4F1EA', border: '1px solid #E4DDD1', borderRadius: 10, padding: '2px 9px', color: '#7a8698' }}>{s}</span>
                ))}
                {credential.last_delivery && (
                    <span style={{ marginLeft: 'auto' }}>
                        <StatusBadge status={credential.last_delivery.status} label={`${tu("Last attempt")}: ${credential.last_delivery.status}${credential.last_delivery.http_status ? ` · HTTP ${credential.last_delivery.http_status}` : ''}`} />
                    </span>
                )}
            </div>

            {!active && (
                <div style={{ fontSize: 13, color: '#7a8698', marginBottom: 10 }}>
                    {tu("This credential is revoked: its API token no longer works and it no longer receives webhooks. Issue a new credential to replace it.")}
                </div>
            )}

            {active && (
                <>
                    <FormField label={tu("Endpoint URL")}>
                        <input
                            value={form.data.url}
                            onChange={(e) => form.setData('url', e.target.value)}
                            placeholder="https://customer.example.com/webhooks/spanhaul"
                            style={{ width: '100%', maxWidth: 560, height: 38, padding: '0 11px', border: '1px solid #D8D2C6', borderRadius: 5, fontSize: 14, background: '#fff' }}
                        />
                    </FormField>
                    <div style={{ fontSize: 12, color: '#8792a2', marginTop: 5 }}>{tu("HTTPS only, reachable from our servers, no private IPs. Leave empty to remove the endpoint (its secret is retired with it).")}</div>
                </>
            )}

            <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap', marginTop: 12 }}>
                {active && (
                    <>
                        <button type="button" className="btn btn-primary" onClick={submit} disabled={form.processing}>
                            <Webhook size={15} /> {tu("Save endpoint")}
                        </button>
                        {credential.has_secret && (
                            <button type="button" className="btn btn-secondary" onClick={() => { form.setData('rotate_secret', true); submit(); }} disabled={form.processing}>
                                <RotateCw size={15} /> {tu("Rotate secret")}
                            </button>
                        )}
                        <button type="button" className="btn btn-secondary" onClick={sendTest} disabled={form.processing || !credential.webhook_url}>
                            <Send size={15} /> {tu("Send test event")}
                        </button>
                        <span style={{ marginLeft: 'auto', fontSize: 13, color: '#7a8698' }}>
                            {credential.has_secret
                                ? <span>{tu("Secret")}: <code style={{ fontSize: 12.5 }}>whsec_••••{credential.secret_suffix}</code></span>
                                : tu("No secret yet — saving an endpoint generates one.")}
                        </span>
                    </>
                )}
                {active && (
                    <button
                        type="button"
                        className={`btn btn-tiny ${confirming ? 'btn-danger-soft' : 'btn-secondary'}`}
                        onClick={revoke}
                        style={active ? { marginLeft: active ? 0 : 'auto' } : undefined}
                    >
                        <ShieldOff size={13} /> {confirming ? tu("Confirm revoke — the token stops working") : tu("Revoke")}
                    </button>
                )}
            </div>
        </div>
    );
}

function formatTime(iso) {
    if (!iso) return '—';
    return new Date(iso).toLocaleString();
}
