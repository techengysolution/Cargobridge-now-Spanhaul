# Requirements for China-to-Ghana Shipping Communication Prototype

**Document type:** Product Requirements Document (PRD)  
**Version:** 1.0  
**Date:** 17 August 2026  
**Prototype type:** Responsive, functional web application  

## 1. Product Summary

The product is a shipment visibility and communication platform for logistics companies transporting goods from China to Ghana. It allows customers to register expected packages using Chinese domestic tracking numbers, enables warehouse employees to confirm physical receipt, and automatically sends shipment updates through WhatsApp and email.

The prototype must demonstrate the complete journey of a package—from customer registration through warehouse receipt, shipment batching, departure, arrival in Ghana, and final collection or delivery.

## 2. Problem Statement

China-to-Ghana shipping companies often manage packages and customer communication through spreadsheets, handwritten records, WhatsApp chats, and manual phone calls. This creates:

- Delayed or missing warehouse-receipt confirmations
- Confusion between courier delivery and warehouse verification
- Repeated customer enquiries
- Difficulty matching packages to customers
- Disputes involving suppliers, customers, and warehouse employees
- Inconsistent shipment updates
- Loss of trust and customers

## 3. Prototype Objectives

The prototype must prove that the platform can:

1. Register customers and their expected packages.
2. Match a package to a customer using its tracking number.
3. Record physical receipt at the China warehouse.
4. Group packages into an air or sea shipment batch.
5. maintain a shipment-status history.
6. Trigger automatic WhatsApp and email notifications.
7. Give customers a simple tracking page.
8. Let staff identify packages that cannot be matched.
9. Update every customer in a shipment batch through one operational action.

## 4. Prototype Scope

### 4.1 Included

- Responsive web application
- Staff authentication
- Customer records
- Package pre-registration
- China warehouse receiving screen
- Barcode/QR or manual tracking-number entry
- Package weight, dimensions, condition, and photographs
- Air and sea shipping methods
- Shipment-batch management
- Package and batch status updates
- Customer-facing tracking page
- WhatsApp and email notification integration or test-mode simulation
- Notification log
- Basic dashboard and reports
- Multi-company-ready database structure, even if the prototype demonstrates only one company

### 4.2 Not required for the first prototype

- Full accounting system
- Online payment processing
- Automatic customs calculations
- Live vessel or flight tracking
- Native Android or iOS applications
- Supplier marketplace integrations
- Route optimization
- Driver management
- Advanced inventory management
- Direct integration with every Chinese domestic courier
- Production-level multi-language translation

These may be added after prototype validation.

## 5. User Roles

### 5.1 System Administrator

Can:

- Create and manage shipping-company accounts
- Configure status options and notification templates
- View all system activity
- Manage integrations

### 5.2 Company Administrator

Can:

- Manage company profile, logo, offices, and warehouses
- Add or disable employees
- View all customers, packages, batches, and notifications
- Configure communication templates
- Access reports

### 5.3 China Warehouse Employee

Can:

- Search or scan a tracking number
- Receive and verify a package
- Record package details
- Upload package photographs
- Flag damaged, incomplete, prohibited, or unidentified packages
- Assign packages to a shipment batch

### 5.4 Ghana Operations Employee

Can:

- View incoming shipment batches
- Update arrival and customs statuses
- Record charges or balances for information purposes
- Mark packages ready for collection or delivery
- Confirm collection or delivery

### 5.5 Customer

Can:

- Register an expected package
- Track packages without seeing internal staff information
- View shipment status and history
- View package photographs and recorded measurements where permitted
- Select WhatsApp, email, or both
- Report a problem

## 6. Core User Journeys

### 6.1 Customer registers an expected package

1. Customer opens the registration page.
2. Customer provides a Chinese courier tracking number.
3. Customer selects air or sea shipping.
4. Customer enters supplier, goods description, quantity, and optional invoice/photo.
5. System checks whether the tracking number already exists for that company.
6. System creates the package with the status **Package Expected**.
7. Customer receives registration confirmation.

### 6.2 Warehouse receives a registered package

1. Warehouse employee scans or enters the tracking number.
2. System finds the customer and expected-package record.
3. Employee records weight, dimensions, quantity, condition, and photos.
4. Employee confirms physical receipt.
5. Status changes to **Received and Verified at China Warehouse**.
6. System records the employee, date, time, and warehouse.
7. WhatsApp/email confirmation is triggered automatically.

### 6.3 Warehouse receives an unidentified package

1. Employee scans a tracking number that is not registered.
2. System creates an **Unidentified Package** record.
3. Employee records available package details and photographs.
4. Company staff can later search for and link the package to a customer.
5. Once linked, the customer receives a warehouse-receipt confirmation.

### 6.4 Staff creates a shipment batch

1. Employee creates an air or sea batch.
2. Employee enters batch reference, route, estimated loading date, and estimated departure date.
3. Eligible packages are selected and assigned to the batch.
4. Assigned customers receive a scheduling update.

### 6.5 Batch is loaded and departs

1. Authorized employee changes the batch status to **Loaded**.
2. All packages in the batch inherit the relevant status.
3. Notifications are queued for affected customers.
4. Employee changes the batch status to **Departed China**.
5. Departure date and optional flight/vessel reference are recorded.
6. Customers receive departure notifications.

### 6.6 Shipment arrives in Ghana

1. Ghana employee marks the batch **Arrived in Ghana**.
2. Customers receive an arrival update.
3. Batch progresses to **Customs Clearance in Progress**.
4. Individual packages are marked **Ready for Collection** or **Out for Delivery**.
5. Final collection or delivery is confirmed with a timestamp and employee record.

## 7. Status Model

### 7.1 Package statuses

- Package Expected
- Courier Marked as Delivered
- Received and Verified at China Warehouse
- Unidentified Package
- Discrepancy Reported
- Damaged Package
- Awaiting Consolidation
- Assigned to Shipment
- Loaded for Shipment
- Departed China
- In Transit
- Delayed
- Arrived in Ghana
- Customs Clearance in Progress
- Ready for Collection
- Out for Delivery
- Collected
- Delivered
- Cancelled

### 7.2 Batch statuses

- Draft
- Open for Package Assignment
- Scheduled
- Loading
- Loaded
- Departed China
- In Transit
- Delayed
- Arrived in Ghana
- Customs Clearance
- Released
- Closed

### 7.3 Important status rule

**Courier Marked as Delivered** and **Received and Verified at China Warehouse** must remain separate statuses. Courier data must never automatically create warehouse verification.

Every status change must create an immutable history entry containing:

- Previous status
- New status
- Date and time
- Employee or automated process responsible
- Location
- Optional note

## 8. Functional Requirements

### FR-01: Authentication and authorization

- Staff must log in securely.
- Access must be controlled by role and company.
- Users must not access another company’s records.
- The prototype may use password authentication; production should support stronger authentication.

### FR-02: Customer management

- Create, view, edit, search, and deactivate customers.
- Store customer code, full name, phone number, WhatsApp number, email, and preferred channel.
- Validate Ghana and international telephone numbers.
- Prevent accidental duplicate customers or warn staff about likely matches.

### FR-03: Package registration

- Register a unique tracking number under a shipping company.
- Capture shipping method, supplier, description, quantity, declared value, and notes.
- Support file or image attachment.
- Generate an internal package ID.
- Show a clear duplicate-tracking-number warning.

### FR-04: Warehouse receiving

- Search or scan by tracking number.
- Show customer and expected-package information immediately.
- Capture actual weight, dimensions, quantity received, condition, and warehouse location.
- Support one or more package photographs.
- Record the receiving employee and timestamp.
- Complete the common receiving action in as few steps as practical.

### FR-05: Exception management

- Create unidentified-package records.
- Flag damaged, incomplete, excess, prohibited, or mismatched goods.
- Add notes and evidence photographs.
- Link an unidentified package to a customer later.
- Keep an audit trail of corrections.

### FR-06: Shipment batches

- Create separate air and sea batches.
- Assign or remove eligible packages before departure.
- Record estimated and actual loading, departure, and arrival dates.
- Record flight, vessel, container, or voyage references where available.
- Display package count and total recorded weight.

### FR-07: Bulk status updates

- Changing a batch status must update all applicable packages.
- The system must avoid changing packages already completed or excluded.
- Staff must see the number of affected packages before confirming.
- Notifications must be generated for every affected customer.

### FR-08: Customer tracking

- Customer can track using an internal package ID or secure tracking link.
- Tracking view displays current status, key dates, shipping method, and customer-safe status history.
- It must not expose other customers, internal notes, employee names, or sensitive operational data.
- The page must work well on low-cost mobile devices.

### FR-09: Notifications

- Support WhatsApp and email.
- Trigger notifications for configured status events.
- Personalize messages using customer, package, batch, and date fields.
- Record queued, sent, delivered, read (where available), and failed states.
- Allow failed messages to be retried.
- Prevent duplicate notifications for the same event and channel.
- Allow staff to disable a particular notification where necessary.

### FR-10: Dashboard

Display at least:

- Packages expected
- Packages received today
- Unidentified packages
- Packages with discrepancies
- Packages awaiting shipment
- Active air batches
- Active sea batches
- Failed notifications
- Recently updated shipments

### FR-11: Search and filters

Staff must be able to search by:

- Chinese courier tracking number
- Internal package ID
- Customer name
- Customer code
- Phone number
- Batch reference

Filters should include status, shipping method, warehouse, batch, and date range.

### FR-12: Audit trail

The system must record important operations, including:

- Package creation and edits
- Warehouse receipt
- Package-customer linking
- Batch assignment and removal
- Status changes
- Notification attempts
- Delivery or collection confirmation

## 9. Notification Events

The prototype should demonstrate automatic messages for:

1. Expected package registered
2. Package received and verified at China warehouse
3. Package discrepancy or damage reported
4. Package assigned to shipment
5. Shipment loaded
6. Shipment departed China
7. Shipment delayed
8. Shipment arrived in Ghana
9. Package ready for collection
10. Package out for delivery
11. Package delivered or collected

### Example warehouse-receipt message

> Hello {{customer_name}}, your package with tracking number {{tracking_number}} was received and verified at our China warehouse on {{received_date}}. Recorded weight: {{weight}} kg. Shipping method: {{shipping_method}}. We will notify you when it is scheduled for shipment.

### Example departure message

> Good news! Shipment {{batch_reference}}, containing your package {{tracking_number}}, departed China on {{departure_date}}. We will continue to update you until it arrives in Ghana.

## 10. Required Screens

### Public/customer screens

1. Customer package-registration form
2. Registration-success page
3. Package tracking page
4. Customer package list or simple portal
5. Problem-report form

### Staff screens

1. Login
2. Operations dashboard
3. Customer list and customer details
4. Package list and package details
5. Fast warehouse receiving screen
6. Unidentified-packages queue
7. Exceptions/discrepancies queue
8. Shipment-batch list
9. Create/edit batch
10. Batch details and package assignment
11. Notification log
12. Staff and company settings
13. Notification-template settings

## 11. Minimum Data Model

### Company

- ID
- Name
- Logo
- Ghana office details
- China warehouse details
- Time zone
- Status

### User

- ID
- Company ID
- Name
- Email/phone
- Role
- Password hash or authentication reference
- Active status

### Customer

- ID
- Company ID
- Customer code
- Name
- Phone
- WhatsApp number
- Email
- Preferred notification channels
- Active status

### Package

- ID
- Company ID
- Customer ID, nullable for unidentified packages
- Internal package ID
- Courier tracking number
- Supplier
- Description
- Expected quantity
- Received quantity
- Shipping method
- Declared value and currency
- Actual weight
- Dimensions
- Condition
- Current status
- Warehouse location
- Batch ID, nullable
- Expected, received, and completion timestamps

### Package Photo/Attachment

- ID
- Package ID
- File reference
- Type
- Uploaded by
- Upload timestamp

### Shipment Batch

- ID
- Company ID
- Reference
- Method: air or sea
- Origin and destination
- Status
- Estimated and actual dates
- Flight/vessel/container references
- Notes

### Status History

- ID
- Company ID
- Package ID or batch ID
- Previous status
- New status
- Location
- Note
- Changed by
- Timestamp

### Notification

- ID
- Company ID
- Customer ID
- Package ID or batch ID
- Event type
- Channel
- Recipient
- Rendered message
- Provider reference
- Delivery status
- Attempt count
- Error message
- Created, sent, and delivered timestamps

## 12. Suggested Prototype Technology

The exact tools can change, but a practical implementation could use:

- **Frontend:** React or Next.js with a mobile-first interface
- **Backend:** Next.js API, Node.js/NestJS, Django, or Laravel
- **Database:** PostgreSQL
- **File storage:** S3-compatible object storage
- **WhatsApp:** Official WhatsApp Business Platform through Meta or an approved provider
- **Email:** Transactional email provider
- **Background jobs:** Queue for notifications and bulk updates
- **Barcode scanning:** Mobile-device camera scanning plus manual entry
- **Hosting:** Cloud environment with HTTPS, backups, and environment-variable secrets

For an early demonstration, WhatsApp and email can operate in **simulation mode**, showing generated messages and delivery statuses without sending real messages. A later pilot should use a real business sender and approved templates.

## 13. Non-Functional Requirements

### Performance

- Common pages should respond within approximately two seconds under prototype load.
- Tracking-number search should feel immediate.
- Bulk updates must run as background jobs when processing large batches.

### Mobile usability

- Warehouse and customer screens must be mobile-first.
- Buttons and scan actions must be usable with one hand.
- Forms should minimize typing.

### Reliability

- Notification retries must not create duplicates.
- Package status must not be lost if a notification provider fails.
- Batch updates should be transactional or recoverable.

### Security and privacy

- Use HTTPS.
- Hash passwords securely.
- Apply company-level data isolation.
- Use role-based authorization.
- Keep API credentials outside source code.
- Restrict public tracking information through secure links or verification.
- Maintain audit logs.
- Obtain customer consent for WhatsApp and email communication.

### Localization

- Store dates and times consistently and display them in the appropriate China or Ghana context.
- Use Ghana cedi and other currencies where necessary.
- Structure message templates so additional languages can be introduced later.

### Accessibility

- Use readable text sizes and sufficient color contrast.
- Do not communicate status using color alone.
- Provide labels for form controls and actionable error messages.

## 14. Prototype Acceptance Criteria

The prototype is ready for demonstration when all of the following can be completed:

1. A staff member creates a customer.
2. A customer or staff member registers an expected tracking number.
3. A warehouse employee scans or enters that number and finds the correct customer.
4. The employee records package details and confirms warehouse receipt.
5. A personalized WhatsApp/email message is generated automatically.
6. An unknown tracking number can be saved as an unidentified package and linked later.
7. Staff creates both an air batch and a sea batch.
8. Multiple packages can be assigned to a batch.
9. One batch-status update changes the applicable package statuses.
10. Notifications are generated for all affected customers without duplicates.
11. A customer can open a secure link and view the current status and history.
12. Ghana staff can mark a package ready for collection and then collected.
13. Every major action appears in the audit or status history.
14. Unauthorized users cannot view another company’s data.
15. The main workflows work on desktop and mobile screen sizes.

## 15. Recommended Demonstration Dataset

The demo should include:

- One shipping company
- One China warehouse and one Ghana office
- Five staff users across different roles
- At least 20 customers
- At least 40 packages
- Registered, unidentified, damaged, air, sea, in-transit, and completed examples
- One active air batch
- One active sea batch
- Successful, pending, and failed notification examples

## 16. Prototype Delivery Phases

### Phase 1: UX prototype

- User-flow diagrams
- Wireframes
- Clickable interface
- Review with warehouse employees and shipping-company management

### Phase 2: Functional core

- Authentication
- Customers and package registration
- Warehouse receiving
- Package search and status history
- Customer tracking page

### Phase 3: Shipment operations

- Air and sea batches
- Bulk assignment and status updates
- Ghana arrival and collection workflow

### Phase 4: Communication

- Message templates
- Notification queue and logs
- Email integration
- WhatsApp sandbox or production integration

### Phase 5: Pilot validation

- Test with one shipping company
- Train a small China and Ghana operations team
- Process controlled test packages
- Measure receiving time, message delivery, errors, and customer enquiries

## 17. Success Metrics for the Pilot

Track:

- Percentage of received packages matched immediately
- Average warehouse receiving time per package
- Percentage of status updates sent automatically
- WhatsApp/email delivery success rate
- Number of unidentified packages
- Time required to resolve unidentified packages
- Reduction in “Where are my goods?” enquiries
- Number of package disputes
- Customer satisfaction after delivery
- Staff adoption and number of manual workarounds

Suggested initial targets:

- At least 95% of pre-registered packages matched automatically
- Warehouse receipt confirmation generated within two minutes
- At least 95% successful notification delivery, excluding invalid customer contact details
- No duplicate customer notifications for the same event
- At least 50% reduction in routine status enquiries during the pilot

## 18. Decisions Needed Before Development

The project owner should confirm:

1. Whether customers require accounts or can use secure links only.
2. Whether WhatsApp sending will be live in the prototype or simulated.
3. Which employees can correct weight, status, and customer assignments.
4. Whether shipping prices and customer balances are included in the first version.
5. Whether package photos are visible to customers automatically.
6. Whether one tracking number can represent multiple physical cartons.
7. Whether consolidated customer shipments need a separate consolidation record.
8. Which Chinese courier services should be integrated first, if any.
9. Which message events are mandatory and which customers may disable.
10. The retention period for package photos, customer data, and audit logs.

## 19. Recommended First Build

For the fastest useful prototype, build these features first:

1. Staff login and role selection
2. Customer management
3. Expected-package registration
4. Fast warehouse receipt and photo capture
5. Unidentified-package handling
6. Air/sea batch creation and package assignment
7. Bulk shipment-status updates
8. Simulated WhatsApp/email notification center
9. Public secure tracking page
10. Complete package status history

This scope is sufficient to demonstrate the main business value to shipping companies before investing in production integrations and advanced operational features.
