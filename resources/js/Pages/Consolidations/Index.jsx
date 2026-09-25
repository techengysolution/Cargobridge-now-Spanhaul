import { tu } from '@/Hooks/useI18n';
import OperationsLayout from '@/Layouts/OperationsLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Boxes, Sparkles, Check, AlertTriangle, Package, Calculator } from 'lucide-react';
import Pagination from '@/Components/Pagination';
import { MethodBadge, PageHeading, StatusBadge } from '@/Components/ProductUI';
import { useState } from 'react';

const money = (amount, currency) =>
    amount === null || amount === undefined || amount === ''
        ? '—'
        : `${currency} ${Number(amount).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export default function Index({ consolidations, filters }) {
    const [suggestions, setSuggestions] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    const fetchSuggestions = async () => {
        setLoading(true);
        setError(null);
        try {
            const response = await fetch(route('consolidations.ai-suggest'), {
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Failed');
            setSuggestions(data);
        } catch (e) {
            setError(e.message);
        } finally {
            setLoading(false);
        }
    };

    const createFromSuggestion = (suggestion) => {
        router.post(route('consolidations.store'), { ids: suggestion.package_ids });
    };

    return (
        <OperationsLayout>
            <Head title={tu("Consolidations")} />
            <PageHeading
                eyebrow={tu("Shared China–Ghana finance")}
                title={tu("Bills & consolidations")}
                description={tu("Group one importer's packages into one bill. China and Ghana teams see the same confirmed charge, paid amount and outstanding balance; authorised Ghana staff and administrators manage reminders.")}
                actions={
                    <button type="button" className="btn btn-primary btn-sm" onClick={fetchSuggestions} disabled={loading} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                        <Sparkles size={14} /> {loading ? tu('Analyzing…') : tu('AI Suggest Groups')}
                    </button>
                }
            />

            {error && <div className="panel" style={{background:'#F7E9E7', border:'1px solid #E3C6C2', padding:12, marginBottom:12, fontSize: 15}}><AlertTriangle size={14} /> {error}</div>}

            {suggestions && (
                <div className="panel" style={{marginBottom:16, border:'1px solid #EDF1F6', background:'#f0f7ff'}}>
                    <div className="panel-head border-head">
                        <div>
                            <h2><Sparkles size={16} /> {tu('AI Consolidation Suggestions')} — {suggestions.count} {tu('importers ready')}</h2>
                            <p>{suggestions.total_packages_ready} {tu('packages ready to consolidate')} · {tu('Grouped by importer + method, CBM calculated')}</p>
                        </div>
                        <button type="button" className="btn btn-secondary btn-sm" onClick={() => setSuggestions(null)}>{tu('Close')}</button>
                    </div>
                    {suggestions.suggestions.length === 0 ? (
                        <div style={{padding:20, textAlign:'center', color:'#6F767D', fontSize: 16}}>
                            <Package size={24} style={{marginBottom:8}} />
                            <div>{tu('No groups ready — need at least 2 packages of same importer in Received status')}</div>
                        </div>
                    ) : (
                        <div style={{display:'flex', flexDirection:'column', gap:10, padding:12}}>
                            {suggestions.suggestions.map((s, idx) => (
                                <div key={idx} style={{border:'1px solid #E4DDD1', borderRadius:10, background:'#fff', padding:12, display:'flex', gap:12, flexWrap:'wrap'}}>
                                    <div style={{flex:1, minWidth:240}}>
                                        <div style={{display:'flex', gap:8, alignItems:'center', flexWrap:'wrap'}}>
                                            <strong>{s.customer_name}</strong>
                                            <span style={{fontSize: 14.5, background:'#F0ECE3', borderRadius:4, padding:'2px 6px'}}>{s.customer_code}</span>
                                            <MethodBadge method={s.shipping_method} />
                                            <span style={{fontSize: 13, padding:'2px 6px', borderRadius:4, background: s.confidence==='high' ? '#dcfce7' : s.confidence==='medium' ? '#fef9c3' : '#F1D9D6', color: s.confidence==='high' ? '#16714F' : '#8A6116'}}>{s.confidence}</span>
                                        </div>
                                        <div style={{fontSize: 14.5, color:'#6F767D', marginTop:6, lineHeight:1.4}}>
                                            <Calculator size={12} /> {s.count}{' '}{tu("packages ·")}{' '}{s.total_cbm}{' '}{tu("CBM ·")}{' '}{s.total_weight} kg<br/>
                                            {s.reason}
                                            {s.ai_explanation && <><br/><em style={{color:'#16324F'}}>{tu("AI:")} {s.ai_explanation}</em></>}
                                        </div>
                                        <div style={{display:'flex', gap:4, flexWrap:'wrap', marginTop:8}}>
                                            {s.tracking_numbers.slice(0,8).map(t => <code key={t} style={{fontSize: 13, background:'#f9fafb', border:'1px solid #E4DDD1', borderRadius:4, padding:'2px 6px'}}>{t}</code>)}
                                            {s.tracking_numbers.length > 8 && <span style={{fontSize: 13, color:'#6F767D'}}>+{s.tracking_numbers.length-8} more</span>}
                                        </div>
                                    </div>
                                    <div style={{display:'flex', flexDirection:'column', gap:6, alignItems:'flex-end', justifyContent:'center'}}>
                                        <button type="button" className="btn btn-primary btn-sm" onClick={() => createFromSuggestion(s)} style={{display:'inline-flex', alignItems:'center', gap:6}}>
                                            <Check size={14} /> {tu('Group as')} {tu("CONS-")}{s.customer_code}
                                        </button>
                                        <small style={{fontSize: 13, color:'#6F767D'}}>{s.package_ids.length} {tu("IDs")}</small>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}

            <div className="panel list-panel">
                <div className="filter-bar">
                    <select
                        value={filters.status || ''}
                        onChange={(event) => router.get(route('consolidations.index'), { status: event.target.value || undefined }, { preserveState: true })}
                        aria-label={tu("Filter by status")}
                    >
                        <option value="">{tu("Draft and confirmed")}</option>
                        <option value="draft">{tu("Draft")}</option>
                        <option value="confirmed">{tu("Confirmed")}</option>
                    </select>
                    {filters.status && (
                        <button type="button" className="filter-chip" onClick={() => router.get(route('consolidations.index'))}>{tu("Clear filter")}</button>
                    )}
                </div>

                <div className="table-wrap">
                    <table className="data-table">
                        <thead>
                            <tr>
                                <th>{tu("Reference")}</th>
                                <th>{tu("Importer")}</th>
                                <th>{tu("Packages")}</th>
                                <th className="num">{tu("Volume (CBM)")}</th>
                                <th className="num">{tu("Rate / CBM")}</th>
                                <th className="num">{tu("Charge")}</th>
                                <th className="num">{tu("Paid")}</th>
                                <th className="num">{tu("Outstanding")}</th>
                                <th>{tu("Bill status")}</th>
                                <th />
                            </tr>
                        </thead>
                        <tbody>
                            {consolidations.data.map((consolidation) => (
                                <tr key={consolidation.id} onClick={() => router.visit(route('consolidations.show', consolidation.id))}>
                                    <td><strong>{consolidation.reference}</strong></td>
                                    <td>
                                        <div className="primary-cell">
                                            <strong>{consolidation.customer?.name || '—'}</strong>
                                            <span>{consolidation.customer?.customer_code}</span>
                                        </div>
                                    </td>
                                    <td>{consolidation.packages_count}</td>
                                    <td className="num">{Number(consolidation.total_cbm).toFixed(3)}</td>
                                    <td className="num">{consolidation.rate_per_cbm !== null ? money(consolidation.rate_per_cbm, consolidation.currency) : '—'}</td>
                                    <td className="num"><strong>{money(consolidation.charge_amount, consolidation.currency)}</strong></td>
                                    <td className="num">{consolidation.status === 'confirmed' ? money(consolidation.amount_paid, consolidation.currency) : '—'}</td>
                                    <td className="num">{consolidation.status === 'confirmed' ? money(consolidation.outstanding_amount, consolidation.currency) : '—'}</td>
                                    <td><StatusBadge status={consolidation.status === 'confirmed' ? consolidation.bill_status : 'draft'} /></td>
                                    <td>›</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {!consolidations.data.length && (
                        <div className="empty-state">
                            <Boxes size={30} />
                            <h3>{tu("No consolidations yet")}</h3>
                            <p>{tu("On the Packages page, tick several packages of one importer and press “Group as one” or use AI Suggest Groups.")}</p>
                        </div>
                    )}
                </div>

                <Pagination paginator={consolidations} />
            </div>
        </OperationsLayout>
    );
}
