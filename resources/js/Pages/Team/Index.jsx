import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, Power, ShieldCheck, UserPlus, Users, X } from 'lucide-react';
import { Avatar, PageHeading, PrimaryButton } from '@/Components/ProductUI';
import FormField from '@/Components/FormField';
import PasswordInput from '@/Components/PasswordInput';
import { useState } from 'react';
import { tu } from '@/Hooks/useI18n';

const ROLE_LABEL = {
    company_admin: 'Company admin',
    china_warehouse: 'China warehouse',
    ghana_operations: 'Ghana operations',
    clearing_agent: 'Clearing agent (outside the company)',
};

const ROLE_HINT = {
    company_admin: 'Full company control: customers, team, settings, notifications, and the customs stages at the port.',
    china_warehouse: 'Receives cargo in China, records weight and photos, builds shipments.',
    ghana_operations: 'Handles arrivals, customs and ready-for-collection in Ghana.',
    clearing_agent: 'A third party who clears cargo at the port. Signs in to the customs worklist only, and only sees the consignments the office assigns to them — no packages, no importers, no money, nobody else\u2019s cargo.',
};

export default function Team({ team, staffLimit, ownId }) {
    const [open, setOpen] = useState(false);
    const [resetFor, setResetFor] = useState(null);

    const form = useForm({ name: '', email: '', phone: '', role: 'ghana_operations', password: '' });

    const submit = event => {
        event.preventDefault();
        form.post(route('team.store'), { onSuccess: () => { setOpen(false); form.reset(); } });
    };

    return (
        <OperationsLayout>
            <Head title={tu("Team & staff")} />
            <PageHeading
                eyebrow={tu("Your people")}
                title={tu("Team & staff")}
                description={tu("Give each colleague their own login and control what they can do.")}
                actions={<PrimaryButton icon={UserPlus} onClick={() => setOpen(true)}>{tu("Add staff")}</PrimaryButton>}
            />

            <div className="customer-stats">
                <div><strong>{team.filter(u => u.is_active).length}</strong><span>{tu("Active staff")}</span></div>
                <div><strong>{team.length}</strong><span>{tu("Total accounts")}</span></div>
                <div><strong>{staffLimit}</strong><span>{tu("Staff limit on your plan")}</span></div>
            </div>

            <div className="panel list-panel">
                <div className="list-tabs simple-tools">
                    <div><h2>{tu("Staff accounts")}</h2><p>{tu("Each person signs in with their own email and password.")}</p></div>
                </div>
                <div className="table-wrap">
                    <table className="data-table customer-table">
                        <thead><tr><th>{tu("Staff member")}</th><th>{tu("Role")}</th><th>{tu("What they can do")}</th><th>{tu("Status")}</th><th /></tr></thead>
                        <tbody>
                            {team.map(user => (
                                <tr key={user.id} className={user.is_active ? '' : 'row-muted'}>
                                    <td>
                                        <div className="person-cell">
                                            <Avatar name={user.name} tone="blue" size="sm" />
                                            <span><strong>{user.name}{user.id === ownId ? tu("(you)") : ''}</strong><small>{user.email}</small></span>
                                        </div>
                                    </td>
                                    <td>
                                        <select
                                            className="role-select"
                                            value={user.role}
                                            disabled={user.id === ownId}
                                            onChange={event => router.put(route('team.update', user.id), { role: event.target.value })}
                                        >
                                            {Object.entries(ROLE_LABEL).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                        </select>
                                    </td>
                                    <td className="muted-cell">{ROLE_HINT[user.role]}</td>
                                    <td><span className="active-customer"><i />{user.is_active ? tu("Active") : tu("Suspended")}</span></td>
                                    <td>
                                        {user.id !== ownId && (<>
                                            <button type="button" className="btn btn-secondary btn-tiny" onClick={() => setResetFor(user)}><KeyRound size={14} />{tu("Reset password")}</button>
                                            <button type="button" className={`btn btn-secondary btn-tiny ${user.is_active ? 'danger-ghost' : ''}`} onClick={() => (!user.is_active || window.confirm(tu("Suspend :user_name? They will be unable to sign in until reactivated.", { user_name: user.name }))) && router.post(route('team.toggle', user.id))}>
                                                <Power size={14} /> {user.is_active ? tu("Suspend") : tu("Reactivate")}
                                            </button>
                                        </>)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            {resetFor && <ResetModal user={resetFor} onClose={() => setResetFor(null)} />}

            {open && (
                <div className="modal-layer">
                    <div className="modal-scrim" onClick={() => setOpen(false)} />
                    <form className="modal" onSubmit={submit}>
                        <div className="modal-head">
                            <div>
                                <span className="eyebrow">{tu("Staff account")}</span>
                                <h2>{tu("Add staff")}</h2>
                                <p>{tu("They use this email and temporary password to sign in to the staff portal.")}</p>
                            </div>
                            <button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={() => setOpen(false)}><X size={20} /></button>
                        </div>
                        <div className="modal-body">
                            <div className="form-grid">
                                <FormField label={tu("Full name")} required error={form.errors.name}><input value={form.data.name} onChange={event => form.setData('name', event.target.value)} /></FormField>
                                <FormField label={tu("Email (their login)")} required error={form.errors.email}><input type="email" value={form.data.email} onChange={event => form.setData('email', event.target.value)} /></FormField>
                                <FormField label={tu("Phone")} error={form.errors.phone}><input value={form.data.phone} onChange={event => form.setData('phone', event.target.value)} /></FormField>
                                <FormField label={tu("Temporary password (min 8)")} required error={form.errors.password}><PasswordInput minLength={8} autoComplete="new-password" value={form.data.password} onChange={event => form.setData('password', event.target.value)} /></FormField>
                                <FormField label={tu("Role")} required error={form.errors.role} className="span-2">
                                    <select value={form.data.role} onChange={event => form.setData('role', event.target.value)}>
                                        {Object.entries(ROLE_LABEL).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                    </select>
                                </FormField>
                            </div>
                            <div className="assign-suggestion"><ShieldCheck size={16} /><span>{ROLE_HINT[form.data.role]}</span></div>
                        </div>
                        <div className="modal-footer">
                            <button type="button" className="btn btn-secondary" onClick={() => setOpen(false)}>{tu("Cancel")}</button>
                            <PrimaryButton type="submit" icon={UserPlus}>{tu("Create account")}</PrimaryButton>
                        </div>
                    </form>
                </div>
            )}
        </OperationsLayout>
    );
}


function ResetModal({ user, onClose }) {
    const form = useForm({ password: '' });
    const submit = e => { e.preventDefault(); form.post(route('team.reset', user.id), { onSuccess: onClose }); };
    return (
        <div className="modal-layer">
            <div className="modal-scrim" onClick={onClose} />
            <form className="modal" onSubmit={submit}>
                <div className="modal-head"><div><span className="eyebrow">{user.email}</span><h2>{tu("Reset password")}</h2><p>{tu("Set a new password for")}{' '}{user.name}{tu(". Share it with them securely — it is stored hashed and can't be revealed later.")}</p></div><button type="button" className="icon-btn" aria-label={tu("Close dialog")} onClick={onClose}><X size={20} /></button></div>
                <div className="modal-body">
                    <FormField label={tu("New password (min 8)")} required error={form.errors.password}>
                        <PasswordInput minLength={8} autoComplete="new-password" value={form.data.password} onChange={e => form.setData('password', e.target.value)} autoFocus />
                    </FormField>
                </div>
                <div className="modal-footer"><button type="button" className="btn btn-secondary" onClick={onClose}>{tu("Cancel")}</button><button type="submit" className="btn btn-primary" disabled={form.processing}>{tu("Set password")}</button></div>
            </form>
        </div>
    );
}
