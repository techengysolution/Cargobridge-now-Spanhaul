#!/usr/bin/env python3
"""Wrap the copy that lives inside template literals and JSX fragments.

The codemod handles whole text nodes; these are the leftovers where an English
sentence is split around a number or a date, so it needs `t()` with a parameter
(or a Chinese fragment that reads correctly in front of a value). Each edit is
an exact-match replacement and is asserted to apply exactly once — if the file
has moved on, the script stops instead of guessing.
"""
import pathlib
import sys

ROOT = pathlib.Path('/home/user/spanhaul-code')

EDITS = [
    # ── Customer portal: collection banner, bills, statement, photos ──
    ('resources/js/Pages/Customer/Dashboard.jsx',
     "import { tu } from '@/Hooks/useI18n';",
     "import { t, tu } from '@/Hooks/useI18n';"),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     """{c.reference ? `Consignment ${c.reference}` : tu("Your consignment")}{c.destination ? ` · ${c.destination}` : ''}{c.ready_at ? ` · ready since ${new Date(c.ready_at).toLocaleDateString()}` : ''}""",
     """{c.reference ? `${tu("Consignment")} ${c.reference}` : tu("Your consignment")}{c.destination ? ` · ${c.destination}` : ''}{c.ready_at ? ` · ${t('customer.ready_since', { date: new Date(c.ready_at).toLocaleDateString() }, 'ready since :date')}` : ''}"""),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     "<div className=\"customer-section-head\"><div><h2>Bills & payments</h2>",
     "<div className=\"customer-section-head\"><div><h2>{tu(\"Bills & payments\")}</h2>"),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     """{charge.due_at ? ` · due ${new Date(charge.due_at).toLocaleDateString()}` : ''}""",
     """{charge.due_at ? ` · ${t('customer.charge_due', { date: new Date(charge.due_at).toLocaleDateString() }, 'due :date')}` : ''}"""),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     """{`${charge.breakdown.cbm} CBM × USD ${charge.breakdown.rate} = USD ${charge.breakdown.quoted_total}, at ${charge.breakdown.fx_rate} per USD 1.00`}""",
     """{t('billing.fx_preview', { cbm: charge.breakdown.cbm, rate: charge.breakdown.rate, quoted: charge.breakdown.quoted_total, fx: charge.breakdown.fx_rate }, ':cbm CBM × USD :rate = USD :quoted, at :fx per USD 1.00')}"""),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     """{payment.processing ? tu("Opening Paystack…") : `Pay ${money(charge.outstanding, charge.currency)}`}""",
     """{payment.processing ? tu("Opening Paystack…") : `${tu("Pay")} ${money(charge.outstanding, charge.currency)}`}"""),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     """{c.agent_name ? ` · agent: ${c.agent_name}${c.agent_phone ? ` (${c.agent_phone})` : ''}` : ''}""",
     """{c.agent_name ? ` · ${tu("Agent:")} ${c.agent_name}${c.agent_phone ? ` (${c.agent_phone})` : ''}` : ''}"""),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     """{event.recorded_by ? `· recorded by ${event.recorded_by}` : `· ${event.by}`}""",
     """{event.recorded_by ? `· ${tu("recorded by")} ${event.recorded_by}` : `· ${event.by}`}"""),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     """<h2><FileText size={16} style={{ display: 'inline', marginRight: 6 }} />Statement & receipts</h2>""",
     """<h2><FileText size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Statement & receipts")}</h2>"""),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     """{payment.refunded > 0 ? ` · refunded ${money(payment.refunded, payment.currency)}` : ''}""",
     """{payment.refunded > 0 ? ` · ${tu("refunded")} ${money(payment.refunded, payment.currency)}` : ''}"""),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     """{pkg.photos.length === 1 ? tu("Your carton, photographed at the warehouse") : `Your carton — ${pkg.photos.length} photos from the warehouse`}""",
     """{pkg.photos.length === 1 ? tu("Your carton, photographed at the warehouse") : t('customer.carton_photos', { count: pkg.photos.length }, 'Your carton — :count photos from the warehouse')}"""),
    ('resources/js/Pages/Customer/Dashboard.jsx',
     """{statement.company?.name || 'your shipping company'}""",
     """{statement.company?.name || tu("your shipping company")}"""),

    # ── WhatsApp integration: connection line and readiness dates ─────
    ('resources/js/Pages/Owner/Integrations/WhatsApp.jsx',
     "import { tu } from '@/Hooks/useI18n';",
     "import { t, tu } from '@/Hooks/useI18n';"),
    ('resources/js/Pages/Owner/Integrations/WhatsApp.jsx',
     """`Phone ID ${connection.phone_number_id} · WABA ${connection.waba_id} · Graph ${connection.graph_version} · ${connection.simulation?'Simulation mode':'LIVE'}`""",
     """`${tu("Phone ID")} ${connection.phone_number_id} · ${tu("WABA ID")} ${connection.waba_id} · ${tu("Graph API version")} ${connection.graph_version} · ${connection.simulation?tu("Simulation mode"):tu("Production mode")}`"""),
    ('resources/js/Pages/Owner/Integrations/WhatsApp.jsx',
     """{readiness.basic_test_accepted_at?`Accepted ${new Date(readiness.basic_test_accepted_at).toLocaleString()}`:tu("Send hello_world above")}""",
     """{readiness.basic_test_accepted_at?t('whatsapp.accepted_at', { time: new Date(readiness.basic_test_accepted_at).toLocaleString() }, 'Accepted :time'):tu("Send hello_world above")}"""),
    ('resources/js/Pages/Owner/Integrations/WhatsApp.jsx',
     """{readiness.launch_test_accepted_at?`Accepted ${new Date(readiness.launch_test_accepted_at).toLocaleString()} for ${readiness.test_recipient_masked}`:tu("Not completed")}""",
     """{readiness.launch_test_accepted_at?t('whatsapp.accepted_for', { time: new Date(readiness.launch_test_accepted_at).toLocaleString(), recipient: readiness.test_recipient_masked }, 'Accepted :time for :recipient'):tu("Not completed")}"""),
    ('resources/js/Pages/Owner/Integrations/WhatsApp.jsx',
     """{readiness.last_webhook_at?`Received ${new Date(readiness.last_webhook_at).toLocaleString()}`:tu("Waiting for a launch-test delivery event")}""",
     """{readiness.last_webhook_at?t('whatsapp.received_at', { time: new Date(readiness.last_webhook_at).toLocaleString() }, 'Received :time'):tu("Waiting for a launch-test delivery event")}"""),
    ('resources/js/Pages/Owner/Integrations/WhatsApp.jsx',
     """{readiness.next_token_rotation_at?`Next token rotation ${new Date(readiness.next_token_rotation_at).toLocaleDateString()}`:tu("Owners and rotation date required")}""",
     """{readiness.next_token_rotation_at?t('whatsapp.next_rotation', { date: new Date(readiness.next_token_rotation_at).toLocaleDateString() }, 'Next token rotation :date'):tu("Owners and rotation date required")}"""),

    # ── Monitoring: latest run line and alert column ──────────────────
    ('resources/js/Pages/Owner/Monitoring.jsx',
     "import { tu } from '@/Hooks/useI18n';",
     "import { t, tu } from '@/Hooks/useI18n';"),
    ('resources/js/Pages/Owner/Monitoring.jsx',
     """`${latest.failure_count} check(s) need attention`""",
     """t('monitoring.needs_attention', { count: latest.failure_count }, ':count check(s) need attention')"""),
    ('resources/js/Pages/Owner/Monitoring.jsx',
     """`Checked ${new Date(latest.created_at).toLocaleString()} · scheduled ${schedule.toLowerCase()}`""",
     """t('monitoring.checked', { time: new Date(latest.created_at).toLocaleString(), schedule: schedule.toLowerCase() }, 'Checked :time · scheduled :schedule')"""),
    ('resources/js/Pages/Owner/Monitoring.jsx',
     """`The scheduler will run ${schedule.toLowerCase()}, or run it now.`""",
     """t('monitoring.will_run', { schedule: schedule.toLowerCase() }, 'The scheduler will run :schedule, or run it now.')"""),
    ('resources/js/Pages/Owner/Monitoring.jsx',
     """`Sent ${new Date(run.alert_sent_at).toLocaleString()}`""",
     """t('monitoring.alert_sent', { time: new Date(run.alert_sent_at).toLocaleString() }, 'Sent :time')"""),
    ('resources/js/Pages/Owner/Monitoring.jsx',
     """|| 'Check the detail and follow the hint.'""",
     """|| tu("Check the detail and follow the hint.")"""),

    # ── Consolidations: charge preview and settlement meta ────────────
    ('resources/js/Pages/Consolidations/Show.jsx',
     "import { tu } from '@/Hooks/useI18n';",
     "import { t, tu } from '@/Hooks/useI18n';"),
    ('resources/js/Pages/Consolidations/Show.jsx',
     """{`${Number(form.data.total_cbm || 0).toFixed(3)} CBM × USD ${Number(form.data.rate_per_cbm || 0).toFixed(2)} = USD ${previewQuoted.toFixed(2)} · ${form.data.currency} ${previewCharge.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} at ${Number(form.data.fx_rate || 0).toFixed(4)}`}""",
     """{t('billing.fx_preview_full', { cbm: Number(form.data.total_cbm || 0).toFixed(3), rate: Number(form.data.rate_per_cbm || 0).toFixed(2), quoted: previewQuoted.toFixed(2), currency: form.data.currency, charge: previewCharge.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }), fx: Number(form.data.fx_rate || 0).toFixed(4) }, ':cbm CBM × USD :rate = USD :quoted · :currency :charge at :fx')}"""),
    ('resources/js/Pages/Consolidations/Show.jsx',
     """`Paystack ${paystack.mode} checkout ready`""",
     """t('billing.paystack_ready', { mode: paystack.mode }, 'Paystack :mode checkout ready')"""),
    ('resources/js/Pages/Consolidations/Show.jsx',
     """` · last reminder ${new Date(settlement.last_reminder_at).toLocaleString()}`""",
     """` · ${t('billing.last_reminder', { time: new Date(settlement.last_reminder_at).toLocaleString() }, 'last reminder :time')}`"""),
    ('resources/js/Pages/Consolidations/Show.jsx',
     """|| 'Importer'""",
     """|| tu("Importer")"""),

    # ── Public tracking: the delay line ──────────────────────────────
    ('resources/js/Pages/Tracking/Show.jsx',
     """`⚠ ${t('tracking.delayed', null, 'Delayed')} — ${aiEta.days_in_transit} ${t('tracking.days_in_transit', null, 'days in transit')} (expected ${aiEta.avg_date})`""",
     """`⚠ ${t('tracking.delay_line', { days: aiEta.days_in_transit, date: aiEta.avg_date }, 'Delayed — :days days in transit (expected :date)')}`"""),

    # ── Staff previewing a customer portal ───────────────────────────
    ('resources/js/Layouts/CustomerLayout.jsx',
     """`You are previewing this customer’s portal as staff ${support_preview.staff_name || ''} (owner → staff → customer chain for training).`""",
     """t('portal.preview_staff_chained', { name: support_preview.staff_name || '' }, 'You are previewing this customer’s portal as staff :name (owner → staff → customer chain for training).')"""),
    ('resources/js/Layouts/CustomerLayout.jsx',
     """`You are previewing this customer’s portal as staff ${support_preview.staff_name || ''}.`""",
     """t('portal.preview_staff', { name: support_preview.staff_name || '' }, 'You are previewing this customer’s portal as staff :name.')"""),

    # ── Owner search ─────────────────────────────────────────────────
    ('resources/js/Pages/Owner/Search.jsx',
     "import { tu } from '@/Hooks/useI18n';",
     "import { t, tu } from '@/Hooks/useI18n';"),
    ('resources/js/Pages/Owner/Search.jsx',
     """` · mark ${item.shipping_mark}`""",
     """` · ${tu("mark")} ${item.shipping_mark}`"""),
    ('resources/js/Pages/Owner/Search.jsx',
     """{item.sms_pilot_remaining!==undefined?`${item.sms_pilot_remaining} SMS left`:''}""",
     """{item.sms_pilot_remaining!==undefined?t('owner.sms_left', { count: item.sms_pilot_remaining }, 'SMS credits left: :count'):''}"""),
    ('resources/js/Pages/Owner/Search.jsx',
     """|| 'paystack not set'""",
     """|| tu("Paystack not connected")"""),
    ('resources/js/Pages/Owner/Search.jsx',
     """|| 'Unidentified'""",
     """|| tu("Unidentified")"""),

    # ── Clearance, verify, billing, receiving, packages ──────────────
    ('resources/js/Pages/Clearance/Index.jsx',
     """<strong>{clearance.boe_number}</strong> and the importer&apos;s code.""",
     """<strong>{clearance.boe_number}</strong> {tu("and the importer's code.")}"""),
    ('resources/js/Pages/Clearance/Index.jsx',
     """|| 'Importer'""",
     """|| tu("Importer")"""),
    ('resources/js/Pages/Clearance/Index.jsx',
     """|| 'no shipment'""",
     """|| tu("No shipment yet")"""),
    ('resources/js/Pages/Customer/Auth/Verify.jsx',
     "import { tu } from '@/Hooks/useI18n';",
     "import { t, tu } from '@/Hooks/useI18n';"),
    ('resources/js/Pages/Customer/Auth/Verify.jsx',
     """`${code.length} of ${LENGTH} digits entered.`""",
     """t('customer.digits_entered', { entered: code.length, total: LENGTH }, ':entered of :total digits entered.')"""),
    ('resources/js/Pages/Owner/Companies/Billing.jsx',
     """` (+${summary.voided_count} voided)`""",
     """` (+${summary.voided_count} ${tu("voided bills")})`"""),
    ('resources/js/Pages/Owner/Companies/Show.jsx',
     """|| 'System'""",
     """|| tu("System")"""),
    ('resources/js/Pages/Owner/Activity/Index.jsx',
     """|| 'System'""",
     """|| tu("System")"""),
    ('resources/js/Pages/Owner/Dashboard.jsx',
     """|| 'System'""",
     """|| tu("System")"""),
    ('resources/js/Pages/Consolidations/Index.jsx',
     """|| 'Failed'""",
     """|| tu("Failed")"""),
    ('resources/js/Pages/Receive/Index.jsx',
     """|| 'Parse failed'""",
     """|| tu("Parse failed")"""),
    ('resources/js/Pages/Settings/Company.jsx',
     """|| 'Choose another logo file.'""",
     """|| tu("Choose another logo file.")"""),
    ('resources/js/Pages/Packages/Details.jsx',
     "import { tu } from '@/Hooks/useI18n';",
     "import { t, tu } from '@/Hooks/useI18n';"),
    ('resources/js/Pages/Packages/Details.jsx',
     """{`${waiting - rows.length} more are waiting — save these and the next page loads.`}""",
     """{t('receive.more_waiting', { count: waiting - rows.length }, ':count more are waiting — save these and the next page loads.')}"""),
    ('resources/js/Pages/Packages/Index.jsx',
     """{allMatching ? `All ${packages.total} matching` : `${selected.length} selected`}""",
     """{allMatching ? t('packages.all_matching', { count: packages.total }, 'All :count matching') : t('packages.selected', { count: selected.length }, ':count selected')}"""),
    ('resources/js/Pages/Packages/Index.jsx',
     """|| 'Unidentified'""",
     """|| tu("Unidentified")"""),
    ('resources/js/Pages/Packages/Show.jsx',
     """|| 'Unidentified'""",
     """|| tu("Unidentified")"""),
    ('resources/js/Pages/Packages/Show.jsx',
     """|| 'cartons'""",
     """|| tu("cartons")"""),
    ('resources/js/Components/AiChatbot.jsx',
     """|| 'China Warehouse'""",
     """|| tu("China Warehouse")"""),
    ('resources/js/Pages/Usage/Index.jsx',
     "import { tu } from '@/Hooks/useI18n';",
     "import { t, tu } from '@/Hooks/useI18n';"),
    ('resources/js/Pages/Usage/Index.jsx',
     """{smsAccount.age_hours !== null ? ` (last checked ${smsAccount.age_hours < 1 ? 'just now' : `${smsAccount.age_hours}h ago`})` : ''}""",
     """{smsAccount.age_hours !== null ? t('usage.last_checked', { age: smsAccount.age_hours < 1 ? tu("just now") : `${smsAccount.age_hours}h ago` }, ' (last checked :age)') : ''}"""),
    ('resources/js/Pages/Schedules/Index.jsx',
     """<Send size={14}/>Publish & notify</button>""",
     """<Send size={14}/>{tu("Publish & notify")}</button>"""),
    ('resources/js/Pages/Welcome.jsx',
     """<div><strong>Received &amp; verified</strong>""",
     """<div><strong>{tu("Received & verified")}</strong>"""),
]

changed = {}
problems = []
for rel, old, new in EDITS:
    path = ROOT / rel
    text = path.read_text(encoding='utf-8')
    count = text.count(old)
    if count != 1:
        problems.append(f'{rel}: found {count}× {old[:70]!r}')
        continue
    path.write_text(text.replace(old, new), encoding='utf-8')
    changed[rel] = changed.get(rel, 0) + 1

for rel, n in sorted(changed.items()):
    print(f'  {n:>2}  {rel}')
print(f'\n{sum(changed.values())} edits in {len(changed)} files')
if problems:
    print('\nNOT APPLIED:')
    for p in problems:
        print('   ', p)
    sys.exit(1)
