> ⚠️ **PARTLY SUPERSEDED.** The multi-subdomain architecture described here is live, but the domain
> layout has since changed: `spanhaul.techengysolutions.com` is now the service address. Current
> addresses are in `HANDOVER.md` §2.

---

# Spanhaul three-subdomain deployment

## Addresses

- Owner: `https://control.techengysolutions.com`
- Shipping staff: `https://staff.techengysolutions.com`
- Customers: `https://track.techengysolutions.com`
- Legacy: `https://spanhaul.techengysolutions.com` redirects to customer tracking
- Meta webhook remains: `https://spanhaul.techengysolutions.com/webhooks/whatsapp`

## DirectAdmin preparation

Create these three subdomains with separate document roots and PHP 8.4:

1. `control.techengysolutions.com`
2. `staff.techengysolutions.com`
3. `track.techengysolutions.com`

For each one, request a Let's Encrypt certificate from **SSL Certificates**. Confirm all three open over HTTPS before deploying.

## Upload

1. Open DirectAdmin File Manager.
2. Navigate to the top-level `/domains` folder, which contains the existing `cargo.techengysolutions.com` folder.
3. Upload `Spanhaul-Subdomain-Release.zip` into `/domains` — not inside one of the subdomains.
4. Extract it in `/domains`.
5. Allow overwrite/merge when asked.
6. Delete the ZIP from DirectAdmin.

The archive updates the private application under the existing cargo domain and adds public files to the three new subdomains.

## Run the release

Open:

`https://spanhaul.techengysolutions.com/release-subdomains.php`

The release script will:

- verify all three public folders
- enable secure shared sessions on `.techengysolutions.com`
- update portal domain settings
- run pending migrations without deleting data
- clear old route/config/view caches
- verify portal routes
- delete itself

After completion, sign in again at:

`https://control.techengysolutions.com/login`

## Verification

1. Owner login works only on `control`.
2. Staff login works on `staff`.
3. Public tracking and customer login work on `track`.
4. `cargo.techengysolutions.com` forwards to `spanhaul.techengysolutions.com` (it is the legacy host; the shared app code still lives in its `app` folder, so do not delete it).
5. The Meta webhook is host-agnostic and signature-verified, so it works on both `cargo` and `spanhaul` during the switchover. Target address: `https://spanhaul.techengysolutions.com/webhooks/whatsapp`.
6. Owner staff-preview opens the staff subdomain and can return.
7. Owner customer-preview opens the track subdomain and can return.

Do not remove the private `/domains/cargo.techengysolutions.com/app` folder. All three interfaces use that one application and database.
