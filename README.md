# Chillax Spa Management

A Laravel application for managing spa services, appointments, point-of-sale transactions, therapist commissions, and reports.

## Requirements

- PHP 8.5 or later
- Composer
- Node.js and npm

## Local setup

From the project directory in PowerShell:

```powershell
composer install
npm install
Copy-Item .env.example .env
php artisan key:generate
if (-not (Test-Path database\database.sqlite)) { New-Item -ItemType File -Path database\database.sqlite }
php artisan migrate --seed --seeder=DemoSeeder
npm run build
composer run dev
```

The demo seeder creates local sample data and these demo-only accounts:

| Role | Username | Password |
| --- | --- | --- |
| Admin | `admin` | `admin123` |
| Cashier | `cashier` | `cashier123` |

Never use these demo credentials in a production environment.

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

The default `DatabaseSeeder` creates only the configured Admin and Cashier accounts. It does not create demo services, customers, therapists, or schedules. Run `php artisan db:seed --class=DemoSeeder` only for a local/demo database. Do not run that command in production.

## Tests and frontend build

```powershell
php artisan test
vendor\bin\pint
npm run build
```

## SQLite backup and restore

Stop the application and any queue workers before copying the SQLite database. From PowerShell, create a timestamped backup:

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
