# Spanhaul three-portal audit

**Audit date:** 31 August 2026

**Portals:** customer/public tracking, staff operations, owner/control

**Release branch:** `main`

## Executive result

A full route, interface, workflow, responsive, authorization, tenant-isolation, and regression audit was completed across all three portals. Clear low-risk defects found during the audit were repaired in the release itself. No known release-blocking defect remains after final verification.

The audit covered 126 registered routes, 192 authenticated/public browser cases at four viewport widths, all seeded roles, and the complete China-to-Ghana package journey. The final automated backend suite passes 219 tests with 1,486 assertions. The interface regression checker passes 167 of 167 checks and resolves 152 links with no dead link.

## What was exercised

### Customer and public tracking

- Marketing, tracking-first-visit, valid internal ID, valid courier ID, secure tracking URL, and not-found states.
- Customer sign-in with PIN, preview OTP, first-time PIN setup, company invitation, dashboard, package detail, notifications, schedules, account switcher, and sign-out.
- Header, mobile logo, footer, legal pages, phone/email links, status language, support details, long IDs, empty states, validation, and mobile navigation.

### Staff operations

- Staff sign-in, password recovery/profile flows, dashboard, receiving desk, pasted packing lists, unidentified cargo, package inventory/detail, filters, date ranges, selection, bulk actions, CSV export, importer matching, consolidation, shipments, loading schedules, customer directory, notifications, team, company settings, warehouses, and sign-out.
- Company administrator, China warehouse, and Ghana operations roles were checked separately, including hidden controls and direct-request authorization.
- A real audit consignment was taken from expected-package registration through China receipt, shipment creation, loaded, departed China, in transit, arrived Ghana, customs clearance, released, closed, and customer ready-for-collection presentation.

### Owner/control

- Owner sign-in, dashboard/platform health, companies, company detail/edit, subscriptions and payments, all staff, all shipments, reports, platform search, activity log, WhatsApp configuration, staff preview, customer preview, return-to-owner flows, and sign-out.
- Company suspension, last-administrator protection, platform-owner protection, password reset, payment voiding, warehouse deactivation, and support-preview boundaries were tested.

### Responsive and accessibility checks

- Chromium browser crawl at 320×740, 360×800, 768×1024, and 1280×900.
- Root and element overflow, clipped controls, small targets, empty anchors/buttons, missing labels, dialog semantics, keyboard focus, Escape dismissal, focus restoration, responsive tables, long-content wrapping, console/page errors, failed requests, HTTP failures, and unexpected redirects.
- Shared modal behavior now supplies dialog semantics, title association, form-field-first focus, focus trapping, Escape dismissal, and restoration to the triggering control.

## Repairs included

### Correctness and workflow integrity

- Made the Packages export control a real, filter-preserving tenant-safe CSV download and kept it available on mobile.
- Corrected importer assignment from the package list to use the route’s actual POST method.
- Corrected “new shipment from selected” to submit selected package IDs and the chosen shipping method.
- Rejected shipment creation or assignment involving missing, unreceived, already-assigned, method-mismatched, or closed-shipment cargo.
- Prevented duplicate closed-shipment advancement and duplicate same-status history entries.
- Added confirmation and a visible warning before an exact-status correction moves a shipment and its packages backward.
- Synchronized the six positional OTP fields with the submitted verification payload; the complete OTP-to-first-PIN browser flow now succeeds.
- Added missing estimated-departure editing to loading schedules.
- Corrected owner staff/customer previews and returns to use Inertia external-location responses across portal subdomains.

### Authorization, confinement, and tenant safety

- Restricted consolidation mutations to company administrators and China warehouse staff; Ghana operations receives an explicitly read-only consolidation view.
- Restricted China and Ghana shipment-stage controls and direct requests to their respective stages.
- Prevented China bulk package updates from entering Ghana stages.
- Added direct-request tests for cross-tenant shipment/package selection and multi-portal host confinement.
- Prevented changing one’s own staff role, disabling the last active company administrator, deleting the last active administrator, and deleting the platform-owner account.
- Kept guest and authenticated redirects on the correct portal host while preserving local host/port behavior.

### Authentication and account safety

- Unified staff create/reset/self-service password policy at a 12-character minimum.
- Added accessible password visibility controls and clearer validation feedback to owner/staff authentication screens.
- Repaired narrow and short-screen layouts across login, reset, verify, confirmation, and profile pages.
- Removed destructive profile controls where the account is protected and added server-side enforcement.

### Interface, responsive layout, and feedback

- Preserved primary page actions on narrow Android/mobile screens instead of hiding them.
- Removed mobile topbar overflow and made global search shrink correctly.
- Reworked package toolbar behavior at tablet width so filters/search are not clipped.
- Repaired tracking-result grid sizing at 320px and ensured the public logo fits the mobile SVG viewport.
- Improved narrow tables, dashboard grids, public hero/footer content, authentication layouts, long identifiers, owner cards, and customer package rows.
- Enlarged package-selection targets and preserved appropriate label-sized targets for checkboxes.
- Added accessible labels to icon-only close/action buttons and explicit confirmation to destructive schedule, payment, staff, customer, and warehouse actions.
- Exposed backend bulk/shipment validation errors next to the relevant staff controls.
- Replaced placeholder public footer destinations with meaningful page anchors or real parent-company destinations.

## Final evidence

- Backend: **219 tests, 1,486 assertions, all passing**.
- Interface/link checker: **167/167 checks; 152 links; 0 dead**.
- Browser matrix: **192 cases** across four viewport widths, with no HTTP errors, unexpected redirects, console errors, page errors, failed requests, or horizontal-overflow findings.
- Production asset build: successful.
- PHP formatting on changed files: successful.
- Real workflow: two audit packages completed a newly created shipment and reached ready for collection; corresponding customer notifications and customer UI were confirmed.

## Product decisions and future enhancements

These are not release-blocking defects; they need a business or operating decision before implementation.

1. **Shipment correction governance.** Exact status changes are useful for administrators and now warn/confirm before backtracking. If stronger auditability is desired, require a correction reason and show it in a dedicated shipment audit trail.
2. **Cancellation communications.** Decide whether cancelling a published loading schedule should automatically notify every active importer, only importers with matching freight, or no one until staff sends a revised schedule.
3. **Customer finance view.** Decide whether confirmed consolidation charges and settlement state should be visible in the customer portal or remain an internal staff billing record.
4. **WhatsApp go-live process.** Keep simulation mode until Meta template approval and an end-to-end production test have succeeded; document ownership for token rotation, webhook monitoring, and template changes.
5. **Operational monitoring.** Consider scheduled external checks for all three portal hosts, queue freshness, failed notification rate, database backups, and certificate expiry, with alerts to an accountable operator.
6. **Physical-device acceptance.** The responsive matrix includes an emulated older/narrow Android width. A short acceptance pass on the actual devices most used by warehouse staff and customers would complement automated browser coverage.

## Maintenance note

Generated crawler JSON, screenshots, browser profiles, temporary access material, and local audit-only artifacts are intentionally excluded from the release. This report is the durable audit record.
