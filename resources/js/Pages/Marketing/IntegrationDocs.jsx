import { Head } from '@inertiajs/react';
import { MarketingPage } from '@/Components/Marketing';
import { KeyRound, Webhook } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

/**
 * Customer integration docs — private by design. Not linked from anywhere
 * public and noindex by the app's default robots meta; the owner shares the
 * URL with the customer. The content is versioned alongside the API (v1):
 * if a route or payload changes, this page changes in the same commit.
 */
export default function IntegrationDocs({ company, apiBase, widget }) {
    const code = {
        background: '#101B21', color: '#D8E2EA', borderRadius: 8, padding: '14px 16px',
        overflowX: 'auto', fontSize: 13, lineHeight: 1.55, fontFamily: 'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
        whiteSpace: 'pre', margin: '10px 0',
    };
    const h2 = { fontSize: 20, fontWeight: 750, margin: '34px 0 10px' };
    const p = { fontSize: 14.5, lineHeight: 1.65, color: '#3c4658', margin: '8px 0' };
    const th = { textAlign: 'left', padding: '8px 12px', borderBottom: '2px solid #E4DDD1', fontSize: 12, textTransform: 'uppercase', letterSpacing: '.4px', color: '#7a8698', whiteSpace: 'nowrap' };
    const td = { padding: '9px 12px', borderBottom: '1px solid #F0ECE3', fontSize: 13.5, color: '#3c4658', verticalAlign: 'top' };

    return (
        <MarketingPage title={`${company.name} — API & Webhook integration`} description={`${company.name}'s private integration guide for the Spanhaul cargo API and webhooks.`} routeName="marketing.integration.docs">
            <Head title={`${company.name} — API & Webhook integration`} />
            <div style={{ maxWidth: 780, margin: '0 auto', padding: '8px 20px 60px' }}>
                <p style={p}><strong>{company.name}</strong> {tu("— this guide is private to your integration. Everything below is served from Spanhaul's API under")} <code style={{ background: '#F4F1EA', padding: '2px 6px', borderRadius: 4 }}>v1</code>:</p>
                <div style={{ ...code, background: '#F4F1EA', color: '#101B21', border: '1px solid #E4DDD1' }}>{apiBase}</div>

                <h2 style={h2}>{tu("1. Authentication")}</h2>
                <p style={p}>
                    {tu("Your account manager issues an API credential for you in the Spanhaul console and gives you the token once. Every request carries it as a Bearer token — your company's cargo only, and nothing from any other company.")} {tu("Writing needs the")} <code style={{ background: '#F4F1EA', padding: '2px 6px', borderRadius: 4 }}>write:packages</code> {tu("scope, granted explicitly when you ask.")}
                </p>
                <div style={code}>{`curl ${apiBase}/packages \\
  -H "Authorization: Bearer <your-token>"`}</div>
                <p style={p}>
                    {tu("Tokens are shown exactly once. We store only their hash, so there is no way for anyone — including us — to display a token again. If a token is lost, ask for a new credential.")}
                </p>
                <table style={{ borderCollapse: 'collapse', width: '100%' }}>
                    <tbody>
                        <tr><td style={td}><code>401</code></td><td style={td}>{tu("Missing or unknown token.")}</td></tr>
                        <tr><td style={td}><code>403</code> — inactive</td><td style={td}>{tu("The credential was deactivated. Ask your account manager.")}</td></tr>
                        <tr><td style={td}><code>403</code> — insufficient_scope</td><td style={td}>{tu("This credential was not granted that scope. Ask for the scope to be added.")}</td></tr>
                        <tr><td style={td}><code>404</code></td><td style={td}>{tu("The reference does not exist in your company.")}</td></tr>
                        <tr><td style={td}><code>409</code></td><td style={td}>{tu("Registration clash — the tracking number already belongs to a different importer in your company.")}</td></tr>
                        <tr><td style={td}><code>422</code></td><td style={td}>{tu("The write cannot be applied: invalid payload, no fields sent, or the warehouse has the carton now.")}</td></tr>
                    </tbody>
                </table>

                <h2 style={h2}>{tu("2. Endpoints")}</h2>
                <p style={p}>{tu("Each credential carries explicit scopes; it can only call what it was granted.")}</p>
                <table style={{ borderCollapse: 'collapse', width: '100%' }}>
                    <thead>
                        <tr><th style={th}>{tu("Scope")}</th><th style={th}>{tu("Endpoint")}</th><th style={th}>{tu("Returns")}</th></tr>
                    </thead>
                    <tbody>
                        <tr><td style={td}><code>read:packages</code></td><td style={td}><code>GET /packages</code></td><td style={td}>{tu("Your packages, newest first (paginated)")}</td></tr>
                        <tr><td style={td}><code>read:packages</code></td><td style={td}><code>GET /packages/{'{ref}'}</code></td><td style={td}>{tu("One package by internal ID or courier tracking number")}</td></tr>
                        <tr><td style={td}><code>read:statuses</code></td><td style={td}><code>GET /packages/{'{ref}'}/statuses</code></td><td style={td}>{tu("The package's full status timeline")}</td></tr>
                        <tr><td style={td}><code>read:batches</code></td><td style={td}><code>GET /batches</code> · <code>GET /batches/{'{ref}'}</code></td><td style={td}>{tu("Consolidation batches and one by reference")}</td></tr>
                        <tr><td style={td}><code>read:invoices</code></td><td style={td}><code>GET /invoices</code> · <code>GET /invoices/{'{customer_code}'}</code></td><td style={td}>{tu("Bills and confirmed payments (your importer's own statement, in machine form)")}</td></tr>
                    </tbody>
                </table>

                <p style={p}><strong>{tu("Writing")}</strong>{tu(" — one scope, granted explicitly when you ask for it:")}</p>
                <table style={{ borderCollapse: 'collapse', width: '100%' }}>
                    <thead>
                        <tr><th style={th}>{tu("Scope")}</th><th style={th}>{tu("Endpoint")}</th><th style={th}>{tu("Returns")}</th></tr>
                    </thead>
                    <tbody>
                        <tr><td style={td}><code>write:packages</code></td><td style={td}><code>POST /packages</code></td><td style={td}>{tu("Register expected cargo (the importer is referenced by your customer_code)")}</td></tr>
                        <tr><td style={td}><code>write:packages</code></td><td style={td}><code>PUT /packages/{'{ref}'}</code></td><td style={td}>{tu("Correct a package while it is still expected — send only what changed")}</td></tr>
                    </tbody>
                </table>
                <p style={p}>{tu("Status is never writable: a package's journey is proved in the warehouse, not by a caller. While a package is still expected you may correct its details; once the warehouse has the carton, the record is the warehouse's and corrections stop (422).")}</p>

                <h2 style={h2}><span style={{ display: 'inline-flex', gap: 8, alignItems: 'center' }}><Webhook size={19} /> {tu("3. Webhooks — live events")}</span></h2>
                <p style={p}>
                    {tu("Instead of polling, register one HTTPS endpoint and we will push an event the moment it happens. Your account manager registers the endpoint for you in the Spanhaul console and hands you its signing secret once.")}
                </p>
                <p style={p}><strong>{tu("The envelope")}</strong>{tu(" — every delivery is a POST of:")}</p>
                <div style={code}>{`{
  "id": 1042,
  "type": "package.status_changed",
  "created_at": "2026-10-07T09:15:00+00:00",
  "data": { "…": "event-specific fields, below" }
}`}</div>
                <p style={p}><strong>{tu("The headers")}</strong>:</p>
                <table style={{ borderCollapse: 'collapse', width: '100%' }}>
                    <thead>
                        <tr><th style={th}>{tu("Header")}</th><th style={th}>{tu("Meaning")}</th></tr>
                    </thead>
                    <tbody>
                        <tr><td style={td}><code>X-Spanhaul-Event</code></td><td style={td}>{tu("The event ID (stable — use it for idempotency)")}</td></tr>
                        <tr><td style={td}><code>X-Spanhaul-Timestamp</code></td><td style={td}>{tu("Unix seconds the delivery was sent")}</td></tr>
                        <tr><td style={td}><code>X-Spanhaul-Signature</code></td><td style={td}><code>sha256=</code>{tu("HMAC-SHA256 of")} <code>{"<timestamp>.<raw-body>"}</code>{tu(" with your secret")}</td></tr>
                    </tbody>
                </table>
                <p style={p}><strong>{tu("Verify every delivery")}</strong>{tu(" — compute the HMAC over the timestamp and the raw request body, compare in constant time, and reject stale events:")}</p>
                <div style={code}>{`// PHP
$ts   = $_SERVER['HTTP_X_SPANHUL_TIMESTAMP'];
$sig  = $_SERVER['HTTP_X_SPANHUL_SIGNATURE'];
$body = file_get_contents('php://input');

if (abs(time() - (int) $ts) > 300) { http_response_code(400); exit; } // stale
$expected = 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, $secret);
if (!hash_equals($expected, $sig)) { http_response_code(400); exit; }      // forged`}</div>
                <div style={code}>{`// Node
const crypto = require('crypto');
const ts = req.headers['x-spanhaul-timestamp'];
const sig = req.headers['x-spanhaul-signature'];

if (Math.abs(Date.now() / 1000 - Number(ts)) > 300) return res.status(400).end();
const expected = 'sha256=' + crypto.createHmac('sha256', secret)
  .update(ts + '.' + req.rawBody).digest('hex');
if (!crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(sig)))
  return res.status(400).end();`}</div>
                <p style={p}>
                    {tu("Answer 2xx quickly — we treat anything else (or a timeout) as a failure and retry with backoff: 1 min, 5 min, 30 min, 2 h, 6 h. After the sixth failed attempt the event is marked exhausted and visible in the console; your account manager can replay any event to you on request. Use the event ID to deduplicate: retries and replays are re-sends of the same event.")}
                </p>

                <h2 style={h2}>{tu("4. Event catalog")}</h2>
                <table style={{ borderCollapse: 'collapse', width: '100%' }}>
                    <thead>
                        <tr><th style={th}>{tu("Type")}</th><th style={th}>{tu("Fires when")}</th><th style={th}>{tu("data fields")}</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style={td}><code>package.received</code></td>
                            <td style={td}>{tu("A package physically arrives at the China warehouse and is verified")}</td>
                            <td style={td}><code>internal_id</code> · <code>tracking_number</code> · <code>status</code> · <code>location</code> · <code>at</code></td>
                        </tr>
                        <tr>
                            <td style={td}><code>package.status_changed</code></td>
                            <td style={td}>{tu("A package's status changes at any point in the journey")}</td>
                            <td style={td}><code>internal_id</code> · <code>tracking_number</code> · <code>from</code> → <code>to</code> · <code>location</code> · <code>at</code></td>
                        </tr>
                        <tr>
                            <td style={td}><code>batch.loaded</code></td>
                            <td style={td}>{tu("A consolidation batch is loaded (ready to ship)")}</td>
                            <td style={td}><code>reference</code> · <code>method</code> · <code>origin</code> · <code>destination</code> · <code>at</code></td>
                        </tr>
                        <tr>
                            <td style={td}><code>shipment.departed</code></td>
                            <td style={td}>{tu("The batch's vessel/flight departs China")}</td>
                            <td style={td}><code>reference</code> · <code>method</code> · <code>origin</code> · <code>destination</code> · <code>at</code></td>
                        </tr>
                        <tr>
                            <td style={td}><code>shipment.arrived</code></td>
                            <td style={td}>{tu("The batch arrives in Ghana")}</td>
                            <td style={td}><code>reference</code> · <code>method</code> · <code>origin</code> · <code>destination</code> · <code>at</code></td>
                        </tr>
                        <tr>
                            <td style={td}><code>charge.confirmed</code></td>
                            <td style={td}>{tu("A bill's payment is confirmed (money actually settled)")}</td>
                            <td style={td}><code>payment_reference</code> · <code>amount</code> · <code>currency</code> · <code>bill_reference</code> · <code>paid_at</code></td>
                        </tr>
                        <tr>
                            <td style={td}><code>webhook.test</code></td>
                            <td style={td}>{tu("Sent on demand from the console when you test the endpoint")}</td>
                            <td style={td}><code>note</code> · <code>credential</code></td>
                        </tr>
                    </tbody>
                </table>

                <h2 style={h2}>{tu("5. Tracking widget on your website")}</h2>
                <p style={p}>
                    {tu("Their customers never leave their own website: paste this one line into any page and the tracker appears — the search box, the live package card, and the company's own brand the moment a package resolves.")}
                </p>
                <div style={code}>{widget.snippet}</div>
                <p style={p}>{tu("The widget shows exactly what the public tracking page shows — nothing more. Size it with the width and height attributes; it is an ordinary iframe.")}</p>

                <h2 style={h2}><span style={{ display: 'inline-flex', gap: 8, alignItems: 'center' }}><KeyRound size={19} /> {tu("6. Getting started")}</span></h2>
                <p style={p}>1. {tu("Receive your token from your account manager.")}</p>
                <p style={p}>2. {tu("Check it works:")}</p>
                <div style={code}>{`curl ${apiBase}/packages -H "Authorization: Bearer <your-token>"`}</div>
                <p style={p}>3. {tu("Give your account manager your webhook URL (HTTPS, reachable from the public internet).")}</p>
                <p style={p}>4. {tu("They fire a webhook.test event — verify the signature, then you are live.")}</p>

                <div style={{ marginTop: 36, padding: '14px 16px', background: '#F4F1EA', border: '1px solid #E4DDD1', borderRadius: 8, fontSize: 13, color: '#5a6478' }}>
                    {tu("v1: read your cargo, receive events, and — with the")} <code style={{ background: '#F4F1EA', padding: '2px 6px', borderRadius: 4 }}>write:packages</code> {tu("scope — register and correct expected cargo. Status is never writable. Questions: contact your account manager.")}
                </div>
            </div>
        </MarketingPage>
    );
}
