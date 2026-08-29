> ⚠️ **SUPERSEDED — historical reference only.** The original one-time DirectAdmin install is already
> done. The app now lives at `/home/techengy/domains/cargo.techengysolutions.com/app` and is deployed
> with `Spanhaul-Full-Update.zip`. For the **current** deployment procedure see `HANDOVER.md` §6.
> The package names in step 1 below refer to the original two-part install and no longer exist.

---

# Spanhaul deployment — InterServer DirectAdmin

## Confirmed hosting details

- Subdomain: `cargo.techengysolutions.com`
- PHP: 8.4
- Web document root: `/domains/cargo.techengysolutions.com/public_html`
- Control panel: DirectAdmin Evolution, not cPanel

Each existing subdomain is isolated under its own `/domains/<subdomain>/` directory. Spanhaul will not overwrite or interact with `smartssystem`, `solar`, `supply`, or the main website.

## Recommended directory layout

```text
/domains/cargo.techengysolutions.com/
├── app/                 # Private Laravel application; never public
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── storage/
│   ├── vendor/
│   ├── artisan
│   └── .env
└── public_html/         # Only public entry point and compiled assets
    ├── build/
    ├── .htaccess
    ├── index.php
    └── robots.txt
```

The prepared `public_html/index.php` already points securely to `../app`.

## Prepared upload archives

1. `Spanhaul-Full-Update.zip` — upload into `/domains/cargo.techengysolutions.com/` and extract. It creates the private `app` folder.
2. `Spanhaul-Full-Update.zip` — upload into `/domains/cargo.techengysolutions.com/public_html/` and extract there.

Do not place the private application archive inside `public_html`.

## DirectAdmin setup sequence

### 1. Secure the control-panel connection

The provided screenshot shows Chrome reporting **Not secure** for the DirectAdmin URL. Before creating or typing new credentials, open DirectAdmin through the official InterServer customer portal or obtain the correct HTTPS panel hostname from InterServer. Do not ignore a certificate warning when entering passwords.

### 2. Enable SSL for the cargo subdomain

Open **SSL Certificates**, select `cargo.techengysolutions.com`, request a free Let's Encrypt certificate, and enable the option to force HTTPS when available.

### 3. Create the database

Open **Databases** and create a dedicated database for Spanhaul. Suggested labels:

- Database: `cargo`
- Database user: `cargo_app`

DirectAdmin may automatically prefix both with your account username. Choose a unique generated password and store it in your password manager. Do not send the password in chat.

### 4. Upload and extract the archives

Use DirectAdmin File Manager or FTP:

- Extract `Spanhaul-Full-Update.zip` in `/domains/cargo.techengysolutions.com/`.
- Extract `Spanhaul-Full-Update.zip` in `/domains/cargo.techengysolutions.com/public_html/`.
- Preserve any `.well-known` folder created for SSL.

### 5. Configure the environment

Inside `/domains/cargo.techengysolutions.com/app/`:

1. Copy `.env.production.example` to `.env`.
2. Update only the placeholders:
   - `APP_KEY` — generate with the terminal command below.
   - `DB_DATABASE`
   - `DB_USERNAME`
   - `DB_PASSWORD`
   - SMTP values later, when email sending is enabled.
3. Keep `APP_DEBUG=false` and `NOTIFICATION_SIMULATION=true` for the first controlled release.

### 6. Complete setup from Terminal or SSH

If **Terminal** exists under Advanced Features, run:

```bash
cd ~/domains/cargo.techengysolutions.com/app
php artisan key:generate
php artisan migrate --force
php artisan cargobridge:create-admin
php artisan config:cache
php artisan route:cache
php artisan view:cache
chmod -R 775 storage bootstrap/cache
```

If DirectAdmin has no Terminal and the account has no SSH, do not expose a general command runner. A one-time, token-protected installer will be prepared after confirming that Terminal is unavailable.

## Important

- Do not run `php artisan db:seed` on the production database; that command inserts demonstration records.
- Do not upload the local `.env` or SQLite database.
- Do not share the DirectAdmin, database, email, or future WhatsApp credentials in chat.
- Real WhatsApp/email delivery stays in simulation mode until the sender accounts and message templates are ready.
