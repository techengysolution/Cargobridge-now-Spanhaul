import { Bot, MessageCircle, Send, Sparkles, X, Trash2, AlertTriangle } from 'lucide-react';
import { useState, useRef, useEffect } from 'react';
import { t } from '@/Hooks/useI18n';

const MAX_QUESTIONS = 10;

export default function AiChatbot({ pkg }) {
    const [open, setOpen] = useState(false);
    const [messages, setMessages] = useState([
        { role: 'assistant', text: t('ai.chat.welcome', null, 'Ask about a shipment: where it is, when it arrives, or what to do next.') }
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

    const getAnswerHeuristic = (question) => {
        const q = question.toLowerCase();
        const status = String(pkg?.current_status || '').toLowerCase();
        const method = pkg?.shipping_method || 'air';
        const eta = pkg?.batch?.estimated_arrival_at ? new Date(pkg.batch.estimated_arrival_at).toLocaleDateString() : null;

        if (q.includes('where') || q.includes('status') || q.includes('在哪') || q.includes('状态')) {
            if (status.includes('expected')) return t('ai.chat.answer_expected', null, `Your package ${pkg?.internal_id} is registered and expected at China warehouse. Your supplier has booked it but we haven't physically received it yet. Check with your shipping company for the courier number.`);
            if (status.includes('received') || status.includes('verified')) return t('ai.chat.answer_received', null, `Your package is verified in China warehouse (${pkg?.warehouse?.name || 'China Warehouse'}). It's waiting for next ${method} shipment. Next cutoff is in the Loading Dates. You'll get SMS when loaded.`);
            if (status.includes('loading') || status.includes('loaded') || status.includes('batch') || status.includes('assigned')) return t('ai.chat.answer_ready', null, `Your package is grouped in batch ${pkg?.batch?.reference || ''} and ready to ship. It's in loading stage — cutoff, loading, departure coming soon.`);
            if (status.includes('transit') || status.includes('departed')) return t('ai.chat.answer_transit', null, `Your package is in transit China → Ghana via ${method}. ${eta ? `Estimated arrival ${eta}.` : ''} Transit usually 7-12 days air, 35-45 days sea. No action needed now.`);
            if (status.includes('arrived') || status.includes('customs')) return t('ai.chat.answer_arrived', null, `Your package arrived Ghana and is in customs clearance. Next: Ready for collection. You'll get SMS with collection details. Bring tracking number + shipping mark ${pkg?.current_shipping_mark || ''}.`);
            if (status.includes('ready') || status.includes('collection')) return t('ai.chat.answer_ready_collect', null, `Your package is ready for collection! Bring ${pkg?.internal_id} and shipping mark ${pkg?.current_shipping_mark || ''} to Ghana warehouse. Check SMS for exact location.`);
            if (status.includes('delivered') || status.includes('collected')) return t('ai.chat.answer_delivered', null, `Your package was collected. If you didn't collect it, contact your shipping company with ${pkg?.internal_id}.`);
            return t('ai.chat.answer_generic_status', { status: pkg?.current_status }, `Current status: ${pkg?.current_status}. ${eta ? `ETA ${eta}.` : ''} Check journey timeline above for details.`);
        }
        if (q.includes('when') || q.includes('arrive') || q.includes('eta') || q.includes('多久') || q.includes('什么时候')) {
            if (eta) return t('ai.chat.answer_eta', { eta, method }, `Estimated arrival: ${eta} via ${method}. Air 7-12 days, sea 35-45 days after departure. You'll get SMS on each stage.`);
            return t('ai.chat.answer_eta_pending', null, 'ETA will be published when your shipping company confirms loading schedule and departure. Check Loading Dates in customer portal or ask your company.');
        }
        if (q.includes('collect') || q.includes('pickup') || q.includes('提货') || q.includes('取货') || q.includes('someone else')) {
            return t('ai.chat.answer_collect', null, 'Yes — share your tracking link (read-only). Collector needs tracking number + shipping mark (e.g. C-0042). No extra permission needed. Keep your PIN private. Use Share button above.');
        }
        if (q.includes('pay') || q.includes('bill') || q.includes('cost') || q.includes('多少钱') || q.includes('费用')) {
            return t('ai.chat.answer_bill', null, 'Bills appear in the customer portal when the company confirms charges. You’ll see charge, paid, outstanding. Pay online if enabled, or contact the company for manual payment.');
        }
        if (q.includes('sms') || q.includes('notif') || q.includes('短信') || q.includes('通知')) {
            return t('ai.chat.answer_sms', null, 'Check phone number correct in profile and communication consent given. Every update is also in customer portal — sign in with phone + PIN to see all updates even without SMS.');
        }
        if (q.includes('not found') || q.includes('找不到') || q.includes('no record')) {
            return t('ai.chat.answer_notfound', null, 'Check the spelling: tracking numbers are case-sensitive. A number issued in the last 2–4 hours may not yet be registered at the warehouse. If it is still not found after 24 hours, contact the shipping company with the supplier name and shipping mark. Shipping marks work in customer portal sign-in, not public tracking.');
        }
        if (q.includes('mark') || q.includes('唛头') || q.includes('shipping mark')) {
            return t('ai.chat.answer_mark', { mark: pkg?.current_shipping_mark || 'C-0042' }, `Shipping mark is your importer code on carton, e.g. ${pkg?.current_shipping_mark || 'C-0042'}. It helps warehouse match package to you. Find it on carton or invoice. Use it to sign in to customer portal (phone or mark + PIN), not public tracking for privacy.`);
        }
        if (q.includes('help') || q.includes('how') || q.includes('怎么') || q.includes('帮助')) {
            return t('ai.chat.answer_help', null, 'You can: 1) Check journey timeline above, 2) Open How to Track guide, 3) Sign in to customer portal for all shipments (phone or shipping mark like DCL(AMA-ACCRA-021) + PIN), 4) Contact company via email/phone below, 5) Use Share/Copy buttons to share with collector.');
        }
        return t('ai.chat.answer_default', null, `I can help with: Where is my package? When does it arrive? How to collect? How much to pay? Why not found? Try asking one of those, or open How to Track guide for full steps. Use Share button to share tracking link via WhatsApp.`);
    };

    const getAnswer = async (question) => {
        // Try Gemini if enabled on server
        try {
            const response = await fetch(route('tracking.chat'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    question,
                    package_id: pkg?.internal_id,
                    current_status: pkg?.current_status,
                    shipping_method: pkg?.shipping_method,
                    eta: pkg?.batch?.estimated_arrival_at ? new Date(pkg.batch.estimated_arrival_at).toLocaleDateString() : null,
                }),
            });
            const data = await response.json();
            if (response.ok && data.answer) {
                return data.answer;
            }
        } catch (e) {
            // fallback
        }
        return getAnswerHeuristic(question);
    };

    const send = async (e) => {
        e?.preventDefault();
        if (!input.trim() || loading) return;
        if (count >= MAX_QUESTIONS) {
            setMessages(m => [...m, { role: 'assistant', text: t('ai.chat.limit', null, `You've reached ${MAX_QUESTIONS} questions in this session. Refresh page to continue. Heuristic answers still work offline.`) }]);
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
            setMessages(m => [...m, { role: 'assistant', text: t('ai.chat.limit', null, `You've reached ${MAX_QUESTIONS} questions in this session. Refresh to continue.`) }]);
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
        setMessages([{ role: 'assistant', text: t('ai.chat.welcome', null, 'Ask about a shipment: where it is, when it arrives, or what to do next.') }]);
        setCount(0);
    };

    const quickQuestions = [
        t('ai.chat.q_where', null, 'Where is my package?'),
        t('ai.chat.q_when', null, 'When will it arrive?'),
        t('ai.chat.q_collect', null, 'How to collect?'),
        t('ai.chat.q_bill', null, 'How much to pay?'),
    ];

    if (!pkg) return null;

    return (
        <>
            {!open && (
                <button className="ai-chat-fab" onClick={() => setOpen(true)} aria-label={t('ai.chat.open', null, 'Open AI assistant')}>
                    <Bot size={20} /> <span>{t('ai.chat.fab', null, 'Ask AI')}</span> <Sparkles size={12} />
                </button>
            )}
            {open && (
                <div className="ai-chat-panel">
                    <div className="ai-chat-head">
                        <span className="ai-chat-title"><Bot size={18} /> {t('ai.chat.title', null, 'Tracking Assistant')} <small style={{marginLeft:6, background:'#C08A22', color:'#16212A', padding:'2px 6px', borderRadius:999, fontSize: 11}}>{t('ai.chat.prototype', null, 'Prototype')}</small></span>
                        <div style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
                            <small style={{ fontSize: 13, color: count >= MAX_QUESTIONS ? '#A33A32' : '#6F767D' }}>{count}/{MAX_QUESTIONS}</small>
                            <button className="ai-chat-close" onClick={clearChat} title={t('ai.chat.clear', null, 'Clear chat')}><Trash2 size={14} /></button>
                            <button className="ai-chat-close" onClick={() => setOpen(false)}><X size={16} /></button>
                        </div>
                    </div>
                    {count >= 8 && (
                        <div style={{ background: '#F5EBD9', borderBottom: '1px solid #C08A22', padding: '6px 10px', fontSize: 14.5, display: 'flex', gap: 6, alignItems: 'center' }}>
                            <AlertTriangle size={12} /> {count >= MAX_QUESTIONS ? t('ai.chat.limit_reached', null, 'Limit reached — refresh to continue') : t('ai.chat.limit_warning', { remaining: MAX_QUESTIONS - count }, `${MAX_QUESTIONS - count} questions left in this session`)}
                        </div>
                    )}
                    <div className="ai-chat-messages" ref={listRef}>
                        {messages.map((m, i) => (
                            <div key={i} className={`ai-msg ${m.role}`}>
                                {m.role === 'assistant' && <span className="ai-msg-avatar"><Bot size={14} /></span>}
                                <p>{m.text}</p>
                            </div>
                        ))}
                        {loading && <div className="ai-msg assistant"><span className="ai-msg-avatar"><Bot size={14} /></span><p>…</p></div>}
                    </div>
                    <div className="ai-chat-quick">
                        {quickQuestions.map((q, i) => (
                            <button key={i} onClick={() => askQuick(q)} disabled={loading || count >= MAX_QUESTIONS}>{q}</button>
                        ))}
                    </div>
                    <form className="ai-chat-input" onSubmit={send}>
                        <input value={input} onChange={e => setInput(e.target.value)} placeholder={count >= MAX_QUESTIONS ? t('ai.chat.limit_placeholder', null, 'Limit reached — refresh') : t('ai.chat.placeholder', null, 'Ask about your package…')} disabled={loading || count >= MAX_QUESTIONS} maxLength={500} />
                        <button type="submit" disabled={!input.trim() || loading || count >= MAX_QUESTIONS}><Send size={16} /></button>
                    </form>
                    <p className="ai-chat-footnote">{t('ai.chat.footnote', null, 'Heuristic AI — no external API. When AI_ENABLED=true, uses LLM with your package context. Max 10 questions/session, throttled 20/min server-side.')}</p>
                </div>
            )}
        </>
    );
}
