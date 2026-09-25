import { CheckList, FaqList, MarketingPage, PageHero } from '@/Components/Marketing';
import { SectionHead, SupportCta, publicRoute, workflowReviewHref } from '@/Components/PublicSite';
import { Link } from '@inertiajs/react';
import { ArrowRight, Boxes, Building2, CheckCircle2, Compass, MessagesSquare, Users } from 'lucide-react';

const quoteFactors = [
    {
        icon: Boxes,
        title: tu("Operating volume"),
        body: tu("Your typical monthly package flow and the shape of air and sea consolidation work."),
    },
    {
        icon: Users,
        title: tu("Team and workflow"),
        body: tu("The roles, locations and handoffs your company needs to bring into one operating record."),
    },
    {
        icon: Compass,
        title: tu("Rollout requirements"),
        body: tu("Data preparation, warehouse setup, staff onboarding and the path for inviting importers."),
    },
];

const faq = [
    {
        question: 'Why is there no public price table?',
        answer: 'Spanhaul is quoted around the operation being implemented rather than presenting an unapproved one-size-fits-all figure. We first confirm volume, roles, rollout needs and the integrations that can safely be activated.',
    },
    {
        question: 'What is included in a proposal?',
        answer: 'A proposal sets out the agreed platform scope, onboarding approach, support arrangement and commercial terms. Nothing is treated as included based only on a website claim.',
    },
    {
        question: 'Does Spanhaul take a fee from importer payments?',
        answer: 'Spanhaul does not take a platform percentage from importer payments at launch. If online payment is activated, the payment provider may apply its own processing charges and settlement terms.',
    },
    {
        question: 'Can we start without online payments or WhatsApp?',
        answer: 'Yes. Core freight operations and the importer portal do not depend on either integration. Each external channel remains gated until its provider configuration and end-to-end acceptance checks are complete.',
    },
    {
        question: 'Can our operation be reviewed before you quote?',
        answer: 'Yes. That is the purpose of the demo request. Share your current process and expected volume, and the discussion can focus on the workflows and rollout relevant to your team.',
    },
];

function QuoteCard() {
    return (
        <div className="cb-quote-card">
            <span className="cb-quote-kicker">{tu("Tailored proposal")}</span>
            <h2>{tu("One clear commercial scope.")}</h2>
            <p>{tu("Built after we understand how your company receives, loads, moves and releases cargo.")}</p>
            <CheckList dark items={[
                tu("Confirmed platform scope"),
                tu("Agreed onboarding plan"),
                tu("Integration readiness separated clearly"),
                tu("No unapproved public price assumptions"),
            ]} />
        </div>
    );
}
import { tu } from '@/Hooks/useI18n';

export default function Pricing() {
    return (
        <MarketingPage
            active="marketing.pricing"
            title={tu("Tailored pricing for shipping companies")}
            description={tu("Request a tailored Spanhaul proposal based on your China–Ghana freight volume, team workflow and rollout requirements—without hidden public price assumptions.")}
            routeName="marketing.pricing"
        >
            <PageHero
                eyebrow={tu("Pricing")}
                title={tu("A quote shaped around")}
                highlight="how your freight operation works."
                lead="No invented tiers and no unapproved headline price. We first understand your package flow, staff roles and rollout needs, then define the commercial scope clearly."
                actions={(
                    <>
                        <Link className="cb-btn cb-btn-gold" href={workflowReviewHref('pricing-hero')}>{tu("Request a tailored quote")}{' '}<ArrowRight size={17} /></Link>
                        <Link className="cb-btn cb-btn-ghost-dark" href={publicRoute('marketing.companies')}>{tu("Explore the platform")}</Link>
                    </>
                )}
                aside={<QuoteCard />}
            />

            <section className="cb-section cb-on-paper">
                <div className="cb-shell">
                    <SectionHead
                        eyebrow={tu("How a quote is shaped")}
                        title={tu("The right questions come before the number.")}
                        lead="A useful proposal should reflect the work being brought into Spanhaul and the support needed to launch it responsibly."
                        center
                    />
                    <div className="cb-card-grid">
                        {quoteFactors.map(({ icon: Icon, title, body }) => (
                            <article className="cb-card" key={title}>
                                <div className="cb-card-icon gold"><Icon size={22} /></div>
                                <h3>{title}</h3>
                                <p>{body}</p>
                            </article>
                        ))}
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-white">
                <div className="cb-shell cb-pricing-included">
                    <div>
                        <SectionHead
                            eyebrow={tu("Platform foundation")}
                            title={tu("Start the conversation with the complete operating journey.")}
                            lead="The review covers the core capabilities your teams and importers need, then identifies any company-specific rollout work."
                        />
                        <Link className="cb-link" href={publicRoute('marketing.about')}>{tu("See the complete product journey")}{' '}<ArrowRight size={16} /></Link>
                    </div>
                    <div className="cb-included-panel">
                        <h3>{tu("Capabilities reviewed for your proposal")}</h3>
                        <CheckList items={[
                            tu("Company-isolated administration and role-based staff access"),
                            tu("Expected package registration and China warehouse verification"),
                            tu("Air and sea consolidation plus ordered milestone history"),
                            tu("Private importer accounts and public package tracking"),
                            tu("Personalized shipping marks and warehouse addresses"),
                            tu("Importer bills, payment visibility and operations reports"),
                            tu("Problem reporting, audit history and controlled support access"),
                        ]} />
                        <p className="cb-fine-print">{tu("Final inclusions and commercial terms are those written in your proposal.")}</p>
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-paper">
                <div className="cb-shell">
                    <SectionHead eyebrow={tu("From interest to proposal")} title={tu("A straightforward buying conversation.")} center />
                    <div className="cb-buying-steps">
                        {[
                            { n: '01', icon: MessagesSquare, title: tu("Share your operation"), body: tu("Tell us about your company, monthly flow and the tools your teams use today.") },
                            { n: '02', icon: Building2, title: tu("Review the workflow"), body: tu("Walk through China receiving, loading, Ghana operations, importer updates and billing.") },
                            { n: '03', icon: CheckCircle2, title: tu("Receive a clear proposal"), body: tu("Review the agreed scope, rollout approach and commercial terms before making a decision.") },
                        ].map(({ n, icon: Icon, title, body }) => (
                            <article className="cb-buying-step" key={n}>
                                <span>{n}</span><Icon size={23} />
                                <h3>{title}</h3>
                                <p>{body}</p>
                            </article>
                        ))}
                    </div>
                </div>
            </section>

            <section className="cb-section cb-on-white" id="faq">
                <div className="cb-shell cb-narrow">
                    <SectionHead eyebrow={tu("Pricing questions")} title={tu("Clarity before commitment.")} center />
                    <FaqList items={faq} />
                </div>
            </section>

            <SupportCta marketing />
        </MarketingPage>
    );
}
