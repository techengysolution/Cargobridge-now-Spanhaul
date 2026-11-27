import CustomerLayout from '@/Layouts/CustomerLayout';
import FormField from '@/Components/FormField';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Calculator, Info, Printer, Ship, Plane } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';
import { useState } from 'react';

/**
 * What a carton will cost to land — before it is bought.
 *
 * Owner's item G (26 September 2026): *"A duty-and-fee estimate before
 * shipping, so an importer can work out what a carton will cost to land before
 * they buy."*
 *
 * The arithmetic here is a mirror of App\Services\LandedCostService, which is
 * the tested one and the one the printable estimate uses — this page is that
 * service's numbers as you type. The hard rule from the owner stands on both
 * sides: **nothing is invented**. Each figure comes from a rate the shipping
 * company has published (freight per CBM or per kg, the cedi rate, the duty
 * percentages), and where one is missing the screen says so in plain words
 * instead of showing a guess.
 *
 * Prices stay in cedis, as every customer-facing price in this product does.
 * Mobile first: the inputs are one per row, the result card sits directly under
 * them, and the print button is full width.
 */
const round = (value, places = 2) => {
    const factor = 10 ** places;
    return Math.round((Number(value) || 0) * factor) / factor;
};
const money = (amount, currency = 'GHS') => `${currency} ${Number(amount || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
const number = (value, places = 2) => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: places, maximumFractionDigits: places });

export default function Estimates({ companies = [] }) {
    const [companyId, setCompanyId] = useState(companies[0]?.customer_id ?? '');
    const [method, setMethod] = useState('sea');
    const [cbm, setCbm] = useState('1');
    const [weight, setWeight] = useState('');
    const [value, setValue] = useState('');
    const [currency, setCurrency] = useState('GHS');

    const active = companies.find(company => String(company.customer_id) === String(companyId)) || companies[0] || null;
    const rates = active?.rates || {};
    // Same divisors as the public calculator and the service: air 167 kg/m³, sea 1000 kg/m³.
    const divisor = active?.divisors?.find(lane => lane.method === method)?.divisor || (method === 'air' ? 167 : 1000);

    const cubic = Math.max(0, parseFloat(cbm) || 0);
    const kilos = Math.max(0, parseFloat(weight) || 0);
    const goodsValue = Math.max(0, parseFloat(value) || 0);
    const cedisPerUsd = Number(rates.cedis_per_usd) || 0;

    const volumetric = round(cubic * divisor, 2);
    const chargeable = Math.max(volumetric, round(kilos, 2));
    const byVolume = volumetric >= kilos;

    const freightRate = method === 'sea' ? Number(rates.sea_rate_per_cbm_usd) || 0 : Number(rates.air_rate_per_kg_usd) || 0;
    const ratePublished = method === 'sea' ? Boolean(rates.sea_rate_per_cbm_usd) : Boolean(rates.air_rate_per_kg_usd);
    const freightUsd = ratePublished ? round(method === 'sea' ? cubic * freightRate : chargeable * freightRate, 2) : null;
    const freightGhs = freightUsd !== null && cedisPerUsd > 0 ? round(freightUsd * cedisPerUsd, 2) : null;

    const goodsUsd = cedisPerUsd > 0 ? round(currency === 'USD' ? goodsValue : goodsValue / cedisPerUsd, 2) : null;
    const cifUsd = goodsUsd !== null ? round(goodsUsd + (freightUsd || 0), 2) : null;
    const cifGhs = cifUsd !== null && cedisPerUsd > 0 ? round(cifUsd * cedisPerUsd, 2) : null;

    const dutyShown = (active?.duty_lines || []).filter(line => rates.duty?.[line.key] !== null && rates.duty?.[line.key] !== undefined);
    const dutyLines = dutyShown.map(line => ({ ...line, percent: Number(rates.duty[line.key]), amount: cifGhs !== null ? round(cifGhs * Number(rates.duty[line.key]) / 100, 2) : null }));
    const dutyGhs = dutyLines.length ? round(dutyLines.reduce((sum, line) => sum + (line.amount || 0), 0), 2) : null;
    const landing = freightGhs !== null && dutyGhs !== null ? round(freightGhs + dutyGhs, 2) : null;

    const printParams = {
        customer_id: active?.customer_id,
        method,
        cbm: cubic,
        weight: kilos,
        value: goodsValue,
        currency,
    };

    return (
        <CustomerLayout>
            <Head title={tu("What it will cost to land")} />

            <div className="customer-page-head">
                <div>
                    <Link className="customer-back" href={route('customer.dashboard')} aria-label={tu("Back to my shipments")}><ArrowLeft size={15} /><span className="customer-back-text">{tu("Back to my shipments")}</span></Link>
                    <h1>{tu("What it will cost to land")}</h1>
                    <p>{tu("Work out the freight and the duties on a carton before you buy it. The numbers come from the rates your shipping company has published — nothing here is guessed.")}</p>
                </div>
            </div>

            {companies.length > 1 && (
                <div className="customer-filter-row" role="group" aria-label={tu("Which shipping company")}>
                    {companies.map(company => (
                        <button key={company.customer_id} type="button" className={active?.customer_id === company.customer_id ? 'active' : ''} onClick={() => setCompanyId(company.customer_id)}>
                            {company.name}
                        </button>
                    ))}
                </div>
            )}

            <section className="customer-statement-card">
                <div className="customer-section-head">
                    <div>
                        <h2><Calculator size={16} style={{ display: 'inline', marginRight: 6 }} />{tu("Your carton")}</h2>
                        <p>{tu("Fill in what you know. Volume in cubic metres (CBM), weight in kilograms, and what you are paying for the goods.")}</p>
                    </div>
                </div>

                <div className="customer-estimate-method" role="group" aria-label={tu("How it travels")}>
                    <button type="button" className={method === 'sea' ? 'active' : ''} onClick={() => setMethod('sea')}><Ship size={16} />{tu("Sea freight")}</button>
                    <button type="button" className={method === 'air' ? 'active' : ''} onClick={() => setMethod('air')}><Plane size={16} />{tu("Air freight")}</button>
                </div>

                <div className="form-grid">
                    <FormField label={tu("Volume (CBM)")} hint={tu("A cubic metre is about 35 cubic feet.")}>
                        <input type="number" min="0" step="0.001" inputMode="decimal" value={cbm} onChange={event => setCbm(event.target.value)} />
                    </FormField>
                    <FormField label={tu("Actual weight (kg)")} hint={tu("Leave empty if you only know the size.")}>
                        <input type="number" min="0" step="0.01" inputMode="decimal" value={weight} onChange={event => setWeight(event.target.value)} />
                    </FormField>
                    <FormField label={tu("What the goods cost")} hint={tu("The supplier's price, before shipping.")}>
                        <input type="number" min="0" step="0.01" inputMode="decimal" value={value} onChange={event => setValue(event.target.value)} />
                    </FormField>
                    <FormField label={tu("In which currency")}>
                        <select value={currency} onChange={event => setCurrency(event.target.value)}>
                            <option value="GHS">{tu("Ghana cedis (GHS)")}</option>
                            <option value="USD">{tu("US dollars (USD)")}</option>
                        </select>
                    </FormField>
                </div>
            </section>

            <section className="customer-estimate-result">
                <div className="customer-section-head">
                    <div>
                        <h2>{tu("What to plan for")}</h2>
                        <p>{tu("Freight is charged on the higher of the volume weight and the actual weight. Duties are a percentage of the value plus the freight, as customs assesses it.")}</p>
                    </div>
                </div>

                {landing !== null ? (
                    <div className="customer-estimate-total">
                        <span className="eyebrow">{tu("PLAN FOR")}</span>
                        <strong>{money(landing)}</strong>
                        <small>{tu("Freight")} {money(freightGhs)} · {tu("duties and levies")} {money(dutyGhs)}</small>
                    </div>
                ) : (
                    <div className="customer-estimate-missing">
                        <AlertTriangle size={18} />
                        <div>
                            <strong>{tu("Not enough published rates yet")}</strong>
                            <p>{tu("Ask your shipping company to publish the missing rates in their settings — then this estimate fills in on its own. We will not guess a rate on your behalf.")}</p>
                        </div>
                    </div>
                )}

                <div className="est-lines" data-estimate-lines>
                    
                        {method === 'sea' ? (
                            // Sea is billed on the CBM, exactly as this company's own
                            // bills are — a volumetric kilo has no meaning here.
                            <div className="est-line"><span className="est-label"><strong>{tu("Charged on")}</strong></span><span className="est-val"><strong>{number(cubic, 3)} CBM</strong></span></div>
                        ) : (
                            <>
                                <div className="est-line"><span className="est-label">{tu("Volume weight")}</span><span className="est-val">{number(volumetric)} kg</span></div>
                                <div className="est-line"><span className="est-label">{tu("Actual weight")}</span><span className="est-val">{number(kilos)} kg</span></div>
                                <div className="est-line"><span className="est-label"><strong>{tu("Charged on")}</strong></span><span className="est-val"><strong>{number(chargeable)} kg — {byVolume ? tu("the volume") : tu("the weight")}</strong></span></div>
                            </>
                        )}
                        <div className="est-line">
                            <span className="est-label">{method === 'sea' ? tu("Sea freight, per CBM") : tu("Air freight, per kg")}</span>
                            <span className="est-val">{ratePublished ? `${money(freightRate, 'US$')} × ${method === 'sea' ? number(cubic, 3) : number(chargeable)}` : tu("rate not published yet")}</span>
                        </div>
                        {method === 'sea' && <div className="est-line"><span className="est-label">{tu("Actual weight")}</span><span className="est-val">{number(kilos)} kg <small className="cell-note">{tu("not charged on — sea is priced by volume")}</small></span></div>}
                        <div className="est-line">
                            <span className="est-label">{tu("Freight")}</span>
                            <span className="est-val">{freightGhs !== null ? money(freightGhs) : freightUsd !== null ? money(freightUsd, 'US$') : '—'}</span>
                        </div>
                        {dutyLines.map(line => (
                            <div className="est-line" key={line.key}>
                                <span className="est-label">{line.label} <small className="cell-note">{number(line.percent)}%</small></span>
                                <span className="est-val">{line.amount !== null ? money(line.amount) : '—'}</span>
                            </div>
                        ))}
                        {dutyLines.length === 0 && (
                            <div className="est-line"><span className="est-label">{tu("Duties and levies")}</span><span className="est-val">{tu("percentages not published yet")}</span></div>
                        )}
                        <div className="est-line"><span className="est-label">{tu("Value the duties are worked out on")}</span><span className="est-val">{cifGhs !== null ? money(cifGhs) : '—'}</span></div>
                    
                    <div className="est-line est-line-total">
                        <span className="est-label">{tu("Plan for, in cedis")}</span>
                        <span className="est-val"><strong>{landing !== null ? money(landing) : tu("rates missing")}</strong></span>
                    </div>
                </div>

                {cedisPerUsd > 0 && <p className="cell-note">{tu("Cedi rate used:")} GHS {number(cedisPerUsd)} = US$1{rates.updated_at ? ` · ${tu("rates published")} ${new Date(rates.updated_at).toLocaleDateString()}` : ''}</p>}

                <div className="customer-estimate-actions">
                    <a className="btn btn-secondary" href={route('customer.documents.estimate', printParams)} target="_blank" rel="noreferrer noopener">
                        <Printer size={16} />{tu("Print or save this estimate")}
                    </a>
                    <a className="customer-doc-link" href={route('customer.problems.index')}><Info size={14} />{tu("Something look wrong? Ask the office")}</a>
                </div>

                <p className="cell-note">
                    {tu("This is a planning figure, not a bill. Customs assesses duty at the port on the value it works out itself, so the final bill your shipping company issues is the one that counts.")}
                </p>
            </section>
        </CustomerLayout>
    );
}
