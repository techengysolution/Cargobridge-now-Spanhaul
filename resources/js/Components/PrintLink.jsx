import { Printer } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

/**
 * Opens a printable document — a bill, a receipt, a load manifest or carton
 * labels — in a new tab.
 *
 * A plain link rather than a button on purpose: the document is its own page
 * with its own print styles, staff can keep it open beside the shipment they
 * are working on, and the browser's print dialog turns it into a PDF.
 *
 * The PDF half is `PdfLink` beside it. This one never touches the server's
 * PDF engine, so printing cannot queue behind an invoice being generated.
 */
export default function PrintLink({ href, children, icon: Icon = Printer, className = '' }) {
    return (
        <a className={`btn btn-secondary ${className}`} href={href} target="_blank" rel="noopener noreferrer">
            <Icon size={17} /> {children || tu('Print')}
        </a>
    );
}
