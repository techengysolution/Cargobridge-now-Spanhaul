import { Check, Search, UserCheck, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { tu } from '@/Hooks/useI18n';

/**
 * Importer picker — type a name, get the importer.
 *
 * Replaces the plain <select> that stood wherever a package had to be attached
 * to an importer. A select is the wrong control for this job: the desk is
 * holding a carton, the importer's name is usually written on it, and a long
 * alphabetical dropdown on a phone is unusable at the rack. Typing filters on
 * everything that can appear on a carton or a label — the importer's name, their
 * customer code, their phone number and their shipping mark — and the keyboard
 * works (↑ ↓ to move, ⏎ to choose, Esc to close) because on a desktop this is
 * faster than the mouse.
 *
 * The list is client-side on purpose: a company's importers arrive with the page
 * (they are already in the payload for these screens) and filtering a few hundred
 * rows locally is instant, where a request per keystroke would be unusable on the
 * warehouse wifi.
 *
 * @param {object[]} importers  {id, name, customer_code, phone, shipping_mark}
 * @param {string}   value      the chosen importer's id, '' for none
 */
export default function ImporterPicker({
    importers = [],
    value = '',
    onChange,
    placeholder,
    emptyHint,
    autoFocus = false,
    id = 'importer-picker',
}) {
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    /* -1 means "the list is open but nothing is highlighted yet". Starting at 0
       was wrong: the first ↓ then moved to the *second* row, so ↓ ↓ ⏎ picked the
       first importer instead of the second — found by the keyboard test. */
    const [active, setActive] = useState(-1);
    const boxRef = useRef(null);
    const listRef = useRef(null);
    const inputRef = useRef(null);

    const chosen = useMemo(
        () => importers.find(i => String(i.id) === String(value)) || null,
        [importers, value],
    );

    const matches = useMemo(() => {
        const needle = query.trim().toLowerCase();
        const rows = needle
            ? importers.filter(i => [i.name, i.customer_code, i.phone, i.shipping_mark]
                .some(v => (v || '').toString().toLowerCase().includes(needle)))
            : importers;

        return rows.slice(0, 30);
    }, [query, importers]);

    // A click anywhere else closes the list, like any type-ahead.
    useEffect(() => {
        if (!open) return undefined;
        const away = event => {
            if (boxRef.current && !boxRef.current.contains(event.target)) setOpen(false);
        };
        document.addEventListener('mousedown', away);
        document.addEventListener('touchstart', away);

        return () => {
            document.removeEventListener('mousedown', away);
            document.removeEventListener('touchstart', away);
        };
    }, [open]);

    useEffect(() => { setActive(-1); }, [query]);

    const choose = importer => {
        onChange?.(String(importer.id));
        setQuery('');
        setOpen(false);
    };

    const onKeyDown = event => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            setOpen(true);
            setActive(current => {
                const next = event.key === 'ArrowDown' ? current + 1 : current - 1;
                if (next < 0) return matches.length - 1;
                if (next >= matches.length) return 0;

                return next;
            });

            return;
        }
        if (event.key === 'Enter' && open && matches.length > 0) {
            event.preventDefault();
            // Nothing highlighted: the first match is what they meant.
            choose(matches[active >= 0 ? active : 0]);

            return;
        }
        if (event.key === 'Escape') setOpen(false);
    };

    // Keep the highlighted row in view when the keyboard moves past the fold.
    useEffect(() => {
        const row = listRef.current?.querySelector('[data-active="true"]');
        row?.scrollIntoView({ block: 'nearest' });
    }, [active, open]);

    if (chosen) {
        return (
            <div className="importer-chosen">
                <span className="importer-chosen-icon"><UserCheck size={16} /></span>
                <span className="importer-chosen-body">
                    <strong>{chosen.name}</strong>
                    <small>
                        {[chosen.customer_code, chosen.shipping_mark, chosen.phone].filter(Boolean).join(' · ')}
                    </small>
                </span>
                <button
                    type="button"
                    className="text-button"
                    onClick={() => { onChange?.(''); setQuery(''); inputRef.current?.focus(); }}
                >
                    {tu('Change')}
                </button>
            </div>
        );
    }

    return (
        <div className="importer-picker" ref={boxRef}>
            <div className="importer-picker-input">
                <Search size={16} />
                <input
                    id={id}
                    ref={inputRef}
                    type="text"
                    autoFocus={autoFocus}
                    autoComplete="off"
                    role="combobox"
                    aria-expanded={open}
                    aria-controls={`${id}-list`}
                    aria-autocomplete="list"
                    value={query}
                    onChange={event => { setQuery(event.target.value); setOpen(true); }}
                    onFocus={() => setOpen(true)}
                    onKeyDown={onKeyDown}
                    placeholder={placeholder || tu('Type a name, code, phone or shipping mark')}
                />
                {query !== '' && (
                    <button type="button" aria-label={tu('Clear')} onClick={() => { setQuery(''); inputRef.current?.focus(); }}>
                        <X size={15} />
                    </button>
                )}
            </div>

            {open && (
                <div className="importer-picker-list" id={`${id}-list`} role="listbox" ref={listRef}>
                    {matches.length === 0 && (
                        <div className="importer-picker-empty">
                            {emptyHint || tu('No importer matches that. Check the spelling, or register the importer first.')}
                        </div>
                    )}
                    {matches.map((importer, index) => (
                        <button
                            key={importer.id}
                            type="button"
                            role="option"
                            aria-selected={index === active}
                            data-active={index === active}
                            className={index === active ? 'active' : ''}
                            onMouseEnter={() => setActive(index)}
                            onClick={() => choose(importer)}
                        >
                            <span className="importer-option-body">
                                <strong>{importer.name}</strong>
                                <small>
                                    {[importer.customer_code, importer.shipping_mark, importer.phone].filter(Boolean).join(' · ')}
                                </small>
                            </span>
                            {index === active && <Check size={15} />}
                        </button>
                    ))}
                </div>
            )}
        </div>
    );
}
