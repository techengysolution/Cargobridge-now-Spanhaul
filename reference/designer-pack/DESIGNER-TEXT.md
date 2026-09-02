# Spanhaul — Text Copy for Design (all fictional demo data unless noted)

## China warehouse address block (as shown to importers, CN + EN + contact + mark)

```
Mark: TCL(ADJOA-ACCRA-001)
Contact: Wei Lin (林伟) · +86 138 0013 8000
Address: 广东省广州市白云区太和镇龙归物流园8栋213室
Room 213, Building 8, Longgui Logistics Park, Taihe Town, Baiyun District, Guangzhou, Guangdong, China

TCL(ADJOA-ACCRA-001)
```

Mark format (from code): `PREFIX(FIRSTNAME-PLACE-NNN)` — prefix per shipping company.
Internal package ID format (from code): `CGH-YYMMDD-NNN` e.g. `CGH-260827-041`.
Courier numbers come from the supplier/platform — examples used: `YT893472501CN`, `YT7939342259138`.

## Exact status strings and UI labels (from code, in journey order)

| Status string | UI label |
|---|---|
| package_expected | Expected |
| received_verified_china | Received & verified |
| loaded_for_shipment | Loaded |
| departed_china | Departed China |
| in_transit | In transit / shipped |
| arrived_ghana | Arrived Ghana |
| customs_clearance | Customs clearance |
| ready_for_collection | Ready for collection |
| delivered | Delivered |
| unidentified_package | Unidentified package (exception) |
| discrepancy_reported | Discrepancy reported (exception) |
| damaged_package | Damaged package (exception) |

## Real WhatsApp-style update messages (templates from code)

- Registered: `Hello {name}, your expected package {tracking} has been registered successfully. We will notify you after physical verification at our China warehouse.`
- Verified in China: `Hello {name}, your package {tracking} was received and verified at our China warehouse on {d M Y}. Recorded weight: {kg} kg. Shipping method: {AIR/SEA}.`
- Status change: `Hello {name}, your package {tracking} status is now {status label}.`
- Consolidated example (demo): `Hello Naomi, good news: 3 of your packages (YT893472501CN, CN000893472521, YT7939342259138) were loaded onto batch GZ-ACC-118 and departed our Guangzhou warehouse today by air. Estimated arrival in Accra: 12 Sep 2026. We will update you when they clear customs.`

## Known gaps (things to DESIGN, not screenshot)

- Verification photos are stored (`PackageAttachment`, `customer_visible` flag) but the tracking page does not render them yet.
- No photo-upload control visible in the receive form UI yet (checklist item exists as text only).
- Package cards on the importer dashboard are not expandable; detail lives on the public tracking page.
