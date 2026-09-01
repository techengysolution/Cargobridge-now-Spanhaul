# What Spanhaul does — in plain language

Spanhaul is a shared platform for shipping companies that move goods from
China to Ghana (other routes later). Three kinds of people use it:
**importers** (the customers), **shipping company staff**, and **you, the
platform owner (Techengy)**. Each one sees only their own world.

---

## For importers

**Create a secure account from the company's invite.** Enter your name,
phone/WhatsApp number, city or location, and choose a personal PIN. Sign in
later with your phone number (or company shipping mark) and that PIN.

**Know exactly where to send your goods.** The portal shows one ready-to-copy
China warehouse block for each company: your personalized mark, the warehouse
contact number, the physical address, and your mark again at the bottom. Give
the whole block to your supplier; there is no placeholder to replace.

**Get your own mark, automatically.** For each company you use, the app gives
you a stable mark built from that company's receiver prefix, your first name,
your city/location and a unique number — for example `DCL(KOFI-ACCRA-042)`.
A different company gives you a different mark. Write it on every carton.

**Tell the company what is coming.** As soon as your supplier ships, you
register the expected package: tracking number, air or sea, what is inside,
how many cartons. No supplier details needed. The company then sees it as
"expected".

**Follow everything in one place.** All your packages from every company
linked to your phone number, with their current stage, weight, which shipment
they are on, and the estimated arrival in Ghana.

**The stages you will see:** registered → received & verified in China →
loaded for shipment → departed China → in transit → arrived Ghana → customs
clearance → ready for collection → delivered.

**See the cutoff dates.** Loading dates and cargo cutoffs published by the
company appear automatically, so you can get your goods in on time.

**Share tracking with anyone.** A public tracking page shows a package's
status to anyone who has the tracking number — without showing your name,
phone number or anything else personal.

**See the company's own brand.** Each company's logo and colours appear on
your pages, so you always know which company you are dealing with.

**Raise your hand when something is wrong.** Report a problem on any package
(missing, damaged, wrong quantity) straight from the portal.

**Automatic updates.** Every update appears in your app, newest first —
one per event, never doubled. WhatsApp will carry the same messages once it
is linked; nothing changes for you when that happens.

---

## For shipping companies

Three kinds of staff, each with their own tools: **company administrator**
(runs the account), **China warehouse** (receives the cargo in China) and
**Ghana operations** (handles the Ghana side).

### Receiving cargo in China

- See every package your importers registered, waiting as "expected".
- **Fast receive:** paste a whole packing list at once — tracking numbers and
  shipping marks in two columns — and the system receives everything it
  recognises.
- Receive single packages with real details: weight, dimensions, carton
  count, condition and photos.
- **Unidentified cargo:** cartons that arrive with no registration appear
  separately, and you match them to the right importer using the shipping
  mark written on the carton.

### Managing packages

- Search, filter by status, by air/sea, and by date; quick tabs for the
  common views.
- Tick many packages and act on them at once: move them to a new stage, add
  them to a shipment, assign them to an importer, or build a new shipment
  from what you ticked.
- Every row shows its dates (when registered, when received).

### Shipments and loading dates

- Build air or sea shipments, attach packages, and move the shipment through
  its journey: loading → loaded → departed China → in transit → arrived
  Ghana → customs → released → closed.
- Publish loading dates and cutoffs; your importers see them automatically.
- Revise or cancel a schedule when plans change.

### Charging by volume (consolidations)

- When several packages of one importer travel as one big parcel, tick them
  and press "Group as one".
- The system adds up the volume (CBM) from the carton dimensions. You set a
  rate per CBM and the importer is charged **once** for the whole group.
- Only packages of the same importer, at the same stage, can be grouped —
  different stages means different journeys. Ungrouping puts every package
  back on its own.

### Running the company account (administrator)

- Importers: add, correct, activate or deactivate; invite them with a public
  customer-host link that can be shared directly on WhatsApp.
- Staff: create logins for each role, reset passwords, disable or re-enable.
- Branding and warehouse details: upload the logo, pick the colour, configure
  the receiver prefix, China contact number and physical address. Spanhaul
  personalizes the importer copy block automatically.
- Notification log: every message the system sent or tried to send, with a
  retry for failed ones.
- Each company sees **only its own data. Always.**

---

## For you, the platform owner (Techengy)

- One control panel over every company, with a live health board: database
  reachable, WhatsApp connected, test-mode or live, login codes on or off
  screen, queue draining, failed jobs.
- Create companies, set their plan and staff allowance, correct their
  details, suspend or reactivate.
- See every staff account, every shipment and every package across all
  companies; search the whole platform by tracking number, mark, name, phone
  or company.
- Preview any staff screen or any importer portal exactly as that person
  sees it — and return with one click.
- Billing: set each company's subscription in **US dollars**, record payments
  (mobile money, bank transfer, cash), and see who is paid, due soon or
  overdue. Payments can be voided, never deleted, so the books always
  explain themselves.
- Reports: packages, shipments and new importers per company per month, plus
  the revenue and renewal picture, overdue accounts first.
- Activity log: who changed what, and when.
- WhatsApp connection page: plug in the Meta credentials, send a test
  message, and switch from test mode to live.

---

## Not live yet — the honest list

- **WhatsApp is in test mode.** Login codes show on screen. The remaining
  Meta steps (webhook pointed at spanhaul, payment method, test message, go
  live) are waiting on you.
- **Company-owned WhatsApp numbers** (Meta Tech Provider) — parked until the
  business registration certificate arrives.
- **Paystack payments** — agreed as the next step after this; not built yet.
- **Server housekeeping** — the scheduled job (cron) and automatic backups
  are not configured on DirectAdmin yet, and the latest update package
  (consolidations, dollars, one status vocabulary, importer-only
  registration, date columns, working filters) has not been applied yet.
