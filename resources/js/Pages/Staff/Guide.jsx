import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link } from '@inertiajs/react';
import { Boxes, Package, Plane, ScanLine, Search, MapPin, CheckCircle2, ArrowRight } from 'lucide-react';
import { PageHeading } from '@/Components/ProductUI';
import { t, tu } from '@/Hooks/useI18n';
import { useState } from 'react';

export default function Guide() {
    const [tab, setTab] = useState('receive');
    return (
        <OperationsLayout>
            <Head title={t('guide.staff.title', null, 'How to Use — Staff')} />
            <PageHeading
                eyebrow={t('guide.staff.eyebrow', null, 'Quick guide')}
                title={t('guide.staff.title', null, 'How to Use Spanhaul')}
                description={t('guide.staff.description', null, '3 tasks. Do one at a time.')}
            />

            {/* 5-step journey - compact */}
            <section className="panel" style={{padding:16, marginBottom:14}}>
                <div style={{display:'flex', gap:8, overflowX:'auto', paddingBottom:4}}>
                    {[
                        { icon: Package, label: tu("Expected"), active: false },
                        { icon: ScanLine, label: tu("China ✓"), active: true },
                        { icon: Boxes, label: tu("Ready"), active: false },
                        { icon: Plane, label: tu("Transit"), active: false },
                        { icon: MapPin, label: 'Ghana', active: false },
                    ].map((s,i) => (
                        <div key={s.label} style={{flex:'0 0 auto', display:'flex', alignItems:'center', gap:8}}>
                            <div style={{width:36, height:36, borderRadius:8, display:'grid', placeItems:'center', background: s.active ? '#dcfce7' : '#F0ECE3', color: s.active ? '#16714F' : '#6F767D'}}>
                                <s.icon size={16} />
                            </div>
                            <div style={{fontSize: 14.5, fontWeight:700}}>{s.label}</div>
                            {i<4 && <ArrowRight size={12} style={{color:'#CFC6B6', margin:'0 4px'}} />}
                        </div>
                    ))}
                </div>
                <div style={{marginTop:10, fontSize: 14.5, color:'#6F767D', display:'flex', gap:6, alignItems:'center'}}>
                    <CheckCircle2 size={14} style={{color:'#16714F'}} /> {t('guide.overview.tip', null, 'Record only what is physically observed. A courier “delivered” scan does not replace warehouse verification.')}
                </div>
            </section>

            {/* Tabs */}
            <div className="receive-tabs" style={{marginBottom:12}}>
                <button type="button" className={tab==='receive'?'active':''} onClick={()=>setTab('receive')}><ScanLine size={14} /> {t('guide.tab.receive', null, 'Receive')}</button>
                <button type="button" className={tab==='ship'?'active':''} onClick={()=>setTab('ship')}><Plane size={14} /> {t('guide.tab.ship', null, 'Ship')}</button>
                <button type="button" className={tab==='help'?'active':''} onClick={()=>setTab('help')}><Search size={14} /> {t('guide.tab.help', null, 'Help')}</button>
            </div>

            {tab==='receive' && (
                <section className="panel" style={{padding:18}}>
                    <h2 style={{fontSize: 17, margin:'0 0 8px'}}>{t('guide.task1.title', null, 'Receive packages — China warehouse')}</h2>
                    <ol style={{margin:'0 0 0 18px', padding:0, fontSize: 16, lineHeight:1.7}}>
                        <li><strong>{t('guide.receive.step1', null, 'Bulk:')}</strong> {t('guide.receive.step1d', null, 'Paste tracking + mark from Excel. One per line. Example: YT893472501CN + C-0042')}</li>
                        <li><strong>{t('guide.receive.step2', null, 'Single:')}</strong> {t('guide.receive.step2d', null, 'Search tracking or Scan label (barcode). Verify weight, location, condition.')}</li>
                        <li><strong>{t('guide.receive.step3', null, 'Confirm:')}</strong> {t('guide.receive.step3d', null, 'Tap Confirm — customer gets SMS instantly.')}</li>
                    </ol>
                    <div style={{marginTop:12, padding:10, background:'#FAF8F4', border:'1px solid #E4DDD1', borderRadius:8, fontFamily:'monospace', fontSize: 15}}> {tu("YT893472501CN")} {'\t'} C-0042<br/>{tu("CN000...")} {'\t'} C-0007
                    </div>
                    <div style={{marginTop:12, display:'flex', gap:8}}>
                        <Link href={route('receive.index')} className="btn btn-primary btn-sm"><ScanLine size={14} /> {t('guide.links.receive', null, 'Go to Receive')}</Link>
                        <Link href={route('packages.index')} className="btn btn-secondary btn-sm"><Package size={14} /> {t('guide.links.packages', null, 'Packages')}</Link>
                    </div>
                </section>
            )}

            {tab==='ship' && (
                <section className="panel" style={{padding:18}}>
                    <h2 style={{fontSize: 17, margin:'0 0 8px'}}>{t('guide.task2.title', null, 'Shipments — move cargo')}</h2>
                    <ol style={{margin:'0 0 0 18px', padding:0, fontSize: 16, lineHeight:1.7}}>
                        <li>{t('guide.ship.step1', null, 'Batches → Create batch (Air/Sea), add packages.')}</li>
                        <li>{t('guide.ship.step2', null, 'Advance stage: Loaded → In transit → Arrived Ghana → Ready for collection → Collected.')}</li>
                        <li>{t('guide.ship.step3', null, 'Each stage notifies customer automatically (SMS + app, in their language).')}</li>
                    </ol>
                    <div style={{marginTop:12, display:'grid', gridTemplateColumns:'repeat(auto-fit,minmax(140px,1fr))', gap:8, fontSize: 14.5}}>
                        <div style={{padding:8, background:'#E6F1EB', borderRadius:6}}><strong>{tu("Received")}</strong><br/><small>{tu("Verified in China")}</small></div>
                        <div style={{padding:8, background:'#eff6ff', borderRadius:6}}><strong>{tu("In transit")}</strong><br/><small>{tu("On the way")}</small></div>
                        <div style={{padding:8, background:'#fefce8', borderRadius:6}}><strong>{tu("Ready")}</strong><br/><small>{tu("Collect in Ghana")}</small></div>
                    </div>
                    <div style={{marginTop:12}}>
                        <Link href={route('batches.index')} className="btn btn-primary btn-sm"><Plane size={14} /> {t('guide.links.shipments', null, 'Shipments')}</Link>
                    </div>
                </section>
            )}

            {tab==='help' && (
                <section className="panel" style={{padding:18}}>
                    <h2 style={{fontSize: 17, margin:'0 0 8px'}}>{t('guide.task.help', null, 'Common questions')}</h2>
                    <div style={{display:'flex', flexDirection:'column', gap:10, fontSize: 16, lineHeight:1.6}}>
                        <div><strong>{tu("Shipping mark?")}</strong> {t('guide.help.mark', null, 'Code on carton like C-0042. Links package to importer automatically.')}</div>
                        <div><strong>{tu("Camera blocked?")}</strong> {t('guide.help.camera', null, 'Tap Reset permissions → Scan label again → Allow. Or use Upload photo — scans barcode without camera.')}</div>
                        <div><strong>{tu("No owner?")}</strong> {t('guide.help.owner', null, 'Go to Packages → Awaiting owner → Match to importer by name on carton.')}</div>
                        <div><strong>{tu("Where is package?")}</strong> {t('guide.help.where', null, 'Top search → tracking number → full timeline. Copy link to send customer.')}</div>
                        <div><strong>{tu("When do customers get messages?")}</strong> {tu("Each status change sends an SMS in the customer's language: Expected, Received in China, Shipped, Arrived Ghana, Ready for collection, Collected. One message per customer per update, even for several packages.")}</div>
                        <div><strong>{tu("A message failed?")}</strong> {tu("Open Messages, tap the card and press Retry. Tapping twice does not send a duplicate.")}</div>
                        <div><strong>{tu("Bulk receive?")}</strong> {tu("Paste many tracking numbers at once. Each customer gets one message with all their packages.")}</div>
                        <div><strong>{tu("How long does shipping take?")}</strong> {tu("Sea takes 45 to 50 days, air 5 to 9 days. The app learns the average from your real shipments.")}</div>
                    </div>
                </section>
            )}
        </OperationsLayout>
    );
}
