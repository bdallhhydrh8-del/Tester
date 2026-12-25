# Test it for me

"Test it for me" is a Laravel 12 API for running usability tests on websites and apps. An administrator creates a project, defines an ordered set of tasks called **cards**, and shares an invitation link. Testers work through the cards, record whether they completed each task, and optionally submit feedback or screenshots. Administrators review completion rates, task times and reported issues, then export the results.

The backend lives in [testers-platform](testers-platform/). The tester and administrator interfaces are separate clients. Opening the API server at `/` displays Laravel’s welcome page.

[Local setup](#local-setup) · [API access](#api-access) · [Tests and known issues](testers-platform/README.md) · [Operations](#operations)

## Roles and workflow

| Role | Responsibilities |
| --- | --- |
| SuperAdmin | Manage administrator accounts and perform all administrator actions |
| Admin | Manage projects, cards, invitations and testers. Review issues, summaries and exports |
| Tester | Join by invitation, complete assigned tasks and report problems |

Each tester gets one attempt per project **per invitation**. Reopening the same invitation resumes that attempt. A different invitation for the same project can create a separate attempt. The most recently opened invitation determines which attempt the API uses.

## Local setup

### Prerequisites

- XAMPP for Windows with Apache, MySQL and PHP 8.2 or later in the PHP 8 series
- PHP extensions `pdo_mysql` for local development and `pdo_sqlite` for automated tests
- Composer 2 and Git
- Node.js and npm only if you build the bundled Vite assets

Use PowerShell for the commands below. Run `php -v` to check the command-line PHP version. If PowerShell cannot find PHP, add your XAMPP PHP directory (typically `C:\xampp\php`) to your user PATH and reopen PowerShell.

### 1. Install dependencies

If you already cloned the repository, open PowerShell in `Tester\testers-platform` and skip the first two commands.

```powershell
git clone https://github.com/bdallhhydrh8-del/Tester.git
Set-Location Tester\testers-platform
composer install
composer check-platform-reqs
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
```

Run all remaining commands from `testers-platform`. Keep `.env` private. Generate an application key only for a new installation.

```powershell
php artisan key:generate
```

### 2. Set up MySQL in XAMPP

1. Open the XAMPP Control Panel and start **Apache** and **MySQL**. Apache serves phpMyAdmin. Laravel will run separately on port 8000.
2. Open [phpMyAdmin](http://localhost/phpmyadmin/) and select **New**.
3. Enter `testers_platform` as the database name and select **Create**.
4. Edit the existing entries in `.env` to match your local setup.

```dotenv
APP_ENV=local
APP_URL=http://127.0.0.1:8000
FRONTEND_URL=http://127.0.0.1:5173
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=testers_platform
DB_USERNAME=root
DB_PASSWORD=
AI_DRIVER=fake
```

The example assumes a local XAMPP account named `root` with an empty password. Use your actual MySQL port and credentials if they differ. Use a separate database account with a strong password in production.

Set `SUPERADMIN_USERNAME` and a unique `SUPERADMIN_PASSWORD` before seeding. Automated tests use a separate in-memory SQLite database through [phpunit.xml](testers-platform/phpunit.xml).

### 3. Create the demo data

Use a fresh local database. Local seeding creates the SuperAdmin, tester counter, demonstration accounts, invitation links, results and issues. The seeder prints demo sign-in details and invitation paths in the terminal.

```powershell
php artisan config:clear
php artisan migrate --seed
```

### 4. Run the API and queue

In one terminal, start the API.

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

In another terminal, start the worker for queued jobs such as project summaries.

```powershell
php artisan queue:work
```

Check the installation from a separate terminal.

```powershell
curl.exe -i http://127.0.0.1:8000/up
curl.exe -i -H 'Accept: application/json' http://127.0.0.1:8000/api/me
```

Expect HTTP 200 from `/up` and HTTP 401 from `/api/me` before signing in.

## API access

The local API base URL is `http://127.0.0.1:8000/api`. See [routes/api.php](testers-platform/routes/api.php) for the complete route definitions or run `php artisan route:list --path=api`.

Browser clients use Laravel Sanctum session cookies. Keep the same hostname for the frontend and API during development.

1. Request `GET /sanctum/csrf-cookie` at the server root with credentials enabled. A successful request returns HTTP 204.
2. Send cookies with subsequent requests. Include the URL-decoded `XSRF-TOKEN` cookie value in the `X-XSRF-TOKEN` header on requests that change data. Send `Accept: application/json` and the frontend origin.
3. Sign in using the appropriate endpoint, then request `GET /api/me` to confirm the session.

| Action | Method and path | Request fields |
| --- | --- | --- |
| Administrator sign-in | `POST /api/admin/login` | `username`, `password` |
| Check an invitation | `GET /api/links/{token}` | None |
| Register through an invitation | `POST /api/links/{token}/register` | `name`, `phone` |
| Join as an existing tester | `POST /api/links/{token}/login` | `phone` |
| Returning tester sign-in | `POST /api/tester/login` | `phone` |
| View assigned projects | `GET /api/tester/home` | None |
| Sign out | `POST /api/logout` | None |

Tester sign-in relies on a registered Yemeni mobile number. It does not verify ownership through a password or one-time code. Anyone who knows a registered number may be able to act as that tester.

For a browser client on a different origin, update `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS` and the explicit allowed origins in [config/cors.php](testers-platform/config/cors.php). Include ports in local stateful domains. Changing `FRONTEND_URL` alone does not update CORS.

## Operations

### Production configuration

- Point the web server at `testers-platform/public/`. Give the application write access to `storage/` and `bootstrap/cache/`.
- Set `APP_ENV=production`, `APP_DEBUG=false`, HTTPS URLs and `SESSION_SECURE_COOKIE=true`. Preserve the deployment’s existing `APP_KEY`.
- Set unique SuperAdmin credentials **before initial seeding**. The [seeder](testers-platform/database/seeders/SuperAdminSeeder.php) reads environment variables directly and includes fallback credentials. Run initial seeding before caching configuration. Changing the environment later does not reset an existing account.
- On a fresh production database, run `php artisan migrate --force` followed by `php artisan db:seed --force`. Confirm the production environment first so local demo accounts are excluded.
- Keep a supervised queue worker running. Restart workers after deployment with `php artisan queue:restart`.

### Summaries

Use `AI_DRIVER=fake` for local development without external requests. To enable Gemini, set `AI_DRIVER=gemini`, `GEMINI_API_KEY` and `AI_MODEL`. Review whether tester notes and problem descriptions may be sent to the external service before enabling it.

### Scheduled jobs and backups

Run `php artisan schedule:run` every minute through the host scheduler. Verify the schedule with `php artisan schedule:list`. Times below use the application timezone, UTC by default.

| Schedule | Task |
| --- | --- |
| Hourly | `disk:check` checks available space |
| 02:00 daily | `backup:run` backs up MySQL or MariaDB and archives uploads |
| 03:00 daily | `CleanupFilesJob` queues cleanup of unattached uploads and old upload sessions |

**Set `UPLOADS_PATH` to the absolute path of `testers-platform/storage/app/uploads`.** The private upload disk writes there, while the backup command defaults to `storage/app/private`. Without this override, screenshot files can be absent from the backup.

Configure `MYSQLDUMP_PATH` for the host, enable PHP ZIP support and set `BACKUP_PATH` to a protected directory. The default backup retention is 14 days. Verify both the database dump and upload archive with a test restore. The built-in backup command does not support SQLite.

