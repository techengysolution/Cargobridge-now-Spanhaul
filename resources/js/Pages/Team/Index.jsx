import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, MoreVertical, Power, ShieldCheck, UserPlus, Users, X } from 'lucide-react';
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
    const [menuId, setMenuId] = useState(null);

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

            <style>{`
                .team-grid { display: grid; grid-template-columns: minmax(0,1fr); gap: 12px; padding: 12px; }
                .team-tile { position: relative; display: flex; flex-direction: column; gap: 8px; min-width: 0; padding: 12px 14px; border: 1px solid #E4DDD1; border-radius: 16px; background: #fff; }
                .team-tile.row-muted { opacity: .65; }
                .team-tile-top { display: flex; align-items: center; gap: 8px; min-width: 0; }
                .team-name { flex: 1 1 0; min-width: 0; font-size: 16px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
                .team-status { flex: 0 0 auto; font-size: 12.5px; }
                .team-menu-btn { flex: 0 0 34px; width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid #DCD4C6; border-radius: 8px; background: #fff; color: #16212A; }
                .team-menu { position: absolute; right: 12px; top: 46px; z-index: 30; min-width: 190px; padding: 6px; background: #fff; border: 1px solid #DCD4C6; border-radius: 10px; box-shadow: 0 10px 24px rgba(0,0,0,.12); display: flex; flex-direction: column; gap: 2px; }
                .team-menu button { display: flex; align-items: center; gap: 8px; padding: 10px; border: 0; background: transparent; border-radius: 8px; font-size: 14px; color: #16212A; text-align: left; }
                .team-menu button:hover { background: #F4F1EA; }
                .team-menu button.danger { color: #B42318; }
                .team-mid { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
                .team-email { color: #3E464E; font-size: 13.5px; overflow-wrap: anywhere; }
                .team-hint { color: #6F767D; font-size: 12.5px; line-height: 1.35; }
                @media (min-width: 681px) { .team-grid { grid-template-columns: repeat(2, minmax(0,1fr)); } }
                @media (min-width: 1024px) { .team-grid { grid-template-columns: repeat(3, minmax(0,1fr)); } }
                @media (min-width: 1440px) { .team-grid { grid-template-columns: repeat(4, minmax(0,1fr)); } }
            `}</style>

            <div className="customer-stats">
                <div><strong>{team.filter(u => u.is_active).length}</strong><span>{tu("Active staff")}</span></div>
                <div><strong>{team.length}</strong><span>{tu("Total accounts")}</span></div>
                <div><strong>{staffLimit}</strong><span>{tu("Staff limit on your plan")}</span></div>
            </div>

            <div className="panel list-panel">
                <div className="list-tabs simple-tools">
                    <div><h2>{tu("Staff accounts")}</h2><p>{tu("Each person signs in with their own email and password.")}</p></div>
                </div>
                <div className="team-grid">
                    {team.map(user => (
                        <div key={user.id} className={`team-tile${user.is_active ? '' : ' row-muted'}`}>
                            <div className="team-tile-top">
                                <strong className="team-name">{user.name}{user.id === ownId ? tu("(you)") : ''}</strong>
                                <span className="active-customer team-status"><i />{user.is_active ? tu("Active") : tu("Suspended")}</span>
                                {user.id !== ownId && (
                                    <button type="button" className="team-menu-btn" aria-label={tu("Staff actions")} aria-expanded={menuId === user.id} onClick={() => setMenuId(menuId === user.id ? null : user.id)}>
                                        <MoreVertical size={16} />
                                    </button>
                                )}
                                {menuId === user.id && (
                                    <div className="team-menu" onClick={() => setMenuId(null)}>
                                        <button type="button" onClick={() => setResetFor(user)}><KeyRound size={14} />{tu("Reset password")}</button>
                                        <button type="button" className={user.is_active ? 'danger' : ''} onClick={() => (!user.is_active || window.confirm(tu("Suspend :user_name? They will be unable to sign in until reactivated.", { user_name: user.name }))) && router.post(route('team.toggle', user.id))}><Power size={14} />{user.is_active ? tu("Suspend") : tu("Reactivate")}</button>
                                    </div>
                                )}
                            </div>
                            <div className="team-mid">
                                <span className="team-email">{user.email}</span>
                                <select
                                    className="role-select"
                                    value={user.role}
                                    disabled={user.id === ownId}
                                    aria-label={tu("Role")}
                                    onChange={event => router.put(route('team.update', user.id), { role: event.target.value })}
                                >
                                    {Object.entries(ROLE_LABEL).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                </select>
                            </div>
                            <small className="team-hint">{ROLE_HINT[user.role]}</small>
                        </div>
                    ))}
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
