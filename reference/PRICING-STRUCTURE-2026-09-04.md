# Spanhaul Pricing Structure (v2) — Techengy Solutions
**Date:** 4 Sep 2026 · Supersedes v1 of this file.
**v2 changes:** no per-importer tiers (they overpriced micro-importers); no prescribed importer rate card (companies keep their own rates, e.g. $220/CBM). Pricing is now **pure usage**, small enough to disappear inside any company's existing rates — including companies whose whole book is parcels under 0.01 CBM.

Measured costs behind the numbers: SMS ≈ GHS 0.03–0.05/msg (Arkesel band), WhatsApp utility ≈ GHS 0.05–0.06/msg, server marginal ≈ 0 (existing host; a VPS only appears above ~1,000 importers).

---

## Part A — What Techengy charges shipping companies

### The model: no monthly minimum, pay for what moves
| Unit | Price | Techengy cost | Margin |
|---|---|---|---|
| Setup & onboarding (one-time: profile, warehouse blocks, marks, staff accounts, training call) | **GHS 1,500** once | staff time | — |
| Active shipment (a package record that reaches any stage, micro or full CBM) | **GHS 1.00** | ≈ GHS 0.05 | ~95% |
| SMS (status updates, OTP login codes, reminders) | **GHS 0.10** | ≈ GHS 0.04 | ~60% |
| WhatsApp message (only if the company opts importers in) | **GHS 0.20** | ≈ GHS 0.06 | ~70% |
| On-site / remote training session (optional) | **GHS 800** | staff time | — |

**Volume rebates on the shipment unit:** 2,000+ shipments/month → GHS 0.75; 5,000+ → GHS 0.50.
**Prepay:** top up usage credit annually, get **+10% credit**.
**No monthly minimum, no per-importer fee.** A brand-new 20-importer company pays only what it moves; a 5,000-shipment company gets the rebate.

### What typical companies actually pay per month
| Company shape | Shipments | Messages | Monthly bill |
|---|---|---|---|
| 100 micro importers (<0.01 CBM, ~2 parcels each) | 200 | ~1,400 SMS | **≈ GHS 340** |
| 100 mixed importers (micro + 0.2 CBM regulars) | 400 | ~4,000 SMS | **≈ GHS 800** |
| 100 standard importers (1–2 CBM, air+sea) | 500 | ~6,000 SMS | **≈ GHS 1,100** |

Compare v1: the same micro company would have paid GHS 350–750 in tiers *plus* been overpriced per head. v2 tracks real usage, so cost follows revenue.

---

## Part B — Companies keep their own rates; the cost folds in invisibly

Shipping companies already price their trade ($220/CBM sea, per-kg air, minimum charges). Spanhaul's job is to cost **so little per parcel** that each company folds it in its own way. The math, per parcel, at v2 prices:

| Importer archetype | Parcel freight value to the company* | Platform cost per parcel (1 shipment + ~7 SMS) | Cost as % |
|---|---|---|---|
| Micro <0.01 CBM (company applies a minimum charge) | GHS 30–100 | **GHS 1.70** | 2–6% |
| Small 0.2 CBM sea | ≈ GHS 500 | **GHS 1.70** | 0.3% |
| Standard 1 CBM sea | ≈ GHS 2,500 | **GHS 1.70** | 0.07% |
| Air 10 kg | ≈ GHS 1,070 | **GHS 1.70** | 0.16% |

\* at the company's own rates/minimums — the platform cost is the same GHS 1.70 either way.

### Three clean ways a company folds it in (their choice)
1. **Per-parcel digital service fee, GHS 2–5**, printed on the bill next to handling — the importer gets tracking + SMS + portal for less than one phone-call's airtime.
2. **Add $0.5–1 per CBM** (or +GHS 1–2 per kg air) into the existing rate — invisible at every band, fully covers micro parcels too because their minimum charge carries it.
3. **Raise the minimum charge by GHS 5** — micro-parcel companies recover 3× the platform cost without a visible new line.

Any of the three leaves the importer better off than the old world of "call the agent to ask where my cargo is."

### Honesty clause for sales conversations
Never sell "unlimited free messages." Say: *tracking, portal and updates cost us per message; we bill at GHS 0.10/SMS and you decide whether to show it or fold it in.* Companies respect math they can verify in their own delivery log.

---

## Why this is insignificant for both sides — the one-paragraph pitch
A micro parcel costs the shipping company GHS 1.70 in platform usage; they recover GHS 2–5 of it inside a fee they already charge. The importer pays at most a few cedi more per parcel for live SMS updates and a tracking link, and saves the airtime and queue of the old process. Techengy earns ~60–95% margin on metered units with zero credit risk (prepaid credit), and a company's bill scales exactly with how much cargo it moves — so no company, however small or however micro its book, ever pays for importers it doesn't serve.

### Before publishing
- Register sender ID **TECHENGY** (Arkesel) so the SMS unit is live.
- Set the rebate thresholds in the billing config once real volume data lands.
- Review the SMS unit price if aggregator rates move (it is cost + fixed margin by design).
