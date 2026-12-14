# Chillax Spa Management

A Laravel application for managing spa services, appointments, point-of-sale transactions, therapist commissions, and reports. This guide configures the local application to use MySQL. PHPUnit tests use an isolated in-memory SQLite database.

## Main Flow

The primary end-to-end operational flow is **Client Reception → Service Status Progression → POS Checkout → Receipt & Automatic 60% Therapist Commission**:

1. **Client Reception (`GET /appointments`, `POST /appointments`)** — In [Client Reception](resources/views/appointments.blade.php) ([`AppointmentController`](app/Http/Controllers/AppointmentController.php)), staff checks therapist availability and creates either a **Walk-In** (starts as `in_service`) or an **Advance Appointment** (starts as `pending`) with the service price reserved (Happy Hour `11:00`–`16:00` or regular rate per [`config/spa.php`](config/spa.php)).
2. **Service Status Progression (`PATCH /appointments/{appointment}/status`)** — Advance appointments progress through `pending` → `confirmed` → `arrived` → `in_service` (setting the therapist to `in_service`). Once an appointment is `arrived` or `in_service`, **Proceed to POS** is enabled and the appointment appears in the **Ready for POS** queue.
3. **POS Checkout (`GET /pos`, `POST /pos`)** — In [Point of Sale (POS)](resources/views/pos.blade.php) ([`PosController`](app/Http/Controllers/PosController.php), [`PosCalculator`](app/Services/PosCalculator.php)), the cashier loads the appointment, applies any Combo or add-on pricing, and collects `cash` or `ecash` payment. Saving creates `Transaction`, `TransactionDetail`, and `DetailAddon` records, marks the appointment `completed`, and returns the therapist to `available`.
4. **Receipt & 60% Commission (`GET /pos/receipt/{transaction}`)** — Redirects to the printable 80mm [receipt view](resources/views/pos-receipt.blade.php) while automatically recording a 60% therapist `Commission` (`commission_split.therapist = 0.60`) for each transaction line.

To verify the full flow automatically:

```powershell
php artisan test --filter=AppointmentCheckoutWorkflowTest
```

This runs [`AppointmentCheckoutWorkflowTest.php`](tests/Feature/AppointmentCheckoutWorkflowTest.php) from booking through status transitions, POS checkout, commission recording, and receipt rendering.

## Client Business Rules

All core spa policies are configured in [`config/spa.php`](config/spa.php) and enforced by [`AppointmentScheduler`](app/Services/AppointmentScheduler.php), [`AppointmentController`](app/Http/Controllers/AppointmentController.php), [`PosCalculator`](app/Services/PosCalculator.php), and [`PosController`](app/Http/Controllers/PosController.php):

- **Operating Hours (`10:00 AM` – `11:00 PM`):** Services must start at or after `10:00` (`10:00 AM`) and finish by `23:00` (`11:00 PM`), including the full service duration. Advance appointments cannot be booked in the past.
- **Happy Hour (`11:00 AM` – `4:00 PM`, end exclusive):** Bookings and walk-ins starting from `11:00` through `15:59` receive `happy_hour_price`; starting at `16:00` (`4:00 PM`) or outside that window uses `regular_price`. Services without a price for the selected window (for example, `Combo (Swedish Massage + 1 Add-on)` outside Happy Hour, or `Therapeutic Massage` and `Foot Massage` during Happy Hour) are rejected as not offered at that time.
- **Price Lock (`reserved_price`):** Appointments record `reserved_price` when booked, and POS checkout honors that reserved price even if menu prices change later.
- **Schedule & Booking Conflict Detection:** A therapist is available only if active, scheduled to cover the entire `[start, end]` slot (`schedule_start <= start` and `schedule_end >= end`), not `off_duty` for same-day/walk-in service, and free of overlapping non-`cancelled` appointments (`existing_start < end && existing_end > start`). Because overlap uses strict inequality, **back-to-back appointments** (one starting at the exact minute another ends) are **allowed**.
- **Appointment Status Workflow:** Advance appointments start as `pending` and progress through `pending` → `confirmed` → `arrived` → `in_service` → `completed` (or `cancelled` from any non-terminal state). Edits are allowed only while `pending` or `confirmed`. Walk-ins start immediately in `in_service`.
- **Combo & Add-On Rule:** Services marked as combo in Service Management require at least one add-on; the first selected add-on is priced at `₱0.00` and any extra add-ons are billed at their regular add-on price. Combo behavior is independent of the service name.
- **POS Payment Rules:**
  - **Cash:** `amount_paid` must be greater than or equal to `total_amount` (`change_amount = amount_paid - total_amount`).
  - **E-Cash:** `amount_paid` must equal `total_amount` (`change_amount = 0.00`); underpayments and overpayments are rejected.
- **Commission Split (`60% / 40%`):** Each paid transaction detail automatically records a `60%` therapist commission (`0.60 * subtotal`) and `40%` spa share.

### Edge Cases

| Scenario | Input | Expected Result |
| --- | --- | --- |
| **Back-to-back vs. overlapping booking** | Therapist is scheduled `10:00–23:00` and has a 60-min booking at `10:00` (`10:00–11:00`). Book a 60-min service at `11:00`, then try `10:30`. | `11:00` is **accepted** (back-to-back allowed); `10:30` is **rejected** (`"This therapist is not available at the selected date and time."`). |
| **Happy Hour exact boundary (`15:59` vs. `16:00`)** | Book `Swedish Massage` (`₱300` Happy Hour / `₱350` Regular) at `15:59` and at `16:00`. | `15:59` reserves **`₱300.00`**; `16:00` reserves **`₱350.00`** (Happy Hour ends exclusively at `4:00 PM`). |
| **POS payment validation boundaries** | Checkout total is `₱500.00`. Submit `cash` with `499.99`, `cash` with `500.00`, and `ecash` with `550.00`. | `cash 499.99` is **rejected** (`"Amount paid is less than the total."`); `cash 500.00` is **accepted** with `change_amount = 0.00`; `ecash 550.00` is **rejected** (`"E-cash amount paid must equal the total."`). |

## Run with Docker

Docker Desktop (Windows or macOS) or Docker Engine with Docker Compose must be running. The first build may take several minutes while dependencies and frontend assets are installed.

```powershell
docker compose up --build
```

Then open http://localhost:8000
- Admin: admin / Admin-Chillax-2026
- Cashier: cashier / Cashier-Chillax-2026
- phpMyAdmin: http://localhost:8080 (root / secret)

These are demo credentials for local use only.

Docker runs the database migrations and seeds the initial accounts automatically. Set `INITIAL_ADMIN_PASSWORD` and `INITIAL_CASHIER_PASSWORD` in the environment to override the application login passwords. Do not use the defaults in production.

Press `Ctrl+C` to stop the foreground containers. To stop containers and remove the containers and local database volume, run `docker compose down -v`.

## Requirements

- Docker Desktop or Docker Engine with Docker Compose
- PHP 8.5 or later for local XAMPP setup
- Composer
- Node.js 20.19+ or 22.12+, and npm
- XAMPP with MySQL/MariaDB

## First-time local setup with XAMPP and MySQL

1. Open the XAMPP Control Panel and start **MySQL**. Start **Apache** too if you want to open phpMyAdmin.
2. Open [http://localhost/phpmyadmin](http://localhost/phpmyadmin) and create a database named `chillax_spa` if it does not already exist. Keep the existing database if it already contains your tables or data.
3. Open PowerShell in the project root (the folder containing `artisan`). Install dependencies and create `.env` if needed:

   ```powershell
   composer install
   npm install
   if (-not (Test-Path .env)) { Copy-Item .env.example .env }
   ```

4. Open `.env` and set the database connection to match your XAMPP MySQL account. This project's XAMPP setup uses port `3307`; use the port shown in your XAMPP configuration if yours differs.

   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3307
   DB_DATABASE=chillax_spa
   DB_USERNAME=root
   DB_PASSWORD=your-mysql-password

   INITIAL_ADMIN_NAME="Spa Administrator"
   INITIAL_ADMIN_USERNAME=admin
   INITIAL_ADMIN_EMAIL=admin@example.test
   INITIAL_ADMIN_PASSWORD=<your-local-admin-password-at-least-12-characters>
   INITIAL_CASHIER_NAME="Spa Cashier"
   INITIAL_CASHIER_USERNAME=cashier
   INITIAL_CASHIER_EMAIL=cashier@example.test
   INITIAL_CASHIER_PASSWORD=<your-local-cashier-password-at-least-12-characters>
   ```

   Replace the username and password with the credentials you use for MySQL. Keep `.env` private; do not commit it or share its password.
   Set the four `INITIAL_*_USERNAME`, `INITIAL_*_EMAIL`, and `INITIAL_*_PASSWORD` values as needed. The initial account passwords must contain at least 12 characters.

5. On a new installation, generate the Laravel application key if `APP_KEY` in `.env` is empty:

   ```powershell
   php artisan key:generate
   ```

   Do not regenerate an existing key; changing it can invalidate sessions and encrypted data.

6. Clear any cached configuration, then check which migrations have run:

   ```powershell
   php artisan config:clear
   php artisan migrate:status
   ```

   The pending [`2026_12_02_040149_add_is_active_to_therapists_table.php`](database/migrations/2026_12_02_040149_add_is_active_to_therapists_table.php) checks whether `therapists.is_active` exists before adding it. The earlier [`2026_11_30_122543_add_active_statuses_and_soft_deletes_to_resource_records.php`](database/migrations/2026_11_30_122543_add_active_statuses_and_soft_deletes_to_resource_records.php) normally creates that column first. The later migration has an intentionally empty `down()` because the 11/30 migration owns the column. Do not use `php artisan migrate:fresh` on a database with data; it drops all tables.

7. On a new, empty database, run migrations and seed the configured initial accounts:

   ```powershell
   php artisan migrate --seed
   ```

   To add sample operational data for local testing, run `php artisan db:seed --class=DemoSeeder` after the initial accounts exist. Never seed demo data or demo accounts in production.

## Open the application

Keep MySQL running in XAMPP. Open two PowerShell terminals in the project root.

In the first terminal, start Laravel:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

In the second terminal, start the frontend asset server:

```powershell
npm run dev
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000) in your browser. If you also started Apache, open [http://localhost/phpmyadmin](http://localhost/phpmyadmin) to manage the MySQL database. Keep both Laravel and Vite terminals running while using the app. Press `Ctrl+C` in each terminal to stop it.

The XAMPP/local setup uses the account values configured through `INITIAL_ADMIN_PASSWORD` and `INITIAL_CASHIER_PASSWORD` in `.env`. For local-only Docker credentials, use the defaults shown above. Never use demo credentials in a production environment.

## Troubleshooting the database connection

- If Laravel reports “Access denied”, confirm `DB_USERNAME` and `DB_PASSWORD` match your MySQL login.
- If Laravel cannot connect, confirm MySQL is running and `DB_HOST`/`DB_PORT` match the XAMPP MySQL settings.
- After changing `.env`, run `php artisan config:clear` before retrying.
- Run `php artisan migrate:status` to inspect migration state. Do not use `migrate:fresh` to fix a connection or migration problem.
- If Client Reception shows `"No therapists available for this date"` after the initial 14-day schedule window has passed, run `php artisan spa:seed-schedules` (or `docker compose exec app php artisan spa:seed-schedules` in Docker) to refresh schedules for today and the next 13 days.

## Production account seeding

Set unique account details and strong passwords (at least 12 characters) through the deployment environment or secret manager:

```dotenv
INITIAL_ADMIN_NAME="Spa Administrator"
INITIAL_ADMIN_USERNAME=admin
INITIAL_ADMIN_EMAIL=admin@your-domain.example
INITIAL_ADMIN_PASSWORD=<unique-secret-of-at-least-12-characters>
INITIAL_CASHIER_NAME="Spa Cashier"
INITIAL_CASHIER_USERNAME=cashier
INITIAL_CASHIER_EMAIL=cashier@your-domain.example
INITIAL_CASHIER_PASSWORD=<unique-secret-of-at-least-12-characters>
```

Then run:

```powershell
php artisan migrate --seed
```

The default `DatabaseSeeder` creates the configured Admin and Cashier accounts and the spa menu (`SpaMenuSeeder`), and seeds the 8 demo therapists, 14-day schedules, and 5 sample customers (`CustomerSeeder`) only in `local` and `testing` environments (never in `production`). It does not create demo login accounts in any environment. Run `php artisan db:seed --class=DemoSeeder` only for a local/demo database. Do not run that command in production.

## Tests and frontend build

```powershell
php artisan test
vendor\bin\pint
npm run build
```

## SQLite backup and restore (SQLite only)

These instructions apply only when the application is configured to use SQLite. They do not back up the MySQL database. Stop the application and any queue workers before copying the SQLite database. From PowerShell, create a timestamped backup:

```powershell
New-Item -ItemType Directory -Force backups | Out-Null
$backup = "backups\chillax-spa-$(Get-Date -Format 'yyyyMMdd-HHmmss').sqlite"
Copy-Item database\database.sqlite $backup
```

The `backups\` directory is excluded from Git. Keep backup files in a protected location and apply the same access controls as the live database.

To restore, stop the application and workers, replace the database with the chosen backup, and restart:

```powershell
Copy-Item backups\chillax-spa-YYYYMMDD-HHMMSS.sqlite database\database.sqlite -Force
php artisan optimize:clear
```

Replace the example backup filename with the actual file. Verify the backup before restoring; the command overwrites the current SQLite database.
