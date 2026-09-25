import { Bot, MessageCircle, Send, Sparkles, X, Trash2, AlertTriangle } from 'lucide-react';
import { useState, useRef, useEffect } from 'react';
import { t } from '@/Hooks/useI18n';

const MAX_QUESTIONS = 10;

export default function CustomerAiChatbot({ packages = [], metrics = {}, customer = {}, companies = [] }) {
    const [open, setOpen] = useState(false);
    const [messages, setMessages] = useState([
        { role: 'assistant', text: t('customer.ai.welcome', null, 'Hi! I’m your shipment assistant. Ask me where your packages are, when they arrive, how to collect, or how billing works — I know your packages in this portal.') }
    ]);
    const [input, setInput] = useState('');
    const [loading, setLoading] = useState(false);
    const [count, setCount] = useState(0);
    const listRef = useRef(null);

    useEffect(() => {
        if (listRef.current) {
            listRef.current.scrollTop = listRef.current.scrollHeight;
        }
    }, [messages, open]);

    const packageSummary = () => {
        if (!packages.length) return 'No packages registered yet.';
        const active = packages.filter(p => !['delivered','collected','cancelled'].includes(p.current_status)).length;
        const ready = packages.filter(p => p.current_status === 'ready_for_collection').length;
        const expected = packages.filter(p => p.current_status === 'package_expected').length;
        const noun = packages.length === 1 ? 'package' : 'packages';
        const readyLabel = ready === 1 ? 'ready for collection' : 'ready for collection';
        const expectedLabel = expected === 1 ? 'expected in China' : 'expected in China';
        return `You have ${packages.length} ${noun}: ${active} active, ${ready} ${readyLabel}, ${expected} ${expectedLabel}.`;
    };

    const getAnswerHeuristic = (question) => {
        const q = question.toLowerCase();
        const summary = packageSummary();

        /* Anything carrying a number is a question about one carton. The portal
           answers those from the records; if it could not, say so plainly rather
           than answering a different question. */
        const reference = (question.match(/[A-Za-z]{0,4}\d[\dA-Za-z-]{5,}/g) || [])
            .filter(t => /\d{6,}/.test(t))
            .sort((a, b) => b.length - a.length)[0];
        if (reference) {
            const needle = reference.toLowerCase();
            const match = packages.find(p => [p.courier_tracking_number, p.internal_package_id, p.shipping_mark]
                .some(v => (v || '').toString().toLowerCase().includes(needle)));
            if (match) {
                const received = match.received_at ? ` It was received at the China warehouse on ${new Date(match.received_at).toLocaleDateString()}.` : '';
                return `${match.internal_package_id || match.courier_tracking_number} is ${match.current_status.replace(/_/g, ' ')}.${received} Open it in Your packages for the full journey.`;
            }
            // Registering the number now claims a carton the warehouse has
            // already scanned, so the advice is worth acting on straight away.
            return `I can't find ${reference} in your packages. Register this number in your account — if the warehouse has already scanned the carton, it is linked to you at once; if not, it tells them to expect it. If you believe it has already arrived, contact your shipping company with this number.`;
        }
        if (q.includes('where') || q.includes('status') || q.includes('在哪') || q.includes('状态') || q.includes('my package')) {
            if (!packages.length) return t('customer.ai.no_packages', null, 'You have no packages yet. Register an expected package with the tracking number from your supplier, then I can track it.');
            const last = packages[0];
            return t('customer.ai.answer_where', { summary, id: last.internal_package_id || last.courier_tracking_number, status: last.current_status }, `${summary} Your latest: ${last.internal_package_id || last.courier_tracking_number} — status ${last.current_status}. Open it to see journey timeline. SMS and portal both update on each stage.`);
        }
        if (q.includes('when') || q.includes('arrive') || q.includes('eta') || q.includes('多久') || q.includes('什么时候') || q.includes('arrival')) {
            const withEta = packages.filter(p => p.batch?.estimated_arrival_at);
            if (withEta.length) {
                const eta = new Date(withEta[0].batch.estimated_arrival_at).toLocaleDateString();
                return t('customer.ai.answer_eta', { eta, count: withEta.length }, `Estimated arrival for ${withEta[0].batch.reference}: ${eta}. ${withEta.length} package(s) have ETA. Air 7-12 days, sea 35-45 days after departure. Check Upcoming loading dates section.`);
            }
            return t('customer.ai.answer_eta_pending', null, 'ETA appears when your shipping company confirms batch loading and departure. Check Upcoming loading dates for cargo cutoff, then batch assignment. You’ll get SMS when loaded and when in transit.');
        }
        if (q.includes('collect') || q.includes('pickup') || q.includes('提货') || q.includes('取货') || q.includes('someone else') || q.includes('share')) {
            return t('customer.ai.answer_collect', null, 'Ready for collection packages show in your dashboard. Bring tracking number + shipping mark (e.g. C-0042). You can share tracking link — it’s read-only, so someone else can collect with tracking + mark. No extra permission needed. Keep PIN private.');
        }
        if (q.includes('pay') || q.includes('bill') || q.includes('cost') || q.includes('多少钱') || q.includes('费用') || q.includes('charge')) {
            return t('customer.ai.answer_bill', null, 'Bills & payments shows confirmed bills only. Each bill: charge, paid, outstanding, status. If online payment is enabled for your company, the Pay button opens secure checkout. Both China and Ghana teams see the updated status after payment. Contact support if a bill looks wrong.');
        }
        if (q.includes('sms') || q.includes('notif') || q.includes('短信') || q.includes('通知') || q.includes('whatsapp')) {
            return t('customer.ai.answer_sms', null, 'Every update lands here and by SMS with tracking link ?q=TRACKING. SMS needs consent (you gave it on registration). WhatsApp adds itself automatically once Meta approves templates. Check phone number correct, and check Updates section here — it shows all 25 latest notifications even without SMS.');
        }
        if (q.includes('mark') || q.includes('唛头') || q.includes('shipping mark') || q.includes('address') || q.includes('where to send')) {
            const wh = companies.find(c => c.warehouse_address_block);
            if (wh) return t('customer.ai.answer_mark_address', { name: wh.name }, `Your personalized warehouse address for ${wh.name} is in "Where to send your goods" section. Give entire block to supplier and put mark (e.g. ${wh.shipping_mark || 'C-0042'}) on every carton. Copy full address button copies it.`);
            return t('customer.ai.answer_mark', null, 'Shipping mark is your importer code (e.g. C-0042 or DCL(AMA-ACCRA-021)) on every carton. It helps warehouse auto-match package to you. Find it in Where to send your goods section, or on your customer profile. Give full address block to supplier.');
        }
        if (q.includes('register') || q.includes('expected') || q.includes('add package') || q.includes('how to send')) {
            return t('customer.ai.answer_register', null, 'To register: tap Register expected package, choose shipping company if you have multiple, paste tracking number from under barcode (copy, don’t retype — 15 digits for Yunda, 14 vs 15 is common typo), add description, quantity, air/sea. Warehouse will then match scan to your registration. You can edit expected packages (pencil icon) to fix typo before warehouse receives.');
        }
        if (q.includes('edit') || q.includes('typo') || q.includes('fix') || q.includes('wrong number')) {
            return t('customer.ai.answer_edit', null, 'Tap pencil icon on expected packages to fix typo. Example: if label shows 435322492298732 (15 digits) but you saved 43522492298732 (14 digits), you missed a 3. Paste correct 15-digit number. Only expected packages editable — once warehouse verifies, it’s locked. History records your edit.');
        }
        if (q.includes('problem') || q.includes('help') || q.includes('怎么') || q.includes('帮助') || q.includes('report')) {
            return t('customer.ai.answer_help', null, 'You can: 1) Check Your packages list for status, 2) Open tracking link for journey, 3) Check Bills & payments, 4) Check Updates for SMS history, 5) Report a problem via Report problem button (shipping team gets it), 6) Ask me specifics like "Where is CGH-001?" or "How to pay bill?"');
        }
        return t('customer.ai.answer_default', { summary }, `${summary} I can help with: Where is my package? When does it arrive? How to collect? How much to pay? Where to send goods? How to register? Ask one of those, or tap quick buttons below.`);
    };

    const getAnswer = async (question) => {
        try {
            const response = await fetch(route('customer.chat'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    question,
                    packages_count: packages.length,
                    metrics,
                }),
            });
            const data = await response.json();
            if (response.ok && data.answer) {
                return data.answer;
            }
        } catch (e) {
            // fallback to heuristic
        }
        return getAnswerHeuristic(question);
    };

    const send = async (e) => {
        e?.preventDefault();
        if (!input.trim() || loading) return;
        if (count >= MAX_QUESTIONS) {
            setMessages(m => [...m, { role: 'assistant', text: t('customer.ai.limit', null, `You've reached ${MAX_QUESTIONS} questions in this session. Refresh page to continue.`) }]);
            return;
        }
        const userText = input.trim();
        setMessages(m => [...m, { role: 'user', text: userText }]);
        setInput('');
        setLoading(true);
        setCount(c => c + 1);
        const answer = await getAnswer(userText);
        setMessages(m => [...m, { role: 'assistant', text: answer }]);
        setLoading(false);
    };

    const askQuick = async (q) => {
        if (count >= MAX_QUESTIONS) {
            setMessages(m => [...m, { role: 'assistant', text: t('customer.ai.limit', null, `You've reached ${MAX_QUESTIONS} questions in this session. Refresh to continue.`) }]);
            return;
        }
        setMessages(m => [...m, { role: 'user', text: q }]);
        setLoading(true);
        setCount(c => c + 1);
        const answer = await getAnswer(q);
        setMessages(m => [...m, { role: 'assistant', text: answer }]);
        setLoading(false);
    };

    const clearChat = () => {
        setMessages([{ role: 'assistant', text: t('customer.ai.welcome', null, 'Hi! I’m your shipment assistant. Ask me where your packages are, when they arrive, how to collect, or how billing works — I know your packages in this portal.') }]);
        setCount(0);
    };

    const quickQuestions = [
        t('customer.ai.q_where', null, 'Where are my packages?'),
        t('customer.ai.q_when', null, 'When will they arrive?'),
        t('customer.ai.q_collect', null, 'How to collect?'),
        t('customer.ai.q_bill', null, 'How billing works?'),
    ];

    return (
        <>
            {!open && (
                <button className="customer-ai-fab" onClick={() => setOpen(true)} aria-label={t('customer.ai.open', null, 'Open AI assistant')}>
                    <Bot size={20} /> <span>{t('customer.ai.fab', null, 'Ask AI')}</span> <Sparkles size={12} />
                </button>
            )}
            {open && (
                <div className="customer-ai-panel">
                    <div className="customer-ai-head">
                        <span className="customer-ai-title"><Bot size={18} /> {t('customer.ai.title', null, 'Shipment Assistant')} <small style={{marginLeft:6, background:'#C08A22', color:'#16212A', padding:'2px 6px', borderRadius:999, fontSize: 11}}>{t('customer.ai.prototype', null, 'Prototype')}</small></span>
                        <div style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
                            <small style={{ fontSize: 13, color: count >= MAX_QUESTIONS ? '#A33A32' : '#6F767D' }}>{count}/{MAX_QUESTIONS}</small>
                            <button className="customer-ai-close" onClick={clearChat} title={t('customer.ai.clear', null, 'Clear chat')}><Trash2 size={14} /></button>
                            <button className="customer-ai-close" onClick={() => setOpen(false)}><X size={16} /></button>
                        </div>
                    </div>
                    {count >= 8 && (
                        <div style={{ background: '#F8F0DD', borderBottom: '1px solid #C08A22', padding: '6px 10px', fontSize: 14.5, display: 'flex', gap: 6, alignItems: 'center' }}>
                            <AlertTriangle size={12} /> {count >= MAX_QUESTIONS ? t('customer.ai.limit_reached', null, 'Limit reached — refresh to continue') : t('customer.ai.limit_warning', { remaining: MAX_QUESTIONS - count }, `${MAX_QUESTIONS - count} questions left in this session`)}
                        </div>
                    )}
                    <div className="customer-ai-messages" ref={listRef}>
                        {messages.map((m, i) => (
                            <div key={i} className={`customer-ai-msg ${m.role}`}>
                                {m.role === 'assistant' && <span className="customer-ai-avatar"><Bot size={14} /></span>}
                                <p>{m.text}</p>
                            </div>
                        ))}
                        {loading && <div className="customer-ai-msg assistant"><span className="customer-ai-avatar"><Bot size={14} /></span><p>…</p></div>}
                    </div>
                    <div className="customer-ai-quick">
                        {quickQuestions.map((q, i) => (
                            <button key={i} onClick={() => askQuick(q)} disabled={loading || count >= MAX_QUESTIONS}>{q}</button>
                        ))}
                    </div>
                    <form className="customer-ai-input" onSubmit={send}>
                        <input value={input} onChange={e => setInput(e.target.value)} placeholder={count >= MAX_QUESTIONS ? t('customer.ai.limit_placeholder', null, 'Limit reached — refresh') : t('customer.ai.placeholder', null, 'Ask about your shipments…')} disabled={loading || count >= MAX_QUESTIONS} maxLength={500} />
                        <button type="submit" disabled={!input.trim() || loading || count >= MAX_QUESTIONS}><Send size={16} /></button>
                    </form>
                </div>
            )}
        </>
    );
}
