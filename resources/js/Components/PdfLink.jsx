import { FileDown } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

/**
 * Downloads a document as a PDF.
 *
 * The owner asked for both halves on 28 September 2026: printable from the
 * office printer, and a file he can send on WhatsApp. This is the file half —
 * a plain link, like PrintLink, so the phone's own viewer opens it and the
 * share sheet is one tap away. Nothing is generated in the browser: the server
 * has the font and the figures, and the importer's phone should not have to.
 */
export default function PdfLink({ href, children, className = '' }) {
    return (
        <a className={`btn btn-secondary ${className}`} href={href} rel="noopener noreferrer">
            <FileDown size={17} /> {children || tu('Download PDF')}
        </a>
    );
}
