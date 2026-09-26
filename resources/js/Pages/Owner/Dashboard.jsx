import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, Building2, CheckCircle2, Globe2, History, Package, Plane, Plus, Users, XCircle, Bell, DollarSign, Inbox, Activity } from 'lucide-react';
import CompanyLogo from '@/Components/CompanyLogo';
import { Avatar, PackageStatusBadge, PageHeading, StatusBadge } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

function OwnerMetric({ icon: Icon, label, value, note, color, href }) {
    const content = (
        <div className="metric-card owner-metric">
            <div className={`metric-icon metric-${color}`}><Icon size={20} /></div>
            <div className="metric-copy">
                <span>{label}</span>
                <strong>{value}</strong>
                <small>{note}</small>
            </div>
        </div>
    );
    return href ? <Link href={href}>{content}</Link> : content;
}

const HEALTH_LABEL = {
    operational: 'Operational',
    warning: 'Needs a decision',
    attention: 'Needs attention',
};

export default function Dashboard({ metrics, companies, recentPackages, recentActivity, health }) {
    return (
        <OwnerLayout>
            <Head title={tu("Platform owner overview")} />
            <PageHeading
                eyebrow={tu("Spanhaul platform")}
                title={tu("Owner control center")}
                description={tu("Manage every shipping company and monitor activity across the platform.")}
                actions={
                    <Link className="btn btn-primary" href={route('owner.companies.index')}>
                        <Plus size={17} />{tu("Add shipping company")}{' '}</Link>
                }
            />

            <section className="metric-grid owner-metric-grid" style={{ gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))' }}>
                <OwnerMetric icon={Building2} label={tu("Shipping companies")} value={metrics.companies} note={tu(":value1 active / :value2 suspended", { value1: metrics.active_companies, value2: metrics.companies - metrics.active_companies })} color="blue" href={route('owner.companies.index')} />
                <OwnerMetric icon={Users} label={tu("Company staff")} value={metrics.staff} note={tu(":value1 importers", { value1: metrics.customers })} color="green" href={route('owner.staff.index')} />
                <OwnerMetric icon={Package} label={tu("Packages")} value={metrics.packages} note="Across all companies" color="amber" href={route('owner.search')} />
                <OwnerMetric icon={Plane} label={tu("Active shipments")} value={metrics.active_shipments} note="Air + sea open" color="red" href={route('owner.shipments.index')} />
                <OwnerMetric icon={Bell} label={tu("Failed notifications")} value={metrics.failed_notifications || 0} note={tu(":value1 queued", { value1: metrics.queued_notifications || 0 })} color={metrics.failed_notifications > 0 ? "red" : "green"} href={route('owner.monitoring.index')} />
                <OwnerMetric icon={DollarSign} label={tu("Collected this month")} value={`$${Number(metrics.collected_this_month||0).toLocaleString()}`} note={tu(":value1 overdue", { value1: metrics.overdue_accounts||0 })} color={metrics.overdue_accounts>0?"red":"green"} href={route('owner.reports.index')} />
                <OwnerMetric icon={Inbox} label={tu("New enquiries")} value={metrics.new_enquiries || 0} note="Need first reply" color={metrics.new_enquiries>0?"amber":"blue"} href={route('owner.sales-enquiries.index')} />
                <OwnerMetric icon={Activity} label={"Monitoring"} value={health.state} note={health.summary} color={health.state==='operational'?'green': health.state==='warning'?'amber':'red'} href={route('owner.monitoring.index')} />
            </section>

            <div className="owner-dashboard-grid">
                <section className="panel owner-company-panel">
                    <div className="panel-head">
                        <div>
                            <h2>{tu("Shipping companies")}</h2>
                            <p>{tu("Account status and platform activity")}</p>
                        </div>
                        <Link className="text-button" href={route('owner.companies.index')}>{tu("Manage all")}</Link>
                    </div>
                    <div className="owner-company-list">
                        {companies.map((company) => (
                            <Link href={route('owner.companies.show', company.id)} className="owner-company-row" key={company.id}>
                                <CompanyLogo company={company} size={34} />
                                <span className="owner-company-name">
                                    <strong>{company.name}</strong>
                                    <small>
                                        {company.plan} · {company.users_count} staff
                                        {company.subscription ? ` · ${company.subscription.currency} ${Number(company.subscription.amount).toLocaleString()}` : tu("· not billed")}
                                    </small>
                                </span>
                                <span className="owner-company-stat"><strong>{company.customers_count}</strong><small>importers</small></span>
                                <span className="owner-company-stat"><strong>{company.packages_count}</strong><small>packages</small></span>
                                <StatusBadge status={company.status} />
                            </Link>
                        ))}
                        {!companies.length && (
                            <div className="empty-state">
                                <Building2 size={28} />
                                <h3>{tu("No shipping companies yet")}</h3>
                                <p>{tu("Add the first company to get started.")}</p>
                            </div>
                        )}
                    </div>
                </section>

                <section className="panel owner-health-panel">
                    <div className="panel-head">
                        <div>
                            <h2>{tu("Platform health")}</h2>
                            <p>{tu("Live checks: DB, SMS, online payments, WhatsApp, queue, notifications, TLS")}</p>
                        </div>
                        <Link className="text-button" href={route('owner.monitoring.index')}>{tu("Monitoring")}</Link>
                    </div>
                    <div className={`platform-health-score ${health.state}`}>
                        <span><Globe2 size={27} /></span>
                        <strong>{HEALTH_LABEL[health.state] || health.state}</strong>
                        <small>{health.summary}</small>
                    </div>
                    <div className="platform-health-checks">
                        {health.checks.map((check) => {
                            const tone = check.ok ? 'ok' : (check.warning ? 'warning' : 'fail');
                            const Icon = check.ok ? CheckCircle2 : (check.warning ? AlertTriangle : XCircle);
                            return (
                                <div className={`health-check ${tone}`} key={check.label}>
                                    <Icon size={15} />
                                    <span>
                                        <strong>{check.label}</strong>
                                        <small>{check.detail}</small>
                                    </span>
                                </div>
                            );
                        })}
                    </div>
                </section>
            </div>

            <section className="panel recent-panel">
                <div className="panel-head">
                    <div>
                        <h2>{tu("Recent activity across companies")}</h2>
                        <p>{tu("Latest package records platform-wide")}</p>
                    </div>
                </div>
                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr>
                                <th>{tu("Company")}</th>
                                <th>{tu("Package")}</th>
                                <th>{tu("Importer")}</th>
                                <th>{tu("Description")}</th>
                                <th>{tu("Status")}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {recentPackages.map((pkg) => (
                                <tr key={pkg.id}>
                                    <td><strong>{pkg.company?.name}</strong></td>
                                    <td>
                                        <div className="primary-cell">
                                            <strong>{pkg.courier_tracking_number || pkg.internal_package_id}</strong>
                                            <span>{pkg.courier_tracking_number ? pkg.internal_package_id : tu("No tracking number yet")}</span>
                                        </div>
                                    </td>
                                    <td>{pkg.customer?.name || tu("Unidentified")}</td>
                                    <td>{pkg.description || '—'}</td>
                                    <td><PackageStatusBadge status={pkg.current_status} /></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {!recentPackages.length && (
                        <div className="empty-state">
                            <Package size={30} />
                            <h3>{tu("No platform activity yet")}</h3>
                            <p>{tu("Company package records will appear here.")}</p>
                        </div>
                    )}
                </div>
            </section>

            <section className="panel recent-panel">
                <div className="panel-head">
                    <div>
                        <h2>{tu("Control panel activity")}</h2>
                        <p>{tu("Who changed what, most recent first")}</p>
                    </div>
                    <Link className="text-button" href={route('owner.activity.index')}><History size={13} />{' '}{tu("Full log")}</Link>
                </div>
                {recentActivity.map((entry) => (
                    <div className="activity-row" key={entry.id}>
                        <Avatar name={entry.user?.name || 'System'} tone="amber" />
                        <span>
                            <strong>{entry.action.replaceAll(/[._]/g, ' ')}</strong>
                            <span>{entry.description || '—'}{entry.user ? ` — ${entry.user.name}` : ''}</span>
                        </span>
                        <time>{entry.created_at ? new Date(entry.created_at).toLocaleString() : ''}</time>
                    </div>
                ))}
                {!recentActivity.length && (
                    <div className="empty-state">
                        <History size={28} />
                        <p>{tu("Changes you make in the control panel will be listed here.")}</p>
                    </div>
                )}
            </section>
        </OwnerLayout>
    );
}

