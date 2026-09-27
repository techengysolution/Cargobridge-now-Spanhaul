# The house voice

*Written 27 September 2026, at the owner's instruction:*

> I need you to keep the tone and language across all portals and public site,
> more professional and less casual.
> Clear → confident → operational → simple → professional.

That order is the ladder. A sentence that is not **clear** comes out, whatever
else it has. Then it must sound **confident** — no hedging, no maybes. Then it
must be **operational**: about the work, who does what, what happens next, not
about the company's feelings. Then **simple**: the short word, the short
sentence. Only then is it allowed to be **professional** in finish.

This document is the standard. `deploy/copy-tone.py` is its enforcement, and
`deploy/guardrails/11-house-voice.sh` runs it. The rules below are the floor;
the worked examples are the part that matters.


## The rules the machine enforces

| Rule | Say | Not |
| --- | --- | --- |
| No contractions | cannot, will not, do not | can't, won't, don't |
| No exclamation marks | Collected: YT7939342259138 | Collected: … Thank you! |
| No emoji or warning glyphs | Delayed — 12 days | ⚠ Delayed — 12 days |
| No casual words | request, ensure, notify, review | reach out, make sure, ping, take a look |
| No greetings in operational text | Package YT… was received at the China warehouse | Hi Joshua, your package… |
| The product is not a person | Ask about a shipment: … | Hi! I can help you track your package |
| No hedging | Cargo clears in 3–5 working days | It might clear in about 3–5 days |
| No thanks in service messages | Track: link | Thank you for using our service! |
| Chinese: formal register | 请输入您的 PIN 码 | 请输入你的 PIN 码 ／ 感谢注册！ |

Chinese mirrors the same register, not the English words: 您 throughout, no
friendly particles (啦／哦／呀), no ！, no shorthand symbols standing in for
words (use 与, not +; 不等于, not ≠).


## Worked examples from this pass

| Before | After | Why |
| --- | --- | --- |
| Your shipment should not be a mystery. | Every shipment, fully accounted for. | Confident beats coy. The first is a complaint; the second is a promise. |
| Tracking is public so you never have to chase an update. | Tracking is public: no update has to be requested. | Same fact, no accusation about the reader's habits. |
| First time here? Your shipping company can send you a private invitation link… | Your shipping company can send a private invitation link to set your PIN. | A question is not a heading. State the mechanism. |
| We couldn't find that package | No record found for that package | Not about us and our searching; about the record and the reader. |
| Hello :name, your package :tracking was received and verified at our China warehouse on :date. We will notify you when it is loaded. | Package :tracking was received and verified at the China warehouse on :date. An update follows when it is loaded. | Operational email/SMS lead with the fact. "We will notify you" is about us; "an update follows" is about the work. |
| Confirm receipt — customer gets SMS + in-app notification instantly. | Confirm receipt. The customer receives an SMS and an in-app notification immediately. | Staff instructions are sentences, not shorthand. |
| Record only what you physically see. Courier "delivered" ≠ warehouse verified. | Record only what is physically observed. A courier "delivered" scan does not replace warehouse verification. | A symbol is not a sentence in a manual. |
| Track your package in 10 seconds | Track a package in three steps | A time promise invites dispute; a step count is checkable. |
| This is sorted, thank you | Mark as resolved | The button names the action, not the relief. |
| Good news :name - customs has released your consignment | Customs has released consignment :reference. | "Good news" is the company congratulating itself. The fact is the news. |
| ⚠ :value1 — 12 :value3 (expected :aieta_avg_date) | :value1 — 12 :value3 (expected :aieta_avg_date) | Colour and wording already carry the urgency. |
| 感谢注册！开始之前，请点击… | 请先验证邮箱：点击我们发送到您邮箱的链接即可完成验证。 | Chinese formal register: no ！, the instruction leads. |


## Direction, not decoration

The reader is doing a job: a warehouse clerk receiving fifty cartons, an
importer checking whether the goods will clear before Friday, a director
auditing a company's records. Write for the job.

- **Lead with the fact.** Then the consequence, then the action, then the link.
  In SMS, the fact and the link only.
- **One voice, three channels.** Email, SMS and the portal say the same thing in
  the same words; the screen shows more of the record, it does not speak
  differently.
- **No hype anywhere, including marketing.** "One operating record" is a claim
  with evidence behind it; "game-changing" is not. Numbers, stages, roles and
  boundaries — those are the words that persuade an operator.
- **Capitals and punctuation.** Sentence case for headings and labels
  ("Package details", not "Package Details"). Full sentences end with a full
  stop. Section labels may stand without punctuation.
- **Address the reader as "you"; the company may say "we" only about things it
  actually does** ("We received the carton at the China warehouse"), never about
  its feelings.
- **Chinese is written, not translated.** 您, complete sentences, and the
  operational noun at the front (提货地点：, 重量：) rather than a弯弯绕绕 clause.

## Where to change copy

- Screen copy: the inline default in the `t()` / `tu()` call **and** the same
  key in `lang/en.json` (the fallback must say what the canonical English says;
  a missing translation otherwise resurrects the old wording).
- Chinese: `lang/zh.json`, key for key.
- Notifications: `lang/en.json` under `notifications.*` (message body) and
  `notifications.*.sms_*` (text message). SMS stay under 160 characters where
  possible; never drop the tracking number or the link to reach that.
- Print documents: `resources/views/print/*.blade.php`.

## Editing safely

Short words are data. `'freight'` is a method value, an array key and a
translation key as well as a label — on 27 September a blanket replace of
`freight` → `Freight` renamed a config value to `Freight.techengysolutions.com`
and array keys to `$estimate['Freight']`. That was caught and reverted; this
note is why the rule exists.

- Replace **whole sentences**, or replace a named translation key's value.
- Never sed a single word across the tree.
- After any copy change: `python3 deploy/copy-tone.py`, then build, then the
  guardrails, then the test bed (tests assert copy — a test failing on wording
  is the test asking to be updated deliberately, never quietly).
