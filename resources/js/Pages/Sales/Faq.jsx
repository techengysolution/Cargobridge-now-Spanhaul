import { FaqList, MarketingPage, PageHero } from '@/Components/Marketing';
import { SectionHead, SupportCta, workflowReviewHref } from '@/Components/PublicSite';
import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { tu } from '@/Hooks/useI18n';

export default function Faq({ groups = [] }) {
    const flat = groups.flatMap((group) => group.items);

    // FAQPage JSON-LD is generated from the SAME server-provided array the
    // page renders, so structured data can never drift from visible answers
    // (Google's one hard rule for FAQ schema).
    const schema = {
        '@context': 'https://schema.org',
        '@type': 'FAQPage',
        mainEntity: flat.map(({ question, answer }) => ({
            '@type': 'Question',
            name: question,
            acceptedAnswer: { '@type': 'Answer', text: answer },
        })),
    };

    return (
        <MarketingPage
            active="marketing.faq"
            routeName="marketing.faq"
            title={tu("Frequently asked questions")}
            description={tu("How Spanhaul tracking, billing, notifications and setup work for China-to-Ghana shipping companies and their importers — real answers, no signup wall.")}
            schema={schema}
        >
            <PageHero
                eyebrow={tu("Answers")}
                title={tu("The questions importers and forwarders")}
                highlight="actually ask us."
                lead="Everything below is how the platform behaves today — not a promise about v2. If your question is not here, the workflow review call covers it in minutes."
                actions={(
                    <Link className="cb-btn cb-btn-gold" href={workflowReviewHref('faq-hero')}>{tu("Ask the rest on a call")}{' '}<ArrowRight size={17} />
                    </Link>
                )}
                aside={(
                    <div className="cb-quote-card">
                        <span className="cb-quote-kicker">{tu("Jump to")}</span>
                        <ul>
                            {groups.map((group) => (
                                <li key={group.id}>
                                    <a href={`#${group.id}`}>{group.title}</a>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            />

            {groups.map((group) => (
                <section className="cb-section cb-on-white" id={group.id} key={group.id}>
                    <div className="cb-shell">
                        <SectionHead eyebrow={group.id.replaceAll('-', ' ')} title={group.title} center />
                        <FaqList items={group.items} />
                    </div>
                </section>
            ))}

            <SupportCta id="still-stuck" marketing />
        </MarketingPage>
    );
}
