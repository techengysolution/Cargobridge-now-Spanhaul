import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, Box, Clock3, Package, Plane, Plus, ScanLine } from 'lucide-react';
import { PackageStatusBadge, PageHeading } from '@/Components/ProductUI';
import { t } from '@/Hooks/useI18n';

/* China receiving desk, as a bento grid (spec: Staff dashboard).
   Priority order on a phone: what needs you, quick actions, today's numbers,
   the pipeline, then the latest activity. Every figure is a stored count or sum. */

const BENTO_CSS = `
.cd-bento{display:grid;grid-template-columns:1fr;gap:16px;background:#F7F9FC;padding:16px;border-radius:16px;}
.cd-tile{background:#FFFFFF;border:1px solid #E2E8F0;border-radius:16px;padding:20px;box-shadow:0 2px 4px rgba(0,0,0,.02);min-width:0;}
.cd-title{margin:0 0 14px;font-size:11px;font-weight:600;letter-spacing:.05em;text-transform:uppercase;color:#64748B;}
.cd-value{font-size:24px;font-weight:700;color:#0F172A;line-height:1.15;}
.cd-muted{font-size:13px;color:#64748B;margin-top:4px;}
.cd-tint-amber{background:#FFFBEB;border-color:#FDE68A;}
.cd-tint-red{background:#FEF2F2;border-color:#FECACA;}
.cd-item{display:flex;align-items:center;gap:10px;padding:12px 0;border-top:1px solid #EEF2F6;font-size:15px;color:#0F172A;}
.cd-item:first-of-type{border-top:0;padding-top:0;}
.cd-dot{width:8px;height:8px;border-radius:50%;flex:0 0 8px;}
.cd-dot-amber{background:#F59E0B;}
.cd-dot-red{background:#EF4444;}
.cd-dot-green{background:#10B981;}
.cd-stats{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
.cd-stat{background:#F7F9FC;border-radius:12px;padding:14px;}
.cd-actions{display:grid;grid-template-columns:1fr;gap:10px;}
.cd-btn{display:flex;align-items:center;justify-content:center;gap:8px;min-height:52px;padding:0 16px;border-radius:12px;font-size:15px;font-weight:600;text-decoration:none;}
.cd-btn-primary{background:#3B82F6;color:#FFFFFF;}
.cd-btn-secondary{background:#FFFFFF;color:#1D4ED8;border:1px solid #CBD5E1;}
.cd-btn-small{min-height:40px;padding:0 12px;}
.cd-row{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:10px 0;border-top:1px solid #EEF2F6;}
.cd-row:first-of-type{border-top:0;}
.cd-row-main{min-width:0;}
.cd-row-main strong{display:block;font-size:14px;color:#0F172A;overflow-wrap:anywhere;}
.cd-row-main span{font-size:12px;color:#64748B;}
.cd-pipe{display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-top:1px solid #EEF2F6;font-size:15px;color:#0F172A;}
.cd-pipe:first-of-type{border-top:0;}
.cd-pipe b{font-size:18px;color:#0F172A;}
.cd-icon{vertical-align:-3px;margin-right:8px;}
.cd-empty{font-size:14px;color:#64748B;margin:0;}
@media (min-width:680px){
  .cd-bento{grid-template-columns:repeat(2,1fr);}
  .cd-actions{grid-template-columns:1fr 1fr;}
}
@media (min-width:1024px){
  .cd-bento{grid-template-columns:repeat(4,1fr);}
  .cd-span-2{grid-column:span 2;}
  .cd-span-4{grid-column:1 / -1;}
}
`;

export default function ChinaDashboard({ metrics, bento = {}, recentPackages = [] }) {
    const needs = metrics.needs_attention ?? 0;
    const failed = metrics.failed_notifications ?? 0;
    const hasUrgent = needs > 0 || failed > 0;
    const urgentTint = failed > 0 ? 'cd-tint-red' : needs > 0 ? 'cd-tint-amber' : '';

    return (
        <OperationsLayout>
            <Head title={t('staff.china.title', null, 'China warehouse')} />
            <PageHeading
                eyebrow={t('staff.china.eyebrow', null, 'China operations')}
                title={t('staff.china.heading', null, 'Warehouse receiving desk')}
                description={t('staff.china.description', null, 'Scan, verify and prepare packages for shipment to Ghana.')}
            />
            <style>{BENTO_CSS}</style>

            <div className="cd-bento">
                {/* 1. Needs you now: urgent actions come first. */}
                <section className={`cd-tile cd-span-2 ${urgentTint}`}>
                    <h2 className="cd-title">{t('staff.china.needs_now', null, 'Needs you now')}</h2>
                    {hasUrgent ? (
                        <>
                            {needs > 0 && (
                                <div className="cd-item">
                                    <span className="cd-dot cd-dot-amber" />
                                    <span style={{ flex: 1 }}>
                                        <strong>{needs}</strong> {t('staff.china.need_attention', null, 'package(s) need attention')}
                                    </span>
                                    <Link className="cd-btn cd-btn-secondary cd-btn-small" href={route('packages.index')}>
                                        {t('staff.china.review', null, 'Review')}
                                    </Link>
                                </div>
                            )}
                            {failed > 0 && (
                                <div className="cd-item">
                                    <span className="cd-dot cd-dot-red" />
                                    <span style={{ flex: 1 }}>
                                        <strong>{failed}</strong> {t('staff.china.failed_notes', null, 'customer notification(s) failed to send')}
                                    </span>
                                </div>
                            )}
                        </>
                    ) : (
                        <div className="cd-item">
                            <span className="cd-dot cd-dot-green" />
                            <span>{t('staff.china.nothing_now', null, 'Nothing needs you right now.')}</span>
                        </div>
                    )}
                </section>

                {/* 2. Quick actions: the two things this desk does most. */}
                <section className="cd-tile cd-span-2">
                    <h2 className="cd-title">{t('staff.china.quick', null, 'Quick actions')}</h2>
                    <div className="cd-actions">
                        <Link className="cd-btn cd-btn-primary" href={route('receive.index')}>
                            <ScanLine size={18} /> {t('staff.china.scan', null, 'Scan package')}
                        </Link>
                        <Link className="cd-btn cd-btn-secondary" href={route('batches.index')}>
                            <Plus size={18} /> {t('staff.china.create_batch', null, 'Create batch')}
                        </Link>
                    </div>
                </section>

                {/* 3. Today's numbers, as a 2x2 grid. */}
                <section className="cd-tile cd-span-2">
                    <h2 className="cd-title">{t('staff.china.today', null, "Today's stats")}</h2>
                    <div className="cd-stats">
                        <div className="cd-stat">
                            <span className="cd-value">{metrics.received_today ?? 0}</span>
                            <div className="cd-muted">{t('staff.labels.received_today', null, 'Received today')}</div>
                        </div>
                        <div className="cd-stat">
                            <span className="cd-value">{bento.loaded_today ?? 0}</span>
                            <div className="cd-muted">{t('staff.china.loaded_today', null, 'Loaded today')}</div>
                        </div>
                        <div className="cd-stat">
                            <span className="cd-value">{metrics.awaiting_shipment ?? 0}</span>
                            <div className="cd-muted">{t('staff.china.pending_batching', null, 'Pending batching')}</div>
                        </div>
                        <div className="cd-stat">
                            <span className="cd-value">{Number(bento.pending_weight_kg || 0).toFixed(1)} <small style={{ fontSize: 14 }}>kg</small></span>
                            <div className="cd-muted">{t('staff.china.pending_weight', null, 'Weight waiting to ship')}</div>
                        </div>
                    </div>
                </section>

                {/* 4. Pipeline: where packages sit right now. */}
                <section className="cd-tile cd-span-2">
                    <h2 className="cd-title">{t('staff.china.pipeline', null, 'Pipeline')}</h2>
                    <div className="cd-pipe"><span><Box size={15} className="cd-icon" />{t('staff.labels.expected', null, 'Expected packages')}</span><b>{metrics.expected ?? 0}</b></div>
                    <div className="cd-pipe"><span><Clock3 size={15} className="cd-icon" />{t('staff.labels.awaiting', null, 'Awaiting shipment')}</span><b>{metrics.awaiting_shipment ?? 0}</b></div>
                    <div className="cd-pipe"><span><AlertTriangle size={15} className="cd-icon" />{t('staff.labels.attention', null, 'Needs attention')}</span><b>{needs}</b></div>
                    <div className="cd-pipe"><span><Plane size={15} className="cd-icon" />{t('staff.china.in_ghana', null, 'Arrived in Ghana')}</span><b>{metrics.arrived_ghana ?? 0}</b></div>
                </section>

                {/* 5. Latest activity: the five most recent packages. */}
                <section className="cd-tile cd-span-4">
                    <h2 className="cd-title">{t('staff.china.activity', null, 'Recent activity')}</h2>
                    {recentPackages.slice(0, 5).map(pkg => (
                        <div className="cd-row" key={pkg.id}>
                            <div className="cd-row-main">
                                <strong>{pkg.internal_id} · {pkg.customer}</strong>
                                <span>{pkg.updated_at}</span>
                            </div>
                            <PackageStatusBadge status={pkg.status} />
                        </div>
                    ))}
                    {!recentPackages.length && (
                        <div className="cd-empty"><Package size={16} className="cd-icon" />{t('staff.empty_body', null, 'Expected packages will appear here.')}</div>
                    )}
                </section>
            </div>
        </OperationsLayout>
    );
}
