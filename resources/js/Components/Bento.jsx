/* Shared bento building blocks for the staff and admin dashboards (spec:
   Bento UI Design System). One column on phones, two on tablets, four on
   desktop; 16px gaps; 16px radius; white tiles on #F7F9FC; status colours only. */

export const BENTO_CSS = `
.bn-grid{display:grid;grid-template-columns:1fr;gap:16px;background:#F7F9FC;padding:16px;border-radius:16px;}
.bn-tile{background:#FFFFFF;border:1px solid #E2E8F0;border-radius:16px;padding:20px;box-shadow:0 2px 4px rgba(0,0,0,.02);min-width:0;}
.bn-tint-amber{background:#FFFBEB;border-color:#FDE68A;}
.bn-tint-red{background:#FEF2F2;border-color:#FECACA;}
.bn-title{margin:0 0 14px;font-size:11px;font-weight:600;letter-spacing:.05em;text-transform:uppercase;color:#64748B;}
.bn-value{font-size:24px;font-weight:700;color:#0F172A;line-height:1.15;}
.bn-muted{font-size:13px;color:#64748B;margin-top:4px;}
.bn-row{display:flex;align-items:center;gap:10px;padding:12px 0;border-top:1px solid #EEF2F6;font-size:15px;color:#0F172A;}
.bn-row:first-of-type{border-top:0;padding-top:0;}
.bn-row-main{flex:1;min-width:0;}
.bn-row-main strong{display:block;font-size:14px;color:#0F172A;overflow-wrap:anywhere;}
.bn-row-main span{font-size:12px;color:#64748B;}
.bn-dot{width:8px;height:8px;border-radius:50%;flex:0 0 8px;}
.bn-dot-amber{background:#F59E0B;}
.bn-dot-red{background:#EF4444;}
.bn-dot-green{background:#10B981;}
.bn-dot-blue{background:#3B82F6;}
.bn-stats{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
.bn-stat{background:#F7F9FC;border-radius:12px;padding:14px;}
.bn-actions{display:grid;grid-template-columns:1fr;gap:10px;}
.bn-btn{display:flex;align-items:center;justify-content:center;gap:8px;min-height:52px;padding:0 16px;border-radius:12px;font-size:15px;font-weight:600;text-decoration:none;}
.bn-btn-primary{background:#3B82F6;color:#FFFFFF;}
.bn-btn-secondary{background:#FFFFFF;color:#1D4ED8;border:1px solid #CBD5E1;}
.bn-btn-small{min-height:40px;padding:0 12px;}
.bn-pipe{display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-top:1px solid #EEF2F6;font-size:15px;color:#0F172A;}
.bn-pipe:first-of-type{border-top:0;}
.bn-pipe b{font-size:18px;color:#0F172A;}
.bn-icon{vertical-align:-3px;margin-right:8px;}
.bn-empty{font-size:14px;color:#64748B;margin:0;}
.bn-link{color:#1D4ED8;font-size:14px;font-weight:600;text-decoration:none;}
@media (min-width:680px){
  .bn-grid{grid-template-columns:repeat(2,1fr);}
  .bn-actions{grid-template-columns:1fr 1fr;}
  .bn-span-2{grid-column:span 2;}
}
@media (min-width:1024px){
  .bn-grid{grid-template-columns:repeat(4,1fr);}
  .bn-span-2{grid-column:span 2;}
  .bn-span-4{grid-column:1 / -1;}
}
`;

/* A tile with a title. `tone` is 'amber' | 'red' | '' (tint only, never a fill). */
export function BentoTile({ title, tone = '', span = 0, className = '', children }) {
    const tint = tone === 'red' ? 'bn-tint-red' : tone === 'amber' ? 'bn-tint-amber' : '';
    const spanClass = span === 4 ? 'bn-span-4' : span === 2 ? 'bn-span-2' : '';
    return (
        <section className={`bn-tile ${spanClass} ${tint} ${className}`}>
            {title && <h2 className="bn-title">{title}</h2>}
            {children}
        </section>
    );
}

/* One figure in a 2x2 stats grid. */
export function BentoStat({ value, label }) {
    return (
        <div className="bn-stat">
            <span className="bn-value">{value}</span>
            <div className="bn-muted">{label}</div>
        </div>
    );
}
