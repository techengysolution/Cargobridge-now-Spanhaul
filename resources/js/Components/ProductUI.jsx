import { SpanhaulHorizontalLockup, SpanhaulSidebarLockup } from '@/Components/SpanhaulLogo';
import { AlertTriangle, ArrowRight, CheckCircle2, Plane, Ship, X } from 'lucide-react';

export function Logo({ dark = true }) {
    return <div className={`brand ${dark ? 'brand-on-dark' : 'brand-on-light'}`}>
        {dark
            ? <SpanhaulSidebarLockup height={34} />
            : <SpanhaulHorizontalLockup height={30} dark={false} />}
        <div className="brand-name"><small>China · Ghana</small></div>
    </div>;
}

export function Avatar({ name = '?', tone = 'blue', size = 'md' }) {
    const initials = name === 'Unidentified' ? '?' : name.split(' ').slice(0, 2).map(word => word[0]).join('').toUpperCase();
    return <span className={`avatar avatar-${tone} avatar-${size}`}>{initials}</span>;
}

export function humanStatus(status = '') {
    return status.replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase())
        .replace('Received Verified China', 'Received & Verified')
        .replace('Package Expected', 'Package Expected');
}

export function StatusBadge({ status }) {
    const normalized = status.toLowerCase();
    let type = 'neutral';
    if (['verified', 'ready', 'delivered', 'opened', 'read', 'collected', 'released', 'active', 'healthy', 'passed', 'paid'].some(v => normalized.includes(v))) type = 'success';
    if (['transit', 'assigned', 'customs', 'departed', 'arrived', 'sent'].some(v => normalized.includes(v))) type = 'info';
    if (['loading', 'expected', 'awaiting', 'open_for', 'scheduled', 'queued', 'required', 'unpaid', 'part_paid', 'pending', 'ready_to_send', 'part_refunded'].some(v => normalized.includes(v))) type = 'warning';
    if (['discrepancy', 'failed', 'damaged', 'unidentified', 'prohibited', 'suspended', 'disabled', 'attention', 'overdue', 'abandoned', 'reversed'].some(v => normalized.includes(v))) type = 'danger';
    return <span className={`status status-${type}`}><span className="status-dot"/>{humanStatus(status)}</span>;
}

export function MethodBadge({ method }) {
    if (method === 'air') return <span className="method"><Plane size={14}/> Air</span>;
    if (method === 'sea') return <span className="method"><Ship size={14}/> Sea</span>;
    return <span className="method method-muted">—</span>;
}

export function PageHeading({ eyebrow, title, description, actions }) {
    return <div className="page-heading"><div><span className="eyebrow">{eyebrow}</span><h1>{title}</h1><p>{description}</p></div>{actions && <div className="page-actions">{actions}</div>}</div>;
}

export function PrimaryButton({ children, icon: Icon, type = 'button', onClick, className = '', disabled = false }) {
    return <button type={type} onClick={onClick} disabled={disabled} className={`btn btn-primary ${className}`}>{Icon && <Icon size={17}/>} {children}</button>;
}

export function SecondaryButton({ children, icon: Icon, type = 'button', onClick, className = '', disabled = false }) {
    return <button type={type} onClick={onClick} disabled={disabled} className={`btn btn-secondary ${className}`}>{Icon && <Icon size={17}/>} {children}</button>;
}

export function FlashToast({ message, tone = 'success', onClose }) {
    if (!message) return null;
    const Icon = tone === 'error' ? AlertTriangle : CheckCircle2;
    return <div className={`toast ${tone === 'error' ? 'toast-error' : ''}`}><span><Icon size={19}/></span><div><strong>{tone === 'error' ? 'That did not work' : 'Action completed'}</strong><p>{message}</p></div><button onClick={onClose}><X size={17}/></button></div>;
}
