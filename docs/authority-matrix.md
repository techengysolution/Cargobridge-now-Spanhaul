# Who can do what — and what nobody may do

Two tables. The first is about the people who use Spanhaul; the second is about the developer, and it
is the one that keeps the live site up.

Written after the owner asked for *"safety measures that avoid petty errors happening again, even
when a new developer takes over"*. Paper does not enforce anything — `deploy/guardrails/` does — but
this is the intent every guard is protecting.

## 1. People and portals

| | Owner console (`control.`) | Staff portal (`spanhaul.`) | Importer (`track.`) | Clearing agent |
|---|---|---|---|---|
| **Role in the code** | `system_admin` | `company_admin`, `china_warehouse`, `ghana_operations` | customer account (phone-verified) | `clearing_agent` |
| **What it is for** | Running the business: companies, staff, money, health | Doing the work: receiving, packing lists, customs, collection | Watching their own cargo | Their customers' customs steps |
| **Packages** | Read, delete (with confirmation + audit) | Create, receive, scan, status, photos, assign to shipment | Register their own; edit only while `package_expected`; claim unowned cargo | Read, add customs steps |
| **Importers** | Create, edit, delete with their data | Create, edit, answer enquiries | Own record only | Their own customers only |
| **Money** | Rates, bills, payments, statements, refunds | Bills for their own company, own dollar rate | See own bills/statement, download | — |
| **Shipping companies** | Create, brand, delete | Belongs to one | Belongs to one | — |
| **Notifications** | Channels, templates, health | Triggered by their actions | Receive on their phone | Receive |
| **Never** | — | See another company's cargo or customers | See another importer's anything | See anything outside their assignment |

Cross-portal rules that exist in code and must stay: every staff query is scoped by `company_id`; an
importer is identified by phone, and the session key is `customer_phone_digits`; the public tracking
page shows a package only with its `secure_token`, never a guessable id.

**The one-browser rule:** the owner, and sometimes staff, hold all three portals in one browser at
the same time. Cross-domain logins must coexist. A 403 from a "wrong" portal is the failure to
eliminate — not something to work around by logging out.

## 2. The developer

Approved and expected, without asking first:

- reading the live database read-only, through a throwaway session, with customer data masked;
- running the test bed (`~/spanhaul-verify`);
- adding tests, guards, documentation, and probes under `deploy/probes/`;
- fixing a live bug behind a failing test or a probe that shows the bug;
- preparing changes in the workspace and pushing them (the deploy poller takes it from there).

Ask the owner first — always, in one plain sentence:

- changing what a screen *says* or *does* for users beyond the reported problem;
- deleting production data of any kind, including "empty", "test" or "duplicate" records;
- re-enabling Paystack or WhatsApp (both stay **off** until the owner says otherwise);
- anything touching DNS, email routing, or `authorized_keys`;
- expanding scope: "while I was in there I also…" is not a plan.

Never, in any circumstance:

- putting the live site offline, even briefly, even to fix it;
- committing `.env`, key material, or a token — the push key and the login key live in the workspace
  and are one command away from GitHub;
- `git add -A` (it commits 300–400 snapshot artefacts under `public/build` and strips the live
  webroot of assets) — stage explicit paths, always;
- deleting or "cleaning" `public/build` on the server: browsers holding an old page ask for the old
  hashed assets, and they are kept there on purpose;
- renaming anything `cargobridge_*`;
- forcing a push, or rewriting history;
- deploying untested front-end assets (`npm run build` first — `deploy/guardrails/01` refuses the
  commit otherwise).

## 3. What a change must carry

Before any change is called done, it needs all four:

1. **A stated rule** — one sentence: *"an importer can find a package by typing its number"*.
2. **Proof** — a test on the bed, a harness in `preview/`, or a probe against live data. Something
   that would have failed before the change and passes after.
3. **A guard** — whatever fails if the change is undone by accident next month, named in the commit
   message.
4. **A record** — an entry in `docs/errors-we-corrected-20260925.md` if it fixed something, a decision
   record if it chose between options, an audit section if it delivered something.

A change with none of the four is a rumour.
