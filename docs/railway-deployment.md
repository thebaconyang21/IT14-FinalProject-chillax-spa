# Public demo deployment on Railway

This guide deploys the Laravel app and MySQL to Railway for a school project demo. It uses the repository Dockerfile. The MySQL database stays private; only the web service receives a public domain.

## Before deployment

1. Merge the code you want to deploy into `main` and push it to GitHub. The app should be deployed from `main`, not a personal working branch.
2. Create a Railway account and a new project.
3. Add a MySQL service using Railway's `+ New` menu. Railway provides the host, port, database, username, and password variables for private service connections.
4. Add a service from the GitHub repository and select the `main` branch. Railway detects the root `Dockerfile` and builds the app image.

## Configure the app service

In the app service's **Variables** tab, add these values. Replace the right side of the database variables with Railway's variable reference picker, selecting the MySQL service and the matching variable.

```text
APP_NAME=Chillax Spa
APP_ENV=production
APP_DEBUG=false
APP_KEY=<generated Laravel key>
APP_URL=https://<Railway-generated-domain>
APP_TIMEZONE=Asia/Manila
LOG_LEVEL=warning
PORT=8000
DB_CONNECTION=mysql
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_DATABASE=${{MySQL.MYSQLDATABASE}}
DB_USERNAME=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}
INITIAL_ADMIN_NAME=Spa Administrator
INITIAL_ADMIN_USERNAME=<unique-admin-username>
INITIAL_ADMIN_EMAIL=<admin-email>
INITIAL_ADMIN_PASSWORD=<unique-password-at-least-12-characters>
INITIAL_CASHIER_NAME=Spa Cashier
INITIAL_CASHIER_USERNAME=<unique-cashier-username>
INITIAL_CASHIER_EMAIL=<cashier-email>
INITIAL_CASHIER_PASSWORD=<unique-password-at-least-12-characters>
THERAPIST_USER_PASSWORD=
```

Generate an application key locally with `php artisan key:generate --show`, then save the output as the Railway `APP_KEY` variable. Store secrets in Railway's Variables, not in Git or chat. Do not expose MySQL with a public TCP proxy for this deployment.

Deploy the service. The container runs pending migrations on startup and listens on Railway's `PORT`. The entrypoint does not seed accounts on each restart.

## Initialize accounts and menu once

After the first successful deploy, open the app service shell in Railway and run these commands once:

```sh
php artisan db:seed --class=InitialAccountsSeeder --force
php artisan db:seed --class=SpaMenuSeeder --force
php artisan db:seed --class=ShiftTypeSeeder --force
```

Do not run `DemoSeeder` or the full `DatabaseSeeder` on the public database. They are intended for local/demo data, and `InitialAccountsSeeder` resets the admin and cashier passwords to the configured values when run again.

Create therapist profiles and therapist user accounts from the admin interface after signing in. Confirm the roster has schedules before testing cashier booking availability.

## Create the public link

After the app deploys successfully, open the app service **Settings → Networking → Public Networking → Generate Domain**. Copy the generated HTTPS URL, update the app service's `APP_URL` variable to that URL, and redeploy. Railway's public domain is separate from the private database connection.

## Smoke-check the deployment

1. Open the generated HTTPS link and confirm the login page loads.
2. Sign in with the admin username and password from the variables.
3. Confirm the spa menu is present, add therapist profiles, and assign/publish shifts.
4. Create the cashier and therapist accounts, then test their role-specific screens.
5. Review Railway app and MySQL logs for errors. Configure database backups in Railway before entering any data you need to keep.

## Redeploy updates

Merge changes into `main` and push. Railway can redeploy when a new commit reaches the connected branch. Database migrations run when the new app container starts; seeders remain a deliberate one-time/manual action.

## Limitations for this class demo setup

- The container uses `php artisan serve`, which is acceptable for a small demonstration but is not the preferred web server for a production business.
- This setup does not configure off-site file storage, queue workers, scheduled tasks, monitoring, or a formal backup/restore test.
- Keep the public demo free of real customer personal or payment data.
