import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import { Boxes, Package, Plane, ScanLine, Search, MapPin, CheckCircle2, Copy, Check } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';
import { t, tu } from '@/Hooks/useI18n';
import { useState } from 'react';

const JOURNEY = [
    { icon: Package, label: 'Expected', active: false },
    { icon: ScanLine, label: 'China ✓', active: true },
    { icon: Boxes, label: 'Ready', active: false },
    { icon: Plane, label: 'Transit', active: false },
    { icon: MapPin, label: 'Ghana', active: false },
];

const EXAMPLE = 'YT893472501CN\tC-0042';

export default function Guide() {
    const [tab, setTab] = useState('receive');
    const [copied, setCopied] = useState(false);

    const copyExample = () => {
        const done = () => { setCopied(true); setTimeout(() => setCopied(false), 1800); };
        if (navigator.clipboard) navigator.clipboard.writeText(EXAMPLE).then(done).catch(done);
        else done();
    };

    const tabs = [
        { id: 'receive', icon: ScanLine, label: t('guide.tab.receive', null, 'Receive') },
        { id: 'ship', icon: Plane, label: t('guide.tab.ship', null, 'Ship') },
        { id: 'help', icon: Search, label: t('guide.tab.help', null, 'Help') },
    ];

    return (
        <OperationsLayout>
            <Head title={t('guide.staff.title', null, 'How to Use — Staff')} />
            <style>{`
                .gd-wrap { padding-bottom: 8px; }
                .gd-journey { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-bottom: 14px; }
                .gd-step { display: flex; align-items: center; gap: 10px; min-width: 0; padding: 12px; background: #fff; border: 1px solid #E4DDD1; border-radius: 16px; font-weight: 700; font-size: 15px; color: #16212A; }
                .gd-step-ico { width: 36px; height: 36px; border-radius: 10px; display: grid; place-items: center; flex: 0 0 auto; background: #F0ECE3; color: #6F767D; }
                .gd-step.is-active { border-color: #16714F; background: #E6F1EB; }
                .gd-step.is-active .gd-step-ico { background: #16714F; color: #fff; }
                .gd-tip { display: flex; gap: 8px; align-items: flex-start; font-size: 14.5px; color: #6F767D; margin: 0 0 16px; line-height: 1.5; }
                .gd-seg { display: inline-flex; gap: 4px; padding: 4px; background: #EFEBE2; border-radius: 999px; margin-bottom: 16px; max-width: 100%; }
                .gd-seg button { display: inline-flex; align-items: center; gap: 6px; height: 38px; padding: 0 16px; border: 0; border-radius: 999px; background: transparent; color: #5b6b80; font-size: 15px; font-weight: 650; }
                .gd-seg button.active { background: #16212A; color: #fff; }
                .gd-tiles { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }
                .gd-tile { min-width: 0; padding: 16px; background: #fff; border: 1px solid #E4DDD1; border-radius: 16px; display: flex; flex-direction: column; gap: 8px; }
                .gd-tile h2 { font-size: 17px; margin: 0; color: #16212A; }
                .gd-tile p { margin: 0; font-size: 15px; line-height: 1.5; color: #3E464E; }
                .gd-tile-tag { font-size: 12px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #16714F; }
                .gd-example { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; padding: 10px 12px; background: #FAF8F4; border: 1px dashed #CFC6B6; border-radius: 10px; font-family: monospace; font-size: 14px; color: #16212A; white-space: normal; word-break: break-all; }
                .gd-copy { flex: 0 0 auto; display: inline-flex; align-items: center; gap: 6px; height: 36px; padding: 0 12px; border-radius: 999px; border: 1px solid #16212A; background: #fff; color: #16212A; font-size: 13.5px; font-weight: 650; font-family: inherit; }
                .gd-copy.done { background: #16714F; border-color: #16714F; color: #fff; }
                .gd-outcomes { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
                .gd-outcome { padding: 10px; border-radius: 12px; font-size: 14px; }
                .gd-outcome small { display: block; color: #6F767D; margin-top: 2px; }
                .gd-actions-inline { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 4px; }
                .gd-sticky { display: none; }
                .gd-big { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 52px; flex: 1 1 0; padding: 0 14px; border-radius: 14px; font-size: 16px; font-weight: 700; text-decoration: none; }
                .gd-big.primary { background: #16212A; color: #fff; }
                .gd-big.secondary { background: #fff; color: #16212A; border: 1px solid #16212A; }
                @media (min-width: 681px) { .gd-tiles.three { grid-template-columns: repeat(3, minmax(0, 1fr)); } .gd-tiles.two { grid-template-columns: repeat(2, minmax(0, 1fr)); } .gd-journey { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
                @media (min-width: 1024px) { .gd-tiles.two { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
                @media (max-width: 680px) {
                    .gd-wrap { padding-bottom: 150px; }
                    .gd-actions-inline { display: none; }
                    .gd-sticky { display: flex; gap: 10px; position: fixed; left: 10px; right: 10px; bottom: calc(env(safe-area-inset-bottom, 0px) + 98px); z-index: 40; padding: 10px; background: #fff; border: 1px solid #DCD4C6; border-radius: 16px; box-shadow: 0 10px 24px rgba(15,23,42,.22); }
                    .gd-tiles.three { grid-template-columns: minmax(0, 1fr); }
                }
            `}</style>

            <div className="gd-wrap">
                <PageHeading
                    eyebrow={t('guide.staff.eyebrow', null, 'Quick guide')}
                    title={t('guide.staff.title', null, 'How to Use Spanhaul')}
                    description={t('guide.staff.description', null, '3 tasks. Do one at a time.')}
                />

                <div className="gd-journey" aria-label={tu('Package journey')}>
                    {JOURNEY.map(step => (
                        <div key={step.label} className={`gd-step${step.active ? ' is-active' : ''}`}>
                            <span className="gd-step-ico"><step.icon size={17} /></span>
                            <span>{tu(step.label)}</span>
                        </div>
                    ))}
                </div>
                <p className="gd-tip">
                    <CheckCircle2 size={15} style={{ color: '#16714F', flex: '0 0 auto', marginTop: 2 }} />
                    {t('guide.overview.tip', null, 'Record only what is physically observed. A courier “delivered” scan does not replace warehouse verification.')}
                </p>

                <div className="gd-seg" role="tablist" aria-label={tu('Guide sections')}>
                    {tabs.map(item => (
                        <button key={item.id} type="button" role="tab" aria-selected={tab === item.id} className={tab === item.id ? 'active' : ''} onClick={() => setTab(item.id)}>
                            <item.icon size={14} /> {item.label}
                        </button>
                    ))}
                </div>

                {tab === 'receive' && (
                    <>
                        <div className="gd-tiles three">
                            <article className="gd-tile" data-guide-tile="bulk">
                                <span className="gd-tile-tag">{tu('Step 1')}</span>
                                <h2>{t('guide.receive.bulkTitle', null, 'Bulk Receive')}</h2>
                                <p>{t('guide.receive.step1d', null, 'Paste tracking + mark from Excel. One per line.')}</p>
                                <div className="gd-example">
                                    <span>{'YT893472501CN   C-0042'}</span>
                                    <button type="button" className={`gd-copy${copied ? ' done' : ''}`} onClick={copyExample}>
                                        {copied ? <Check size={14} /> : <Copy size={14} />}
                                        {copied ? tu('Copied') : tu('Copy Example')}
                                    </button>
                                </div>
                            </article>

                            <article className="gd-tile" data-guide-tile="single">
                                <span className="gd-tile-tag">{tu('Step 2')}</span>
                                <h2>{t('guide.receive.singleTitle', null, 'Single Receive')}</h2>
                                <p>{t('guide.receive.step2d', null, 'Search tracking or Scan label (barcode). Verify weight, location, condition.')}</p>
                            </article>

                            <article className="gd-tile" data-guide-tile="confirm">
                                <span className="gd-tile-tag">{tu('Step 3')}</span>
                                <h2>{t('guide.receive.confirmTitle', null, 'Confirm')}</h2>
                                <p>{t('guide.receive.step3d', null, 'Tap Confirm — customer gets SMS instantly.')}</p>
                            </article>
                        </div>
                        <div className="gd-actions-inline" style={{ marginTop: 12 }}>
                            <Link href={route('receive.index')} className="btn btn-primary btn-sm"><ScanLine size={14} /> {t('guide.links.receive', null, 'Go to Receive')}</Link>
                            <Link href={route('packages.index')} className="btn btn-secondary btn-sm"><Package size={14} /> {t('guide.links.packages', null, 'Packages')}</Link>
                        </div>
                    </>
                )}

                {tab === 'ship' && (
                    <>
                        <div className="gd-tiles two">
                            <article className="gd-tile">
                                <span className="gd-tile-tag">{tu('Step 1')}</span>
                                <h2>{tu('Create the shipment')}</h2>
                                <p>{t('guide.ship.step1', null, 'Batches → Create batch (Air/Sea), add packages.')}</p>
                            </article>
                            <article className="gd-tile">
                                <span className="gd-tile-tag">{tu('Step 2')}</span>
                                <h2>{tu('Move it along')}</h2>
                                <p>{t('guide.ship.step2', null, 'Advance stage: Loaded → In transit → Arrived Ghana → Ready for collection → Collected.')}</p>
                            </article>
                            <article className="gd-tile" style={{ gridColumn: '1 / -1' }}>
                                <span className="gd-tile-tag">{tu('Automatic')}</span>
                                <h2>{tu('Customers are told')}</h2>
                                <p>{t('guide.ship.step3', null, 'Each stage notifies customer automatically (SMS + app, in their language).')}</p>
                                <div className="gd-outcomes">
                                    <div className="gd-outcome" style={{ background: '#E6F1EB' }}><strong>{tu('Received')}</strong><small>{tu('Verified in China')}</small></div>
                                    <div className="gd-outcome" style={{ background: '#eff6ff' }}><strong>{tu('In transit')}</strong><small>{tu('On the way')}</small></div>
                                    <div className="gd-outcome" style={{ background: '#fefce8' }}><strong>{tu('Ready')}</strong><small>{tu('Collect in Ghana')}</small></div>
                                </div>
                            </article>
                        </div>
                        <div className="gd-actions-inline" style={{ marginTop: 12 }}>
                            <Link href={route('batches.index')} className="btn btn-primary btn-sm"><Plane size={14} /> {t('guide.links.shipments', null, 'Shipments')}</Link>
                        </div>
                    </>
                )}

                {tab === 'help' && (
                    <div className="gd-tiles two">
                        {[
                            [tu('Shipping mark?'), t('guide.help.mark', null, 'Code on carton like C-0042. Links package to importer automatically.')],
                            [tu('Camera blocked?'), t('guide.help.camera', null, 'Tap Reset permissions → Scan label again → Allow. Or use Upload photo — scans barcode without camera.')],
                            [tu('No owner?'), t('guide.help.owner', null, 'Go to Packages → Awaiting owner → Match to importer by name on carton.')],
                            [tu('Where is package?'), t('guide.help.where', null, 'Top search → tracking number → full timeline. Copy link to send customer.')],
                            [tu('When do customers get messages?'), tu("Each status change sends an SMS in the customer's language: Expected, Received in China, Shipped, Arrived Ghana, Ready for collection, Collected. One message per customer per update, even for several packages.")],
                            [tu('A message failed?'), tu('Open Messages, tap the card and press Retry. Tapping twice does not send a duplicate.')],
                            [tu('Bulk receive?'), tu('Paste many tracking numbers at once. Each customer gets one message with all their packages.')],
                            [tu('How long does shipping take?'), tu("Sea takes 45 to 50 days, air 5 to 9 days. The app learns the average from your real shipments.")],
                        ].map(([question, answer]) => (
                            <article key={question} className="gd-tile">
                                <h2>{question}</h2>
                                <p>{answer}</p>
                            </article>
                        ))}
                    </div>
                )}
            </div>

            {tab === 'receive' && (
                <div className="gd-sticky" role="region" aria-label={tu('Quick actions')}>
                    <Link href={route('receive.index')} className="gd-big primary"><ScanLine size={18} /> {tu('Fast Receive')}</Link>
                    <Link href={route('packages.index')} className="gd-big secondary"><Package size={18} /> {tu('View Packages')}</Link>
                </div>
            )}
        </OperationsLayout>
    );
}
