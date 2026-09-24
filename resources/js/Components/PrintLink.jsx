import { Printer } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

/**
 * Opens a printable document — a bill, a receipt, a load manifest or carton
 * labels — in a new tab.
 *
 * A plain link rather than a button on purpose: the document is its own page
 * with its own print styles, staff can keep it open beside the shipment they
 * are working on, and the browser's print dialog turns it into a PDF. Nothing
 * is generated on the server, so printing never blocks the app.
 */
export default function PrintLink({ href, children, icon: Icon = Printer, className = '' }) {
    return (
        <a className={`btn btn-secondary ${className}`} href={href} target="_blank" rel="noopener noreferrer">
            <Icon size={17} /> {children || tu('Print')}
        </a>
    );
}
