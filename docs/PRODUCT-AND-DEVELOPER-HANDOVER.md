> ⚠️ **BACKGROUND ONLY — written 18 Aug 2026, before the Spanhaul rebrand.** Still the best
> description of the product plan, roles, data model and roadmap, but the name, domains and
> live-status details in it are out of date. `HANDOVER.md` is the current source of truth.

---

# CargoBridge Product Plan and Developer Handover

**Owner:** TechEngy Solutions  
**Product:** CargoBridge  
**Primary market:** Shipping goods from China to Ghana  
**Document purpose:** Product definition, technical handover, operating model, deployment guide, and forward roadmap for a new developer  
**Last updated:** 18 August 2026

---

## 1. Executive summary

CargoBridge is a multi-company shipment visibility and customer-communication platform for logistics businesses that move goods from China to Ghana.

The platform replaces spreadsheets, handwritten warehouse records, disconnected WhatsApp chats, and repeated customer phone calls. It provides one controlled package journey from customer pre-registration through China warehouse receipt, air or sea shipment, Ghana arrival, customs, collection, and delivery.

CargoBridge is owned and operated by TechEngy Solutions. Shipping companies are tenants on the platform. Each shipping company has its own staff, customers, packages, loading schedules, shipment batches, notifications, and audit history. Company data must remain isolated.

The product has three separate interfaces:

1. **Platform owner portal** — TechEngy Solutions manages all shipping-company accounts.
2. **Shipping staff portal** — company administrators, China warehouse staff, and Ghana operations staff receive role-specific tools.
3. **Customer portal** — customers register expected goods, see loading dates, follow packages, and report problems.

The intended production domains are:

- `control.techengysolutions.com` — TechEngy platform owner
- `staff.techengysolutions.com` — all shipping-company employees
- `track.techengysolutions.com` — customers and public tracking
- `cargo.techengysolutions.com` — legacy address redirecting to customer tracking; Meta webhook remains here initially

---

## 2. Business problem

China-to-Ghana shipping companies commonly operate with:

- Excel or Google Sheets
- handwritten warehouse books
- separate China and Ghana records
- customer WhatsApp groups and private chats
- manually typed package updates
- supplier screenshots and unstructured photos
- repeated “where are my goods?” enquiries

These practices cause:

- packages that cannot be matched to customers
- confusion between courier delivery and warehouse verification
- delayed or missing receipt confirmations
- disputes over weight, quantity, damage, and dates
- inconsistent shipment information
- duplicate customer messages
- poor oversight across branches and companies
- staff actions with no reliable audit trail

CargoBridge exists to make every package identifiable, every status change auditable, and every customer update consistent.

---

## 3. Product principles

### 3.1 Physical verification is authoritative

“Courier marked as delivered” must never automatically mean “received at China warehouse.” Warehouse staff must physically verify the package.

### 3.2 One operational action should update everyone affected

When a batch, container, or group of tracking numbers changes status, the system should update applicable packages and notify affected customers automatically.

### 3.3 Avoid notification floods

If one customer has several tracking numbers in the same shipment-status change, send one consolidated message listing that customer’s affected tracking numbers.

### 3.4 Customers need simple information

Customers should see plain-language statuses, loading dates, deadlines, and their own packages only. They should not see employee names, internal notes, other customers, provider errors, or operational secrets.

### 3.5 Shipping-company staff should not see platform complexity

Company employees must not see Meta tokens, webhook URLs, App Secrets, WABA IDs, infrastructure settings, or tenant-management controls.

### 3.6 The platform owner should have complete oversight

TechEngy Solutions can create, activate, suspend, inspect, and support every shipping company while maintaining an audit trail.

### 3.7 Every company is isolated

A user from Company A must never access Company B’s customers, packages, schedules, notifications, or attachments.

---

## 4. Users and responsibilities

## 4.1 TechEngy platform owner

Portal: `control.techengysolutions.com`

Capabilities:

- create shipping companies
- assign plans and staff limits
- activate or suspend company accounts
- create the first company administrator
- inspect company staff, customers, packages, shipments, and activity
- monitor platform-wide metrics
- configure platform integrations
- preview any staff interface through controlled support mode
- preview customer portals without exposing OTP codes
- monitor WhatsApp connections and delivery health
- maintain platform policies, security, and backups

The platform owner is not automatically a member of a shipping company.

## 4.2 Shipping-company administrator

Portal: `staff.techengysolutions.com`

Capabilities:

- manage company customers
- create staff accounts when company-level delegation is enabled
- register packages
- view all company packages and batches
- manage loading schedules
- monitor notification logs
- manage company profile and communication preferences
- view company reports
- resolve customer and package issues

## 4.3 China warehouse staff

Portal: `staff.techengysolutions.com`

Capabilities:

- search or scan Chinese courier tracking numbers
- match packages to expected records
- record physical weight, quantity, dimensions, condition, and location
- capture package photographs
- create unidentified-package records
- flag damaged, incomplete, prohibited, or mismatched goods
- create and publish loading schedules
- assign eligible packages to shipment batches
- update loading, departure, and China-side statuses

## 4.4 Ghana operations staff

Portal: `staff.techengysolutions.com`

Capabilities:

- see incoming shipment batches
- confirm arrival in Ghana
- update customs status
- mark packages ready for collection
- mark packages out for delivery
- confirm collection or delivery
- view customer-safe contact information needed for handover

They should not modify China warehouse receipt evidence.

## 4.5 Customer

Portal: `track.techengysolutions.com`

Capabilities:

- track a package without an account using an internal package ID or secure link
- sign in using a phone/WhatsApp one-time code when live OTP is enabled
- see only records linked to their verified phone number
- see packages across shipping companies using CargoBridge, when applicable
- register expected packages
- select air or sea shipping
- enter tracking number, description, and quantity
- see upcoming air/sea loading schedules and cargo cutoffs
- receive WhatsApp status updates
- report a package problem

The customer registration form must not ask for supplier information.

---

## 5. Portal and domain architecture

## 5.1 Owner portal

**Domain:** `control.techengysolutions.com`

Purpose: TechEngy’s multi-company control plane.

Only `system_admin` users may access owner routes.

## 5.2 Staff portal

**Domain:** `staff.techengysolutions.com`

Purpose: operational work for shipping-company employees.

The same login form is used by company administrators, China staff, and Ghana staff. CargoBridge selects the correct dashboard and navigation from the user’s role.

## 5.3 Customer portal

**Domain:** `track.techengysolutions.com`

Purpose: public tracking and passwordless customer access.

Public tracking remains available without sign-in. Full customer access uses a phone/WhatsApp code.

## 5.4 Legacy cargo domain

**Domain:** `cargo.techengysolutions.com`

Human visitors should be redirected to `track.techengysolutions.com`.

The existing Meta callback initially remains:

`https://cargo.techengysolutions.com/webhooks/whatsapp`

Changing that webhook URL is unnecessary during the subdomain migration.

## 5.5 Cross-subdomain sessions

Staff preview and customer preview require shared secure sessions.

Production configuration:

```env
SESSION_DOMAIN=.techengysolutions.com
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
```

Do not use a wildcard cookie outside `techengysolutions.com`.

---

## 6. Core package journey

## 6.1 Expected package registration

1. Customer or staff chooses the correct shipping company.
2. Customer enters Chinese courier tracking number.
3. Customer selects air or sea.
4. Customer enters goods description and quantity.
5. System checks uniqueness within that shipping company.
6. System generates an internal package ID and secure token.
7. Status becomes `package_expected`.
8. Registration confirmation is queued.

Customer-facing registration must not ask for supplier.

## 6.2 China warehouse receipt

1. Warehouse employee scans or enters the tracking number.
2. System finds the expected package and customer.
3. Employee records weight, dimensions, quantity, condition, location, and evidence.
4. Employee confirms physical receipt.
5. Status becomes `received_verified_china`.
6. Immutable history is created.
7. WhatsApp/email confirmation is generated.

## 6.3 Unidentified package

1. Tracking number is not found.
2. Warehouse employee records available details.
3. Status becomes `unidentified_package`.
4. Package enters an exception queue.
5. Staff later links it to a customer.
6. Linking creates history and customer notification.

## 6.4 Loading schedule

1. Company admin or China employee creates an air/sea schedule.
2. Enter route, cargo cutoff, loading date, departure, and estimated arrival.
3. Save as draft.
4. Publish once dates are confirmed.
5. Active consenting customers receive schedule information.
6. Customers see the schedule in their portal.
7. A reminder is generated approximately 24 hours before cargo cutoff.
8. Revised dates may be published with a new notification version.

## 6.5 Shipment batch

1. Staff creates an air or sea shipment batch.
2. Eligible packages are assigned.
3. Batch moves through scheduled, loading, loaded, departed, in transit, arrived, customs, released, and closed.
4. Applicable package statuses change with the batch.
5. Completed or excluded packages are not overwritten.

## 6.6 Consolidated bulk notification

For every batch-status change:

1. Collect all affected packages.
2. Group packages by customer.
3. Build one message per customer/channel.
4. Include only that customer’s tracking numbers.
5. Record one idempotency key per customer, batch, status, and channel.
6. Queue delivery.

Example:

> Shipment AIR-2608-12 has departed China. Your affected tracking numbers are YT123, SF456, and ZTO789. Route: Guangzhou to Accra.

## 6.7 Ghana fulfilment

1. Ghana employee confirms arrival.
2. Status moves to customs.
3. Package becomes ready for collection or out for delivery.
4. Collection/delivery is confirmed with timestamp and staff record.
5. Final notification is generated.

---

## 7. Status model

## 7.1 Package statuses

- `package_expected`
- `courier_marked_delivered`
- `received_verified_china`
- `unidentified_package`
- `discrepancy_reported`
- `damaged_package`
- `awaiting_consolidation`
- `assigned_to_shipment`
- `loaded_for_shipment`
- `departed_china`
- `in_transit`
- `delayed`
- `arrived_ghana`
- `customs_clearance`
- `ready_for_collection`
- `out_for_delivery`
- `collected`
- `delivered`
- `cancelled`

## 7.2 Batch statuses

- `draft`
- `open_for_assignment`
- `scheduled`
- `loading`
- `loaded`
- `departed_china`
- `in_transit`
- `delayed`
- `arrived_ghana`
- `customs_clearance`
- `released`
- `closed`

## 7.3 Loading-schedule statuses

- `draft`
- `published`
- `loading`
- `completed`
- `cancelled`

Every operational status change must create immutable history.

---

## 8. Notification design

## 8.1 Supported channels

- WhatsApp Cloud API
- transactional email, planned/live provider pending

## 8.2 Required events

- expected package registered
- warehouse receipt verified
- discrepancy or damage reported
- package assigned to shipment
- batch loaded
- departed China
- delayed
- arrived Ghana
- customs update
- ready for collection
- out for delivery
- delivered or collected
- loading schedule published
- loading schedule revised
- cargo-cutoff reminder
- customer OTP login code

## 8.3 Delivery states

- `queued`
- `sent`
- `delivered`
- `read`
- `failed`

## 8.4 Duplicate prevention

Every outbound event uses a unique idempotency key. Queue retries must not create a second customer message for the same event and channel.

## 8.5 Queue processing

Notifications implement database-backed jobs. DirectAdmin should run Laravel’s scheduler once per minute. The scheduler drains queued jobs and exits, avoiding a permanent worker on shared hosting.

Suggested cron command, after confirming the actual PHP path:

```cron
* * * * * /usr/local/bin/php /home/techengy/domains/cargo.techengysolutions.com/app/artisan schedule:run >> /dev/null 2>&1
```

The exact PHP binary must be verified in DirectAdmin.

---

## 9. WhatsApp architecture

## 9.1 Current status

Implemented:

- direct Meta Cloud API service
- secure owner credential form
- Meta test sender connection
- `hello_world` test sending
- webhook verification
- HMAC signature validation using App Secret
- `messages` webhook processing
- sent/delivered/read/failed status updates
- webhook event deduplication
- database queue and retry job

Current operating mode:

- Meta test sender
- verified test recipients only
- temporary token
- live customer notifications disabled
- simulation mode remains enabled

Never commit Meta credentials to Git.

## 9.2 Production pilot

For a TechEngy Cargo pilot:

1. register a dedicated business phone number
2. create permanent system-user token
3. create approved authentication template
4. create approved utility template
5. add Meta payment method
6. configure DirectAdmin scheduler
7. send controlled test messages
8. activate live delivery

## 9.3 Future multi-company onboarding

Shipping companies should not see tokens, WABA IDs, App Secrets, Phone Number IDs, webhook URLs, or subscriptions.

The target onboarding is Meta Embedded Signup:

1. Company administrator clicks **Connect WhatsApp**.
2. Meta opens a secure popup.
3. Company signs into Meta directly.
4. Company selects or creates its WABA.
5. Company verifies its number.
6. Meta returns business-scoped credentials to CargoBridge.
7. CargoBridge stores encrypted company-specific configuration.
8. Webhook events are routed by WABA ID and Phone Number ID.

TechEngy Solutions must complete business verification, App Review, and advanced access for:

- `whatsapp_business_messaging`
- `whatsapp_business_management`

TechEngy is applying as the legal owner/operator of CargoBridge.

## 9.4 Required templates

### Authentication

Name: `cargobridge_login_code`  
Category: Authentication  
Language: `en_US`  
Recommended: security message, 10-minute expiry, Copy Code button

### Utility

Name: `shipment_update`  
Category: Utility  
Language: `en_US`  
Suggested body:

> CargoBridge shipment update: {{1}}

This single approved utility template may initially carry warehouse, batch, arrival, collection, and loading-schedule text. More specialized templates may be introduced later.

---

## 10. Technical architecture

## 10.1 Technology stack

- PHP 8.2+; live hosting currently PHP 8.4
- Laravel 12
- MySQL/MariaDB production database
- SQLite local/test database
- Inertia.js
- React 18
- Vite
- Tailwind base utilities plus custom CargoBridge CSS
- Lucide React icons
- database-backed queues, cache, and sessions
- DirectAdmin shared hosting
- Meta WhatsApp Cloud API

## 10.2 Repository

Private GitHub repository:

`https://github.com/techengysolution/cargobridge-platform`

Primary branch:

`main`

Do not commit generated deployment ZIPs or production secrets.

## 10.3 Important folders

```text
app/
├── Console/Commands/          scheduled operational commands
├── Http/Controllers/          owner, staff, customer, webhook controllers
├── Http/Middleware/           tenant and role authorization
├── Jobs/                      queued notification sending
├── Models/                    Eloquent data model
└── Services/                  workflows, WhatsApp, notifications, environment

database/
├── migrations/                schema history
└── seeders/                   local demonstration data only

resources/
├── css/                       product, production, and portal styles
└── js/
    ├── Components/
    ├── Layouts/               owner, staff, customer layouts
    └── Pages/                 Inertia React pages

routes/
├── web.php                    domain-separated HTTP routes
└── console.php                queue and reminder schedules

deploy/                        controlled one-time deployment/repair scripts

tests/Feature/                 security and workflow coverage
```

## 10.4 Key services

### `PackageWorkflowService`

- expected-package creation
- package receiving
- package transitions
- immutable status history
- package-level notifications

### `CustomerNotificationService`

- consolidated batch notifications
- loading-schedule announcements
- cargo-cutoff reminders
- per-customer/channel idempotency

### `WhatsAppCloudService`

- Meta Cloud API template sending
- phone normalization
- authentication template payloads
- utility template payloads
- App Secret proof
- API error handling

### `EnvironmentSettings`

- writes integration secrets to `.env`
- clears stale configuration cache
- must remain platform-owner-only

### `SendNotificationJob`

- queued WhatsApp delivery
- retry handling
- provider message ID storage
- failed-state recording

---

## 11. Multi-tenancy and authorization

## 11.1 Tenant isolation

Most company-owned models use `BelongsToCompany`.

The trait:

- assigns authenticated user company during creation
- adds a company global scope for company staff
- leaves platform-owner cross-company queries available when explicitly intended

Always review new models for tenant ownership.

## 11.2 Roles

- `system_admin`
- `company_admin`
- `china_warehouse`
- `ghana_operations`

## 11.3 Middleware

- `platform.owner`
- `company.staff`
- `staff.role`
- `customer.auth`

Do not rely only on hidden navigation. Every sensitive server route needs middleware or policy authorization.

## 11.4 Owner preview mode

The owner can preview a real staff or customer interface.

Staff preview:

- owner ID is stored in session
- authentication temporarily changes to selected staff account
- yellow preview banner remains visible
- return action restores owner identity

Customer preview:

- owner authentication remains active
- customer phone is attached to session
- customer portal shows preview banner
- exit action clears customer preview session

Preview mode must never be exposed to company staff.

---

## 12. Data model summary

### Company

Tenant identity, status, plan, staff limit, contact details, offices, settings.

### User

Platform owner or company staff with role, active state, company, login history.

### Customer

Company customer code, name, phone, WhatsApp, email, preferred channels, consent, login timestamp.

### CustomerAccessCode

Hashed OTP, expiry, attempts, used timestamp, company, customer, IP.

### Warehouse

Company warehouse/office, country, city, code, timezone.

### Package

Customer, company, tracking number, internal ID, secure token, method, description, quantity, dimensions, weight, condition, warehouse, batch, status, timestamps.

Supplier remains optional internal data but is not collected from customers.

### PackageAttachment

Package photos, documents, visibility, uploader, storage reference.

### ShipmentBatch

Air/sea batch, route, status, dates, flight/vessel/container references.

### LoadingSchedule

Upcoming air/sea cargo cutoff, loading, departure and arrival dates, publication status, customer note, notification version.

### StatusHistory

Immutable package or batch transition record.

### Notification

Customer, package/batch/schedule, event, channel, recipient, template, rendered text, provider reference, idempotency key, state and timestamps.

### WebhookEvent

Raw Meta webhook payload and deduplication event key.

### CustomerProblemReport

Customer issue, related package, resolution and staff record.

### AuditLog

Important before/after system changes, actor, tenant, IP and timestamp.

---

## 13. Security requirements

Mandatory:

- HTTPS everywhere
- `APP_DEBUG=false` in production
- credentials only in private `.env`
- shared session cookie limited to `.techengysolutions.com`
- strong passwords and login throttling
- customer OTP stored only as a hash
- OTP expires after 10 minutes
- maximum OTP attempts
- CSRF protection on browser forms
- Meta webhook HMAC verification
- tenant scoping on every company record
- public tracking payload excludes internal data
- no public staff registration
- no production seeding
- immutable status history
- notification idempotency
- database and file backups
- no tokens, private keys, customer exports, `.env`, logs, or database files in Git

Recommended next security work:

- two-factor authentication for owner and company admins
- owner audit screen
- policies for every model
- encrypted database storage for company-specific Meta tokens
- Content Security Policy refinement
- malware scanning for attachments
- rate limiting on public tracking and customer login
- signed customer tracking links
- automated backup restore test

---

## 14. Local development setup

Requirements:

- PHP 8.2+
- Composer 2
- Node.js LTS and npm
- SQLite for quick local setup, or MySQL

Commands:

```bash
cp .env.example .env
composer install
npm install
php artisan key:generate
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

For active frontend development:

```bash
npm run dev
```

Local portal domains may be configured as:

```env
PORTAL_OWNER_DOMAIN=control.localhost
PORTAL_STAFF_DOMAIN=staff.localhost
PORTAL_CUSTOMER_DOMAIN=track.localhost
PORTAL_LEGACY_DOMAIN=spanhaul.localhost
PORTAL_OLD_DOMAIN=cargo.localhost
SESSION_DOMAIN=
```

Keep `SESSION_DOMAIN` blank locally: Chromium rejects `.localhost` shared-domain cookies. Cross-subdomain owner previews therefore require a production-like parent domain for a true browser test. The local web server must accept these hostnames.

Demo accounts are created only by the local seeder. Never run the demonstration seeder in production.

---

## 15. Testing

Current automated coverage includes:

- staff authentication
- disabled public registration
- tenant isolation
- owner portal authorization
- company onboarding
- role-specific staff access
- owner staff preview and safe return
- owner customer preview
- customer OTP flow
- package registration
- warehouse receiving
- public tracking privacy
- batch status changes
- consolidated customer notifications
- loading schedules
- customer loading-date visibility
- removal of supplier from customer registration
- WhatsApp template request construction
- Meta webhook verification
- signed webhook status updates
- domain separation

Run:

```bash
php artisan test
npm run build
```

A release must not be deployed unless both pass.

---

## 16. Production hosting layout

Private app:

`/home/techengy/domains/cargo.techengysolutions.com/app`

Public folders:

```text
/home/techengy/domains/control.techengysolutions.com/public_html
/home/techengy/domains/staff.techengysolutions.com/public_html
/home/techengy/domains/track.techengysolutions.com/public_html
/home/techengy/domains/cargo.techengysolutions.com/public_html
```

All public index files boot the same private Laravel application.

Each public folder contains the compiled `build` assets because browser requests resolve assets on the active portal host.

PHP version: 8.4.

---

## 17. Deployment process

1. Develop and test locally.
2. Run full test suite.
3. Run production Vite build.
4. Prepare release ZIP containing:
   - changed private app source
   - migrations
   - compiled build in each portal public directory
   - one-time release script
5. Upload ZIP with DirectAdmin File Manager.
6. Extract into the documented parent directory.
7. Run one-time release URL.
8. Release script:
   - verifies files
   - updates safe environment values
   - runs migrations with `--force`
   - clears stale caches
   - validates routes/assets
   - deletes itself
9. Test all portals.
10. Delete uploaded ZIP from server.
11. Commit source changes.
12. Push to private GitHub repository.

Never replace or delete production `.env`, customer uploads, or the database during a normal release.

---

## 18. Backup strategy

## 18.1 Source backup

Private GitHub repository on `main`.

## 18.2 Production database backup

Configure DirectAdmin daily MySQL backup.

Suggested retention:

- daily: 14 days
- weekly: 8 weeks
- monthly: 12 months

## 18.3 File backup

Back up:

- `storage/app/public`
- production `.env`
- uploaded photos/documents
- relevant DirectAdmin domain configuration

## 18.4 Restore testing

At least quarterly:

1. restore backup to a non-production database
2. verify customer/package counts
3. verify attachment availability
4. verify owner login
5. document restore duration and issues

A backup that has never been restored is not considered proven.

---

## 19. Current live-state notes

- Current live application is under `cargo.techengysolutions.com`.
- Multi-portal owner/staff/customer architecture is implemented in source.
- Separate subdomain deployment is the current release objective.
- Meta test WhatsApp sender is connected.
- `hello_world` message sending succeeded.
- Webhook callback is verified.
- `messages` webhook test succeeded.
- Live customer WhatsApp delivery remains disabled.
- Production WhatsApp number, permanent token, templates, payment setup, and Tech Provider approval remain pending.
- Loading schedules, consolidated batch notifications, and customer supplier-field removal are implemented in source.

---

## 20. Known limitations and required next work

### Immediate

- finish deployment to the three new subdomains
- configure SSL for control, staff, and track
- verify cross-subdomain sessions
- update GitHub after subdomain release
- configure DirectAdmin scheduler cron
- complete loading-schedule UI validation in production
- ensure current WhatsApp credentials remain intact during subdomain release

### WhatsApp pilot

- permanent system-user token
- dedicated TechEngy sender number
- approved `cargobridge_login_code`
- approved `shipment_update`
- payment method
- live test with controlled customers
- webhook delivery/read verification

### Multi-company WhatsApp

- Tech Provider onboarding
- business verification using TechEngy legal documents
- advanced permission App Review
- privacy-policy page
- data-deletion callback and instructions
- Embedded Signup UI
- encrypted company-specific token storage
- tenant-specific webhook routing

### Operational gaps

- full package-to-batch assignment interface
- package photograph upload and customer visibility rules
- unidentified-package linking interface
- discrepancy-resolution workflow
- individual collection/delivery confirmation evidence
- staff management delegated to company admins
- advanced audit log viewer
- exportable reports
- email provider
- background backup monitoring

---

## 21. Recommended roadmap

## Phase A — Stable pilot

- three portal domains
- owner/company/customer role tests
- loading schedules
- batch assignment
- status history
- simulated notifications
- controlled TechEngy package journey

## Phase B — Live TechEngy WhatsApp

- production sender
- permanent token
- templates
- scheduler
- OTP login
- customer delivery status

## Phase C — First external shipping company

- assisted company onboarding
- company branding
- staff training
- company-specific sender setup performed by TechEngy
- usage monitoring

## Phase D — Self-service multi-company onboarding

- Tech Provider approval
- Embedded Signup
- company-specific credentials
- automated template provisioning
- company billing/subscription logic

## Phase E — Production hardening

- 2FA
- restore-tested backups
- file scanning
- audit dashboard
- monitoring and alerts
- queue failure dashboard
- data retention policy
- privacy and terms
- performance testing

---

## 22. Pilot success metrics

- at least 95% of pre-registered packages matched automatically
- warehouse confirmation generated within two minutes
- no duplicate notifications for one event/channel
- at least 95% WhatsApp delivery excluding invalid numbers
- reduction in routine status enquiries by at least 50%
- unidentified packages resolved faster
- all batch changes produce complete status history
- no cross-company data exposure
- staff complete common mobile workflows without desktop assistance

---

## 23. Definition of done for major features

A feature is complete only when:

- server-side authorization exists
- tenant isolation is tested
- mobile interface works
- validation errors are clear
- audit/history entry is created where relevant
- notifications are idempotent
- automated tests exist
- production build succeeds
- deployment path is documented
- no secret is committed
- owner/staff/customer visibility is reviewed

---

## 24. New developer first-week checklist

### Day 1

- read this document and the original PRD
- clone private repository
- inspect branches and latest commit
- set up local environment
- run tests and production build

### Day 2

- study models, `BelongsToCompany`, middleware, and domain routes
- trace expected-package and warehouse-receipt workflows
- review public tracking privacy

### Day 3

- study batch transition and consolidated notification services
- study loading schedule publication/reminder flow
- inspect queue and idempotency behavior

### Day 4

- study owner support preview and return flow
- study WhatsApp service and webhook signature verification
- review environment secret update path

### Day 5

- review DirectAdmin layout and release scripts
- prepare a non-production release rehearsal
- document risks before changing production

The developer should not modify production before completing local tests and understanding tenant scoping.

---

## 25. Non-negotiable warnings

- Never commit `.env`.
- Never paste Meta tokens into tickets, GitHub issues, screenshots, or chat.
- Never run `migrate:fresh` on production.
- Never run the demo seeder on production.
- Never remove company scopes to “fix” missing data without authorization review.
- Never equate courier delivery with physical warehouse verification.
- Never notify one customer with another customer’s tracking number.
- Never activate live WhatsApp before templates, payment, scheduler, and test recipients are confirmed.
- Never expose the private app directory under public web roots.
- Never delete production uploads during deployment.

---

## 26. Handover package

A new developer should receive:

- access to the private GitHub repository
- this handover document
- original PRD
- DirectAdmin account with least-privilege access
- non-production database credentials
- Meta developer role without exposing another person’s password
- current domain/DNS inventory
- template names and approval status
- release checklist
- backup and restore instructions
- list of known production issues
- contact for business decisions

Production secrets should be transferred through a password manager, not email, Git, screenshots, or messaging threads.
