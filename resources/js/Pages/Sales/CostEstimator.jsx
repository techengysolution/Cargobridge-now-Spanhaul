import { CheckList, MarketingPage, PageHero } from '@/Components/Marketing';
import { SectionHead, SupportCta, workflowReviewHref } from '@/Components/PublicSite';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useState } from 'react';
import { tu } from '@/Hooks/useI18n';

const fmt = (n) => Number(n).toLocaleString('en-US', { maximumFractionDigits: 0 });

function ResultRow({ label, value, strong = false }) {
    return (
        <div className="cb-result-head" style={{ justifyContent: 'space-between' }}>
            <span>{label}</span>
            <strong style={strong ? { fontSize: '1.3rem' } : undefined}>{value}</strong>
        </div>
    );
}

export default function CostEstimator({ lanes }) {
    const [method, setMethod] = useState('sea');
    const [volume, setVolume] = useState('');
    const [weight, setWeight] = useState('');

    const lane = lanes[method] ?? null;
    const vol = parseFloat(volume);
    const actual = parseFloat(weight);
    const ready = Boolean(lane) && Number.isFinite(vol) && vol > 0;

    const volumetric = ready ? vol * lane.volumetric_divisor : 0;
    const hasActual = Number.isFinite(actual) && actual > 0;
    const chargeable = Math.max(volumetric, hasActual ? actual : 0);
    const byVolume = ready && volumetric >= (hasActual ? actual : 0);

    return (
        <MarketingPage
            active="marketing.calculator"
            routeName="marketing.calculator"
            title={tu("Shipment sizing & transit estimator")}
            description={tu("Work out chargeable weight and the realistic Guangzhou/Yiwu to Tema transit window (counted after departure) for your air or sea consolidation before you ask a forwarder for a quote. Free, no signup.")}
        >
            <PageHero
                eyebrow={tu("Estimator")}
                title={tu("Know what your cargo will")}
                highlight="be measured like before you ask."
                lead="Forwarders bill on chargeable weight — the greater of actual weight or volume. Enter your shipment and see which side wins, plus the honest transit window for the lane. No account, no email, no invented prices."
                actions={(
                    <Link className="cb-btn cb-btn-gold" href={workflowReviewHref('calculator-hero')}>{tu("Get real quotes from the source")}{' '}<ArrowRight size={17} />
                    </Link>
                )}
                aside={(
                    <div className="cb-quote-card">
                        <span className="cb-quote-kicker">{tu("Why this matters")}</span>
                        <CheckList dark items={[
                            tu("Light, bulky cargo almost always bills by volume"),
                            tu("Machines and liquids bill by actual weight"),
                            tu("The gap between the two is the unplanned charge"),
                            tu("This tool shows the gap before booking does"),
                        ]} />
                    </div>
                )}
            />

            <section className="cb-section cb-on-white">
                <div className="cb-shell" style={{ maxWidth: '780px' }}>
                    <SectionHead eyebrow={tu("The calculator")} title={tu("Three figures in, the chargeable weight out.")} center />

                    <form className="cb-form-card" onSubmit={(e) => e.preventDefault()}>
                        <div className="cb-hero-actions" role="group" aria-label={tu("Shipping mode")}>
                            {Object.entries(lanes).filter(([key]) => key !== 'note').map(([key, l]) => (
                                <button
                                    type="button"
                                    key={key}
                                    className={`cb-btn ${method === key ? 'cb-btn-gold' : 'cb-btn-ghost-light'}`}
                                    aria-pressed={method === key}
                                    onClick={() => setMethod(key)}
                                >
                                    {l.label}
                                </button>
                            ))}
                        </div>

                        <div className="cb-form-grid">
                            <label className="cb-field">
                                <span>{tu("Total volume in cubic metres (m³) *")}</span>
                                <input
                                    name="volume"
                                    type="number"
                                    inputMode="decimal"
                                    min="0.01"
                                    step="0.01"
                                    placeholder="e.g. 2.5"
                                    value={volume}
                                    onChange={(e) => setVolume(e.target.value)}
                                    required
                                />
                                <span className="cb-field-hint">{tu("Carton length × width × height, summed. One carton of 0.6 × 0.5 × 0.4 m is 0.12 m³.")}</span>
                            </label>
                            <label className="cb-field">
                                <span>{tu("Gross weight in kg (optional)")}</span>
                                <input
                                    name="weight"
                                    type="number"
                                    inputMode="decimal"
                                    min="0"
                                    step="0.5"
                                    placeholder="e.g. 180"
                                    value={weight}
                                    onChange={(e) => setWeight(e.target.value)}
                                />
                                <span className="cb-field-hint">{tu("Scale weight of the full consignment. Leave blank to size by volume alone.")}</span>
                            </label>
                        </div>

                        {ready && (
                            <div className="cb-result-card" role="status" aria-live="polite">
                                <ResultRow label={tu("Volume weight")} value={`${fmt(volumetric)} kg`} />
                                {hasActual && <ResultRow label={tu("Actual weight")} value={`${fmt(actual)} kg`} />}
                                <ResultRow label={tu("Chargeable weight")} value={`${fmt(chargeable)} kg (${byVolume ? 'volume' : 'weight'} rules)`} strong />
                                <div className="cb-result-badges">
                                    <span className="cb-chip">{tu("Typical transit:")}{' '}{lane.transit_days_min}–{lane.transit_days_max} days</span>
                                    <span className="cb-chip">{`1 m³ = ${fmt(lane.volumetric_divisor)} kg`}</span>
                                </div>
                            </div>
                        )}

                        <p className="cb-fine-print">{lanes.note}</p>
                    </form>
                </div>
            </section>

            <section className="cb-section cb-on-paper">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("What to do with this number")}
                        title={tu("Enter every quote conversation knowing the chargeable weight.")}
                        center
                    />
                    <div className="cb-card-grid">
                        <article className="cb-card">
                            <h3>{tu("Compare like for like")}</h3>
                            <p>{tu("Ask any forwarder to quote against the same chargeable weight and you compare rates, not wordings. Two quotes for the “same” 2 m³ can differ by the weight basis alone.")}</p>
                        </article>
                        <article className="cb-card">
                            <h3>{tu("Budget the freight honestly")}</h3>
                            <p>{tu("Chargeable weight × the rate per kg your company publishes is the freight line. Duties, clearing and delivery are separate — and the people moving cargo through Spanhaul see all of them on one record.")}</p>
                        </article>
                        <article className="cb-card">
                            <h3>{tu("Plan around cutoffs")}</h3>
                            <p>{tu("Air moves several times a week; sea loads to a published cutoff. The")}{' '}<Link href="/schedule">{tu("cutoff calendar")}</Link>{' '}{tu("shows what your company publishes — register early enough and a carton never misses its ship.")}</p>
                        </article>
                    </div>
                </div>
            </section>

            <SupportCta id="cta" marketing />
        </MarketingPage>
    );
}
