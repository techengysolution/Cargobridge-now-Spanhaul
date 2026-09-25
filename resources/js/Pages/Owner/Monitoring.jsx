import OwnerLayout from '@/Layouts/OwnerLayout';
import FormField from '@/Components/FormField';
import { Head, router, useForm } from '@inertiajs/react';
import { Activity, CheckCircle2, ExternalLink, Mail, Play, ShieldCheck, Smartphone, TriangleAlert, HelpCircle, Wrench } from 'lucide-react';
import { PageHeading, PrimaryButton, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

const HELP = {
    'Database': 'If this fails: check DB credentials in .env, check disk space, restart MySQL. No data loss — queries just fail.',
    'Portal URLs': 'If this fails: one of owner/staff/customer domains not responding. Check DNS and web server. External UptimeRobot will also alert.',
    'Queue workers': 'If this fails: queue not running. Run: php artisan queue:restart then ensure supervisor/systemd is running queue:work.',
    'Failed jobs': 'If many failed jobs: check storage/logs/laravel.log, then retry or flush failed_jobs table after fixing root cause.',
    'Notifications': 'If queued >100 or many failed: SMS gateway or queue stuck. Check the SMS provider balance, the messaging token, and the queue workers.',
    'SMS gateway': 'If not configured: importer messages stay inside app only. Configure ARKESEL_API_KEY and SMS_SENDER_ID in .env to enable SMS.',
    'Online payments': 'If not configured: importers cannot pay online. Set the payment keys in the company settings for each tenant.',
    'Backup': 'If backup missing: DirectAdmin not creating backups. Check backup_path is correct (/home/user/backups) and DirectAdmin schedule.',
    'Sales enquiries': 'If new enquiries waiting >24h: marketing leads not followed up. Go to Sales enquiries page and mark contacted.',
    'Certificates': 'If TLS expiring <14 days: renew SSL via DirectAdmin or LetsEncrypt. Check auto-renew cron.',
};

export default function Monitoring({ settings, latest, history = [], healthUrls = {}, mailerReady, schedule }) {
    const form = useForm({
        enabled: Boolean(settings.enabled),
        alert_email: settings.alert_email || '',
        backup_path: settings.backup_path || '',
        alert_cooldown_minutes: settings.alert_cooldown_minutes || 60,
    });
    const device = useForm({
        device_tester: '',
        device_details: '',
        device_result: 'passed',
        device_notes: '',
    });

    const save = event => {
        event.preventDefault();
        form.put(route('owner.monitoring.update'), { preserveScroll: true });
    };
    const saveDevice = event => {
        event.preventDefault();
        device.post(route('owner.monitoring.device-test'), { preserveScroll: true, onSuccess: () => device.reset() });
    };

    return (
        <OwnerLayout>
            <Head title={tu("Operational monitoring")} />
            <PageHeading
                eyebrow={tu("Platform reliability")}
                title={tu("Operational monitoring")}
                description={tu("Automated checks for portal availability, queues, SMS gateway, online payment service, notification delivery, backups and TLS certificates. Each check tells you what to do if it fails.")}
                actions={<PrimaryButton icon={Play} onClick={() => router.post(route('owner.monitoring.run'))}>{tu("Run checks now")}</PrimaryButton>}
            />

            <section className={`panel monitor-overview ${latest?.status || 'not-run'}`}>
                <span className="monitor-overview-icon">{latest?.status === 'healthy' ? <CheckCircle2 size={28} /> : <TriangleAlert size={28} />}</span>
                <div>
                    <span className="eyebrow">{tu("LATEST AUTOMATED RUN")}</span>
                    <h2>{latest ? (latest.status === 'healthy' ? tu("All monitored systems passed") : tu(":latest_failure_count check(s) need attention", { latest_failure_count: latest.failure_count })) : tu("No automated result yet")}</h2>
                    <p>{latest ? tu("Checked :value1 · scheduled :value2", { value1: new Date(latest.created_at).toLocaleString(), value2: schedule.toLowerCase() }) : tu("The scheduler will run :value1, or run it now.", { value1: schedule.toLowerCase() })}</p>
                </div>
                <StatusBadge status={latest?.status || tu("not run")} />
            </section>

            {latest && <section className="monitor-check-grid">
                {latest.checks.map((check, index) => {
                    const help = HELP[check.label] || HELP[Object.keys(HELP).find(k => check.label.includes(k))] || tu("Check the detail and follow the hint.");
                    return (
                        <article className={`panel ${check.ok ? 'ok' : 'failed'}`} key={`${check.label}-${index}`} style={{ position: 'relative' }}>
                            <div style={{ display: 'flex', gap: 8, alignItems: 'flex-start' }}>
                                {check.ok ? <CheckCircle2 size={19} /> : <TriangleAlert size={19} />}
                                <div style={{ flex: 1 }}><strong>{check.label}</strong><span style={{ display: 'block', fontSize: 15, marginTop: 2 }}>{check.detail}</span>
                                    <span style={{ display: 'flex', gap: 6, marginTop: 6, fontSize: 14.5, color: '#6F767D', background: '#FAF8F4', padding: '6px 8px', borderRadius: 6 }}><Wrench size={12} style={{ flexShrink: 0, marginTop: 2 }} />{help}</span>
                                </div>
                            </div>
                        </article>
                    );
                })}
            </section>}

            <div className="monitor-layout">
                <section className="panel monitor-settings-card">
                    <div className="panel-head border-head"><div><h2>{tu("Alert & backup settings")}</h2><p>{tu("The platform owner receives rate-limited alerts when a check fails.")}</p></div></div>
                    <form className="form-body" onSubmit={save}>
                        <label className="checkbox-line"><input type="checkbox" checked={form.data.enabled} onChange={event => form.setData('enabled', event.target.checked)} /><span><strong>{tu("Run scheduled monitoring")}</strong><small>{tu("Checks execute every five minutes.")}</small></span></label>
                        <div className="form-grid monitor-settings-grid">
                            <FormField label={tu("Accountable operator email")} required error={form.errors.alert_email}><input type="email" value={form.data.alert_email} onChange={event => form.setData('alert_email', event.target.value)} /></FormField>
                            <FormField label={tu("Alert cooldown (minutes)")} required error={form.errors.alert_cooldown_minutes}><input type="number" min="15" max="1440" value={form.data.alert_cooldown_minutes} onChange={event => form.setData('alert_cooldown_minutes', event.target.value)} /></FormField>
                            <FormField label={tu("DirectAdmin backup folder")} required error={form.errors.backup_path} className="span-2"><input value={form.data.backup_path} onChange={event => form.setData('backup_path', event.target.value)} placeholder={tu("/home/user/backups or /backup")} /><small style={{ fontSize: 14.5, color: '#6F767D' }}>{tu("Must start with /home/, /backup/, /var/backups/ or /opt/backups/ for safety.")}</small></FormField>
                        </div>
                        <div className={`monitor-mail-state ${mailerReady ? 'ok' : 'warning'}`}>
                            <Mail size={17} /><span><strong>{mailerReady ? tu("Outgoing email is configured") : tu("Outgoing alert email needs configuration")}</strong><small>{mailerReady ? tu("Failure alerts can leave the server.") : tu("Checks and owner-panel alerts still work, but a real SMTP/mail transport must be configured for external email.")}</small></span>
                        </div>
                        <div className="integration-form-actions"><PrimaryButton type="submit" icon={ShieldCheck}>{tu("Save monitoring settings")}</PrimaryButton></div>
                    </form>
                </section>

                <section className="panel external-monitor-card">
                    <div className="panel-head border-head"><div><h2>{tu("Independent outage monitoring")}</h2><p>{tu("An external uptime provider can still alert you if this entire server goes offline.")}</p></div></div>
                    <div className="external-health-list">
                        {Object.entries(healthUrls).map(([label, url]) => <div key={label}><Activity size={17} /><span><strong>{label}</strong><code>{url}</code></span><a href={url} target="_blank" rel="noreferrer" aria-label={tu("Open :label health endpoint", { label: label })}><ExternalLink size={15} /></a></div>)}
                    </div>
                    <p className="monitor-note">{tu("Add all three URLs to UptimeRobot, Better Stack or another independent service, using the accountable operator email above. A healthy endpoint returns HTTP 200 with no private system details.")}</p>
                </section>
            </div>

            <section className="panel device-acceptance-card">
                <div className="panel-head border-head"><div><h2>{tu("Physical-device acceptance")}</h2><p>{tu("Record a real staff or customer phone after completing the short checklist.")}</p></div>{settings.device_tested_at && <StatusBadge status={settings.device_result} />}</div>
                <div className="device-acceptance-layout">
                    <ol>
                        <li>{tu("Sign in using the normal PIN, OTP or staff account.")}</li>
                        <li>{tu("Open and close the mobile navigation.")}</li>
                        <li>{tu("Search for or register a package.")}</li>
                        <li>{tu("Open a dialog, type into its fields, then close it.")}</li>
                        <li>{tu("Confirm text, buttons and tables are readable without sideways page scrolling.")}</li>
                        <li>{tu("Complete one normal staff action or view one customer update.")}</li>
                    </ol>
                    <form onSubmit={saveDevice}>
                        <div className="form-grid">
                            <FormField label={tu("Tester")} required error={device.errors.device_tester}><input value={device.data.device_tester} onChange={event => device.setData('device_tester', event.target.value)} placeholder={tu("Name")} /></FormField>
                            <FormField label={tu("Phone and browser")} required error={device.errors.device_details}><input value={device.data.device_details} onChange={event => device.setData('device_details', event.target.value)} placeholder={tu("e.g. Tecno Spark 10 · Chrome")} /></FormField>
                            <FormField label={tu("Result")} required error={device.errors.device_result}><select value={device.data.device_result} onChange={event => device.setData('device_result', event.target.value)}><option value="passed">{tu("Passed")}</option><option value="failed">{tu("Failed")}</option></select></FormField>
                            <FormField label={tu("Notes")} error={device.errors.device_notes}><textarea value={device.data.device_notes} onChange={event => device.setData('device_notes', event.target.value)} placeholder={tu("What was tested or what needs fixing?")} /></FormField>
                        </div>
                        <div className="integration-form-actions"><PrimaryButton type="submit" icon={Smartphone}>{tu("Record device test")}</PrimaryButton></div>
                    </form>
                </div>
                {settings.device_tested_at && <p className="last-device-test"><Smartphone size={16} />{tu("Last result: ")}<strong>{settings.device_result}</strong> {tu("by")} {settings.device_tester} on {new Date(settings.device_tested_at).toLocaleString()} · {settings.device_details}</p>}
            </section>

            {history.length > 0 && <section className="panel monitor-history-card">
                <div className="panel-head border-head"><div><h2>{tu("Recent monitoring runs")}</h2><p>{tu("The latest 20 scheduled or manual checks.")}</p></div></div>
                <div className="table-wrap"><table className="data-table"><thead><tr><th>{tu("Time")}</th><th>{tu("Result")}</th><th>{tu("Failures")}</th><th>{tu("Alert")}</th></tr></thead><tbody>{history.map(run => <tr key={run.id}><td>{new Date(run.created_at).toLocaleString()}</td><td><StatusBadge status={run.status} /></td><td>{run.failure_count}</td><td>{run.alert_sent_at ? tu("Sent :value1", { value1: new Date(run.alert_sent_at).toLocaleString() }) : (run.alert_error || tu("Not needed"))}</td></tr>)}</tbody></table></div>
            </section>}
        </OwnerLayout>
    );
}

