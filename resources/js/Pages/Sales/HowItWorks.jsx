import { CheckList, MarketingPage, PageHero } from '@/Components/Marketing';
import { PublicMethodBadge, SectionHead, SupportCta, publicRoute, workflowReviewHref } from '@/Components/PublicSite';
import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeCheck,
    Landmark,
    PackageSearch,
    ScanLine,
    Ship,
    Truck,
} from 'lucide-react';

const steps = [
    {
        icon: PackageSearch,
        kicker: 'Step 1',
        title: 'Booking & tracking number',
        body: 'Your forwarder books the cargo and assigns the tracking number — usually the courier or container reference. It becomes the one ID every later step hangs on.',
        detail: 'Importers can also register an expected package before it ever leaves the supplier.',
    },
    {
        icon: ScanLine,
        kicker: 'Step 2',
        title: 'Marked cartons to the right warehouse',
        body: 'The importer sends the supplier the personalized shipping-mark block: warehouse address, their code, carton marks. A physical scan at receiving closes the loop — not a courier guess.',
        detail: 'Wrong-parcel incidents drop to arguments about a scan, not a phone tag marathon.',
    },
    {
        icon: Ship,
        kicker: 'Step 3',
        title: 'Consolidation, cutoffs and departure',
        body: 'Packages join a loading schedule against its cargo cutoff. Air consolidates on its rhythm; sea moves as LCL with per-shipment CBM. Cutoff, loading and departure all land on the same record importers already read.',
        detail: 'Missed-cutoff warnings go out before the truck does, not after.',
    },
    {
        icon: Landmark,
        kicker: 'Step 4',
        title: 'Arrival, clearing and charges',
        body: 'At Tema the status moves honestly through arrival and clearing while the confirmed bill sits on the same shipment — charge, paid, outstanding, visible to both the China and Ghana desks.',
        detail: 'Bill reminders follow importers until it is paid; disputes attach to the exact package.',
    },
    {
        icon: Truck,
        kicker: 'Step 5',
        title: 'Ready for collection',
        body: 'Payment clear, the importer gets the ready-for-collection update with where and when to pick up. Completed stays on the record for the next time someone asks “where did that one end up”.',
        detail: 'Proof and handover notes live on the shipment, exportable any time.',
    },
];

export default function HowItWorks() {
    return (
        <MarketingPage
            active="marketing.how-it-works"
            routeName="marketing.how-it-works"
            title="How Spanhaul works, end to end"
            description="From booking to proof of collection: how a China-to-Ghana shipment moves through Spanhaul for the forwarder, the warehouse and the importer — five steps, one record."
        >
            <PageHero
                eyebrow="How it works"
                title="One record, from supplier mark to"
                highlight="proof of collection."
                lead="Spanhaul follows the five moments that decide whether a shipment feels calm or chaotic. Everyone — your two offices and the importer — reads the same page."
                actions={(
                    <>
                        <Link className="cb-btn cb-btn-gold" href={workflowReviewHref('how-hero')}>
                            Book a workflow review <ArrowRight size={17} />
                        </Link>
                        <Link className="cb-btn cb-btn-ghost-dark" href={publicRoute('marketing.calculator')}>
                            Size your next shipment
                        </Link>
                    </>
                )}
                aside={(
                    <div className="cb-quote-card">
                        <span className="cb-quote-kicker">What stays true</span>
                        <CheckList dark items={[
                            'Every status is entered by a named person or scan',
                            'Importers see only their own cargo',
                            'SMS + portal on every change — always',
                            'Charges confirm once and live on the shipment',
                        ]} />
                    </div>
                )}
            />

            <section className="cb-section cb-on-paper">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow="The five steps"
                        title="Where a shipment is, who owes what, what happens next."
                        lead="Each step updates the same record the importer already watches — no second system, no screenshot-forwarding in WhatsApp groups."
                        center
                    />
                    <div className="cb-card-grid">
                        {steps.map(({ icon: Icon, kicker, title, body, detail }) => (
                            <article className="cb-card" key={title}>
                                <div className="cb-card-icon gold"><Icon size={22} /></div>
                                <span className="cb-eyebrow">{kicker}</span>
                                <h3>{title}</h3>
                                <p>{body}</p>
                                <p><BadgeCheck size={15} /> {detail}</p>
                            </article>
                        ))}
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-white">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow="Air and sea"
                        title="Two lanes, one set of rules."
                        center
                    />
                    <div className="cb-card-grid">
                        <article className="cb-card">
                            <div className="cb-card-icon gold"><PublicMethodBadge method="air" /> <span className="cb-eyebrow">typical transit</span></div>
                            <h3>Air consolidation</h3>
                            <p>Guangzhou/Yiwu → Tema in roughly 5–9 days door-to-port. Chargeable weight: the greater of actual weight or 1 m³ = 167 kg.</p>
                            <p>Cutoffs run several times a week; late cartons miss the flight, not the tracking.</p>
                        </article>
                        <article className="cb-card">
                            <div className="cb-card-icon gold"><PublicMethodBadge method="sea" /> <span className="cb-eyebrow">typical transit</span></div>
                            <h3>Sea (LCL container)</h3>
                            <p>Roughly 32–42 days door-to-port with weekly cutoffs. Chargeable: the greater of actual weight or 1 m³ = 1000 kg.</p>
                            <p>Consolidation bills follow the container: one confirmed total, per-importer share.</p>
                        </article>
                    </div>
                </div>
            </section>

            <SupportCta id="cta" marketing />
        </MarketingPage>
    );
}
