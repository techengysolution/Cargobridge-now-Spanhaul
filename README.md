# CargoBridge Production MVP

Production foundation for the China-to-Ghana shipment visibility platform.

## Stack

- Laravel 12 / PHP 8.2+
- MySQL or MariaDB in production; SQLite for local development
- Inertia.js + React
- Compiled Vite assets (no Node.js runtime required on cPanel)
- Database-backed sessions, jobs, cache, status history and notifications

## Implemented

- Staff authentication; public staff registration disabled
- Company-level data isolation
- Customers and communication consent
- Expected package registration
- Warehouse receiving and unidentified package workflow
- Status history
- Air/sea shipment batches and bulk transition service
- Notification simulation with idempotency keys
- Public customer-safe tracking page
- Responsive CargoBridge operations interface

## Local demo

```bash
composer install
npm install
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

Demo login:

- Email: `admin@techengysolutions.com`
- Password: `ChangeMe!2026`

This password is for the local seeded dataset only and must never be used in production.

Demo receiving tracking number: `YT893472501CN`

## Verification

```bash
php artisan test
npm run build
```

See `DEPLOYMENT-INTERSERVER.md` for the guided cPanel rollout.
