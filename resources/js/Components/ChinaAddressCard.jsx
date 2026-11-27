import { ClipboardPaste, Copy, Info, MapPin, Plane, Ship } from 'lucide-react';
import { cloneElement, useId, useState } from 'react';
import { tu } from '@/Hooks/useI18n';

/**
 * Parse a copied China warehouse text block into uniform structured fields:
 *   { region, address, receiver, contact, zip }
 */
export function parseChinaAddressText(rawText) {
    const raw = String(rawText || '').trim();
    if (!raw) return {};

    // Split inline labeled fields (e.g. "收货人：张三 手机：138... 地址：...") onto separate lines.
    const normalized = raw
        .replace(/\s+(?=(?:所在地区|地区|省市区|详细地址(?:与门牌号)?|仓库地址|收货地址|地址|收货人(?:名字|姓名)?|联系人|姓名|仓管|手机(?:号|号码)?|联系电话|电话|联系方式|邮编|邮政编码|region|detailed\s*address|address|receiver(?:\s*name)?|phone|tel|contact|zip(?:\s*code)?|postal\s*code)\s*[:：])/gi, '\n');

    const result = {};
    const lines = normalized.split(/\r?\n/).map(line => line.trim()).filter(Boolean);

    // 1. Labeled key/value extraction (supports both Chinese and English labels).
    const labelMap = [
        ['region', /^(?:所在地区|地区|省市区|region)\s*[:：]\s*(.+)$/i],
        ['address', /^(?:详细地址(?:与门牌号)?|仓库地址|收货地址|地址|detailed\s*address|address)\s*[:：]\s*(.+)$/i],
        ['receiver', /^(?:收货人(?:名字|姓名)?|联系人|姓名|仓管|receiver(?:\s*name)?|name)\s*[:：]\s*(.+)$/i],
        ['contact', /^(?:手机(?:号|号码)?|联系电话|电话|联系方式|phone|tel|contact)\s*[:：]\s*(.+)$/i],
        ['zip', /^(?:邮编|邮政编码|zip(?:\s*code)?|postal\s*code)\s*[:：]\s*(.+)$/i],
    ];

    const unmatchedLines = [];
    for (const line of lines) {
        let matched = false;
        for (const [key, pattern] of labelMap) {
            const m = line.match(pattern);
            if (m && m[1]) {
                result[key] = m[1].trim();
                matched = true;
                break;
            }
        }
        if (!matched) unmatchedLines.push(line);
    }

    // If a single line matched only `address` (e.g. "仓库地址：广东省佛山市... 15119795902 邱生 528200"),
    // unpack the remaining region, phone, receiver, and zip code from it automatically.
    if (Object.keys(result).length === 1 && result.address && unmatchedLines.length === 0) {
        unmatchedLines.push(result.address);
        delete result.address;
    }

    let working = unmatchedLines.join(' ').replace(/\s+/g, ' ').trim();

    // 2. Extract China phone number (+86 / 11-digit mobile / landline) if not explicitly labeled.
    if (!result.contact && working) {
        const phoneMatch = working.match(/(?:\+?86[\s-]?)?1[3-9]\d[\s-]?\d{4}[\s-]?\d{4}/)
            || working.match(/\+86[\s-]?\d[\d\s-]{6,14}\d/)
            || working.match(/(?:0\d{2,3}[\s-]?)?\d{7,8}/);
        if (phoneMatch) {
            result.contact = phoneMatch[0].trim();
            working = working.replace(phoneMatch[0], ' ').replace(/\s+/g, ' ').trim();
        }
    }

    // 3. Extract 6-digit Chinese postal code if not explicitly labeled.
    if (!result.zip && working) {
        const zipMatch = working.match(/(?:^|[\s,，])(\d{6})(?:$|[\s,，])/);
        if (zipMatch) {
            result.zip = zipMatch[1];
            working = working.replace(zipMatch[0], ' ').replace(/\s+/g, ' ').trim();
        }
    }

    // 4. Extract leading or trailing Chinese receiver name if unlabeled (e.g. "邱生", "张先生", "联系人 张三").
    if (!result.receiver && working) {
        const leadMatch = working.match(/^(?:仓管|收货人|联系人)?\s*([\u4e00-\u9fff]{1,4}(?:先生|女士|小姐|生|姐|哥|总)|[\u4e00-\u9fff]{2,3})(?:[，,\s]+|$)/);
        if (leadMatch && !/(?:省|市|区|县|镇|村|路|街|道|号|园|厦|楼|室|仓|港|湾|栋|层)$/.test(leadMatch[1])) {
            result.receiver = leadMatch[1].trim();
            working = working.slice(leadMatch[0].length).replace(/^[，,\s]+/, '').trim();
        }
    }
    if (!result.receiver && working) {
        const recMatch = working.match(/(?:仓管|收货人|联系人)?\s*([\u4e00-\u9fff]{1,4}(?:先生|女士|小姐|生|姐|哥|总)|[\u4e00-\u9fff]{2,3})\s*$/);
        if (recMatch && !/(?:路|街|道|号|区|市|省|村|镇|园|厦|楼|室|仓|港|湾|栋|层)$/.test(recMatch[1])) {
            result.receiver = recMatch[1].trim();
            working = working.slice(0, recMatch.index).replace(/[，,\s]+$/, '').trim();
        }
    }

    // Clean filler Chinese courier notes like "如有不懂之处请致电仓管".
    working = working.replace(/(?:如有[^，。\s]*请致电|请致电|仓管|收货人|电话|手机|地址)\s*[:：]?/g, ' ').replace(/^[，,\s]+|[，,\s]+$/g, '').replace(/\s+/g, ' ').trim();

    // 5. Split Chinese Province / City / District / Street prefix into `region`.
    if (!result.region && working) {
        const regionMatch = working.match(
            /^((?:[\u4e00-\u9fff]{2,6}?(?:省|自治区)|北京|上海|天津|重庆|北京市|上海市|天津市|重庆市)\s*(?:[\u4e00-\u9fff]{2,8}?(?:市|州|盟|地区))?\s*(?:[\u4e00-\u9fff]{1,8}?(?:区|县|市|旗))?\s*(?:[\u4e00-\u9fff]{1,8}?(?:街道|镇|乡))?)/
        );
        if (regionMatch && regionMatch[1]) {
            result.region = regionMatch[1].trim();
            working = working.slice(regionMatch[0].length).replace(/^[，,\s]+/, '').trim();
        }
    }

    if (!result.address && working) {
        result.address = working;
    }

    return result;
}

export function buildPreviewAddressFields({
    prefix = 'WH',
    region = '',
    address = '',
    receiver = '',
    contact = '',
    zip = '',
}) {
    const cleanPrefix = (prefix || 'WH').toUpperCase();
    const sampleMark = `${cleanPrefix}(AMA-ACCRA-001)`;
    const cleanRegion = (region || '').trim();
    const cleanAddress = (address || '').trim();
    const cleanReceiver = (receiver || '').trim();
    const cleanContact = (contact || '').trim();
    const cleanZip = (zip || '').trim();

    const receiverWithMark = cleanReceiver ? `${cleanReceiver} (${sampleMark})` : sampleMark;
    const addressWithMark = cleanAddress ? `${cleanAddress} (${sampleMark})` : '';
    const structured = Boolean(cleanReceiver || cleanRegion || cleanZip);

    const block = !structured
        ? [
            `Mark: ${sampleMark}`,
            cleanContact ? `Contact: ${cleanContact}` : tu('Contact: Add the China warehouse phone number'),
            cleanAddress ? `Address: ${cleanAddress}` : tu('Address: Add the physical China warehouse address'),
            '',
            sampleMark,
        ].join('\n')
        : [
            cleanRegion ? `Region: ${cleanRegion}` : null,
            `Address: ${addressWithMark || tu('Add the detailed warehouse address')}`,
            `Receiver: ${receiverWithMark}`,
            `Phone: ${cleanContact || tu('Add the China warehouse phone number')}`,
            cleanZip ? `Zip Code: ${cleanZip}` : null,
        ].filter(Boolean).join('\n');

    return {
        sampleMark,
        region: cleanRegion,
        address: cleanAddress,
        addressWithMark: addressWithMark || `${tu('Detailed warehouse address')} (${sampleMark})`,
        receiver: cleanReceiver,
        receiverWithMark,
        contact: cleanContact,
        zip: cleanZip,
        structured,
        block,
    };
}

function AddressTip({ text }) {
    const [open, setOpen] = useState(false);
    return (
        <span style={{ position: 'relative', display: 'inline-flex' }}>
            <button
                type="button"
                aria-label={tu('More information')}
                aria-expanded={open}
                onClick={() => setOpen(v => !v)}
                onMouseEnter={() => setOpen(true)}
                onMouseLeave={() => setOpen(false)}
                onFocus={() => setOpen(true)}
                onBlur={() => setOpen(false)}
                style={{ border: 0, background: 'none', padding: 0, cursor: 'help', color: '#6F767D', display: 'inline-flex' }}
            >
                <Info size={15} />
            </button>
            {open && (
                <span
                    role="tooltip"
                    style={{ position: 'absolute', left: 0, top: '100%', marginTop: 6, zIndex: 30, width: 270, background: '#16324F', color: '#fff', fontSize: 12, lineHeight: 1.45, fontWeight: 400, padding: '9px 11px', borderRadius: 8, boxShadow: '0 8px 20px rgba(0,0,0,.18)' }}
                >
                    {text}
                </span>
            )}
        </span>
    );
}

function AddressField({ label, required, error, hint, tip, who, className = '', children }) {
    const id = useId();
    const hintId = hint ? `${id}-hint` : undefined;
    const errorId = error ? `${id}-error` : undefined;
    const describedBy = [hintId, errorId].filter(Boolean).join(' ') || undefined;

    return (
        <div className={className} style={{ display: 'flex', flexDirection: 'column', gap: 6, minWidth: 0 }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: 6, flexWrap: 'wrap' }}>
                <label
                    htmlFor={id}
                    style={{ display: 'inline', flexDirection: 'row', fontWeight: 700, fontSize: 13, color: '#526075', margin: 0 }}
                >
                    {label}{required && <b style={{ color: '#A33A32', marginLeft: 2 }}>*</b>}
                </label>
                {tip && <AddressTip text={tip} />}
                {who === 'importers' && (
                    <span style={{ fontSize: 11, fontWeight: 600, padding: '2px 8px', borderRadius: 999, background: '#E8F1FB', color: '#16324F', marginLeft: 'auto', whiteSpace: 'nowrap' }}>
                        {tu('Shown to importers')}
                    </span>
                )}
            </div>
            {cloneElement(children, {
                id,
                'aria-invalid': error ? true : undefined,
                'aria-describedby': describedBy,
            })}
            {hint && <small id={hintId} className="form-hint" style={{ margin: 0 }}>{hint}</small>}
            {error && <div id={errorId} className="form-error">{error}</div>}
        </div>
    );
}

/**
 * Uniform China warehouse address field set used across Air and Sea forms in
 * Company Settings and Platform Owner Edit.
 */
export function ChinaAddressFields({
    prefix = '',
    values,
    errors = {},
    onChange,
    onBulkFill,
    required = false,
    who,
    fallbackContact,
    fallbackReceiver,
    sampleMark,
}) {
    const [pasteOpen, setPasteOpen] = useState(true);
    const [pasteText, setPasteText] = useState('');
    const [pasteStatus, setPasteStatus] = useState('');

    const keys = prefix === 'sea'
        ? {
            region: 'china_sea_warehouse_region',
            address: 'china_sea_warehouse_address',
            receiver: 'china_sea_warehouse_receiver',
            contact: 'china_sea_warehouse_contact',
            zip: 'china_sea_warehouse_zip',
        }
        : {
            region: 'china_warehouse_region',
            address: 'china_warehouse_address',
            receiver: 'china_warehouse_receiver',
            contact: 'china_warehouse_contact',
            zip: 'china_warehouse_zip',
        };

    const runSmartPaste = () => {
        if (!pasteText.trim()) {
            setPasteStatus(tu('Paste an address above first, then press Auto-fill.'));
            return;
        }
        const parsed = parseChinaAddressText(pasteText);
        const mapped = {};
        if (parsed.region) mapped[keys.region] = parsed.region;
        if (parsed.address) mapped[keys.address] = parsed.address;
        if (parsed.receiver) mapped[keys.receiver] = parsed.receiver;
        if (parsed.contact) mapped[keys.contact] = parsed.contact;
        if (parsed.zip) mapped[keys.zip] = parsed.zip;

        const count = Object.keys(mapped).length;
        if (!count) {
            setPasteStatus(tu('Could not detect fields — fill or edit the boxes below directly.'));
            return;
        }
        if (onBulkFill) {
            onBulkFill(mapped);
        } else {
            Object.entries(mapped).forEach(([k, v]) => onChange(k, v));
        }
        setPasteStatus(tu('Filled :count field(s). Edit any field below if needed before saving.', { count }));
    };

    const effectiveReceiver = (values[keys.receiver] || '').trim() || (fallbackReceiver || '').trim();
    const previewReceiver = sampleMark
        ? (effectiveReceiver ? `${effectiveReceiver} (${sampleMark})` : sampleMark)
        : '';

    return (
        <div className="form-grid" style={{ padding: '16px 20px 4px' }}>
            <div className="span-2 smart-paste-bar">
                <div className="smart-paste-bar-head">
                    <div>
                        <strong>{tu('Paste address to auto-fill')}</strong>
                        <small>{tu('Paste a full China warehouse address below and press Auto-fill to split Region, Address, Receiver, Phone and Zip Code. You can edit any field below afterwards.')}</small>
                    </div>
                    <button
                        type="button"
                        className="btn btn-secondary btn-tiny"
                        onClick={() => { setPasteOpen(v => !v); setPasteStatus(''); }}
                    >
                        <ClipboardPaste size={14} />
                        {pasteOpen ? tu('Hide paste box') : tu('Show paste box')}
                    </button>
                </div>
                {pasteOpen && (
                    <div className="smart-paste-drawer">
                        <textarea
                            rows={3}
                            value={pasteText}
                            onChange={e => setPasteText(e.target.value)}
                            placeholder={tu('Paste full China warehouse address text here (province, street, receiver name, phone and postal code)…')}
                        />
                        <div className="smart-paste-actions">
                            <button type="button" className="btn btn-primary btn-tiny" onClick={runSmartPaste}>
                                {tu('Auto-fill')}
                            </button>
                            {pasteText && (
                                <button
                                    type="button"
                                    className="btn btn-secondary btn-tiny"
                                    onClick={() => { setPasteText(''); setPasteStatus(''); }}
                                >
                                    {tu('Clear')}
                                </button>
                            )}
                            {pasteStatus && <small className="smart-paste-status">{pasteStatus}</small>}
                        </div>
                    </div>
                )}
            </div>

            <AddressField
                label={tu('Region')}
                error={errors[keys.region]}
                who={who}
                className="span-2"
                tip={tu('Province, city, district and street for the China warehouse.')}
            >
                <input
                    value={values[keys.region] || ''}
                    onChange={e => onChange(keys.region, e.target.value)}
                    placeholder={tu('Province / City / District / Street (e.g. Guangdong, Guangzhou, Baiyun District)')}
                />
            </AddressField>

            <AddressField
                label={tu('Detailed address & unit')}
                required={required}
                error={errors[keys.address]}
                who={who}
                className="span-2"
                tip={tu('Street, industrial park, bay or room number only. Spanhaul automatically attaches each importer’s shipping mark.')}
                hint={tu('Enter the physical address only — do not type an importer placeholder.')}
            >
                <textarea
                    required={required}
                    rows={3}
                    value={values[keys.address] || ''}
                    onChange={e => onChange(keys.address, e.target.value)}
                    placeholder={tu('Building, room, bay, warehouse or street')}
                />
            </AddressField>

            <AddressField
                label={tu('Receiver')}
                error={errors[keys.receiver]}
                who={who}
                tip={prefix === 'sea'
                    ? tu('The Sea warehouse receiver name shown beside each importer’s shipping mark. Leave blank to reuse the Air receiver.')
                    : tu('The warehouse receiver name shown beside each importer’s shipping mark.')}
                hint={previewReceiver ? tu('Importer sees: :value1', { value1: previewReceiver }) : undefined}
            >
                <input
                    value={values[keys.receiver] || ''}
                    onChange={e => onChange(keys.receiver, e.target.value)}
                    placeholder={fallbackReceiver || tu('Warehouse receiver name (e.g. Henry)')}
                />
            </AddressField>

            <AddressField
                label={tu('Phone')}
                required={required && prefix !== 'sea'}
                error={errors[keys.contact]}
                who={who}
                tip={prefix === 'sea'
                    ? tu('The China phone number for Sea cargo. Leave blank to use the Air warehouse phone number.')
                    : tu('The China warehouse phone number suppliers and couriers call on delivery.')}
            >
                <input
                    required={required && prefix !== 'sea'}
                    value={values[keys.contact] || ''}
                    onChange={e => onChange(keys.contact, e.target.value)}
                    placeholder={fallbackContact || '+86 138 0000 0000'}
                    inputMode="tel"
                />
            </AddressField>

            <AddressField
                label={tu('Zip code (optional)')}
                error={errors[keys.zip]}
                who={who}
                tip={tu('Optional 6-digit Chinese postal code.')}
            >
                <input
                    value={values[keys.zip] || ''}
                    onChange={e => onChange(keys.zip, e.target.value)}
                    placeholder={tu('Optional (e.g. 510400)')}
                    maxLength={20}
                />
            </AddressField>
        </div>
    );
}

/**
 * Uniform full Card shell for Air (or Shared) and Sea China warehouse addresses.
 */
export default function ChinaAddressCard({
    mode = 'both', // 'both' | 'air' | 'sea'
    values,
    errors = {},
    onChange,
    onBulkFill,
    onCopyFromAir,
    required = true,
    sampleMark,
}) {
    const isAir = mode === 'air';
    const isSea = mode === 'sea';
    const title = isAir
        ? tu('Air warehouse address')
        : isSea
            ? tu('Sea warehouse address')
            : tu('China warehouse address (Air & Sea)');
    const subtitle = isAir
        ? tu('Where suppliers send Air parcels in China.')
        : isSea
            ? tu('Where suppliers send Sea cargo in China.')
            : tu('Used for both Air and Sea shipments.');

    const badgeIcon = isAir ? <Plane size={15} /> : isSea ? <Ship size={15} /> : <MapPin size={15} />;
    const pillClass = isAir ? 'method-pill method-air' : isSea ? 'method-pill method-sea' : 'method-pill method-both';
    const pillText = isAir ? tu('Air cargo') : isSea ? tu('Sea cargo') : tu('Air & Sea');

    return (
        <section className="panel settings-card china-address-card">
            <div className="panel-head border-head">
                <div className="china-address-card-title">
                    <div className="china-address-card-heading">
                        <h2>{title}</h2>
                        <span className={pillClass}>{badgeIcon} {pillText}</span>
                    </div>
                    <p>{subtitle}</p>
                </div>
                {isSea && onCopyFromAir && (
                    <button type="button" className="btn btn-secondary btn-tiny" onClick={onCopyFromAir}>
                        <Copy size={14} /> {tu('Copy from Air')}
                    </button>
                )}
            </div>
            <ChinaAddressFields
                prefix={isSea ? 'sea' : 'air'}
                values={values}
                errors={errors}
                onChange={onChange}
                onBulkFill={onBulkFill}
                required={required}
                who="importers"
                fallbackContact={isSea ? values.china_warehouse_contact : undefined}
                fallbackReceiver={isSea ? values.china_warehouse_receiver : undefined}
                sampleMark={sampleMark}
            />
        </section>
    );
}
