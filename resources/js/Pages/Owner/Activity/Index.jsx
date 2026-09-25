import OwnerLayout from '@/Layouts/OwnerLayout';
import { Head, Link, router } from '@inertiajs/react';
import { Download, History } from 'lucide-react';
import Pagination from '@/Components/Pagination';
import { Avatar, PageHeading } from '@/Components/ProductUI';
import { tu } from '@/Hooks/useI18n';

const ACTION_LABEL = {
    'company.created': 'Company created',
    'company.updated': 'Company details changed',
    'company.activated': 'Company activated',
    'company.suspended': 'Company suspended',
    'staff.created': 'Staff account created',
    'staff.enabled': 'Staff account enabled',
    'staff.disabled': 'Staff account disabled',
    'staff.password_reset': 'Password reset',
    'support.previewed_staff': 'Previewed a staff interface',
    'support.previewed_customer': 'Previewed a customer portal',
    'billing.subscription_saved': 'Subscription saved',
    'billing.payment_recorded': 'Payment recorded',
    'billing.payment_voided': 'Payment voided',
    'billing.payment_restored': 'Payment restored',
    'sales_enquiry.updated': 'Sales enquiry updated',
    'whatsapp.credentials_updated': 'WhatsApp credentials updated',
    'whatsapp.readiness_updated': 'WhatsApp readiness updated',
    'whatsapp.live_activated': 'WhatsApp live activated',
    'whatsapp.launch_test_accepted': 'WhatsApp launch test accepted',
};

/**
 * Control-panel audit trail.
 *
 * Preview-as-customer and password resets are powerful support tools, so they
 * are recorded here with who did it and when.
 */
export default function Index({ entries, filters, actions, companies }) {
    const applyFilter = (key, value) => {
        router.get(route('owner.activity.index'), {
            action: filters.action || undefined,
            company: filters.company || undefined,
            [key]: value || undefined,
        }, { preserveState: true, preserveScroll: true });
    };

    const exportUrl = route('owner.activity.export', { action: filters.action || undefined, company: filters.company || undefined });

    return (
        <OwnerLayout>
            <Head title={tu("Activity log")} />
            <PageHeading
                eyebrow={tu("Platform-wide")}
                title={tu("Activity log")}
                description={tu("Every change made in the control panel, with who made it and when. Export for compliance.")}
                actions={<a className="btn btn-secondary" href={exportUrl}><Download size={16} />{' '}{tu("Export CSV")}</a>}
            />

            <div className="panel list-panel">
                <div className="filter-bar">
                    <select value={filters.action || ''} onChange={(event) => applyFilter('action', event.target.value)} aria-label={tu("Filter by action")}>
                        <option value="">{tu("All actions")}</option>
                        {actions.map((action) => (
                            <option key={action} value={action}>{ACTION_LABEL[action] || action.replaceAll(/[._]/g, ' ')}</option>
                        ))}
                    </select>

                    <select value={filters.company || ''} onChange={(event) => applyFilter('company', event.target.value)} aria-label={tu("Filter by company")}>
                        <option value="">{tu("All companies")}</option>
                        {companies.map((company) => (
                            <option key={company.id} value={company.id}>{company.name}</option>
                        ))}
                    </select>

                    {(filters.action || filters.company) && (
                        <button type="button" className="filter-chip" onClick={() => router.get(route('owner.activity.index'))}>{tu("Clear filters")}</button>
                    )}
                    <a className="btn btn-tiny btn-secondary" href={exportUrl} style={{ marginLeft: 'auto' }}><Download size={13} />{' '}{tu("CSV (5k latest)")}</a>
                </div>

                {entries.data.map((entry) => (
                    <div className="activity-row" key={entry.id}>
                        <Avatar name={entry.user?.name || 'System'} tone="amber" />
                        <span>
                            <strong>{ACTION_LABEL[entry.action] || entry.action.replaceAll(/[._]/g, ' ')}</strong>
                            <span>
                                {entry.description || '—'}
                                {entry.user ? ` — ${entry.user.name}` : ''}
                            </span>
                        </span>
                        {entry.company && (
                            <Link className="text-button" href={route('owner.companies.show', entry.company.id)}>
                                {entry.company.name}
                            </Link>
                        )}
                        <time>{entry.created_at ? new Date(entry.created_at).toLocaleString() : ''}</time>
                    </div>
                ))}

                {!entries.data.length && (
                    <div className="empty-state">
                        <History size={30} />
                        <h3>{tu("No recorded activity")}</h3>
                        <p>{tu("Changes made in the control panel will appear here.")}</p>
                    </div>
                )}

                <Pagination paginator={entries} />
            </div>
        </OwnerLayout>
    );
}

