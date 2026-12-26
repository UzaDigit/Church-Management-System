# KDTC membership system

Members, contributions, expenses, departments, activities, testimonies and prayer requests for Kingdom Discipleship Training Centre. Swahili and English. Installs on phones as an app (PWA).

**Stack:** PHP 8.3, Laravel 13, Vue 3, Bootstrap 5.3, Vite. Database: MySQL/MariaDB, PostgreSQL or SQLite.

## Run it on your computer

Needs PHP 8.3+, Composer and Node 20.19+.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed      # DEMO_MODE=true in .env adds sample people
npm install && npm run build    # or: npm run dev
php artisan serve               # http://localhost:8000
```

With `DEMO_MODE=true` the login page has one-tap accounts for member, leader, treasurer and administrator.

## Put it online

### Option A: Render with a Neon database

1. At neon.com create a project and copy the connection string (`postgresql://…?sslmode=require`).
2. At render.com choose **New → Blueprint** and pick this repository. `render.yaml` does the rest.
3. Render asks for four values: `DATABASE_URL` (from step 1), `ADMIN_NAME`, `ADMIN_PHONE`, `ADMIN_PASSWORD`.
4. Open the address Render gives and log in with that phone and password. Then delete `ADMIN_PASSWORD` from Render's Environment page.

The free Render plan sleeps after 15 minutes without visitors, so the first visit can take about a minute. Use a paid plan for daily use.

### Option B: cPanel or a VPS (PHP 8.3, MySQL)

1. Point the domain at the `public` folder, never at the project folder.
2. Upload the project after running `composer install --no-dev --optimize-autoloader` and `npm run build`.
3. Create a MySQL database and fill in `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, `DB_CONNECTION=mysql` with its details, `SESSION_SECURE_COOKIE=true`, `DEMO_MODE=false`.
4. In the terminal: `php artisan key:generate`, `php artisan migrate --seed --force`, `php artisan kdtc:admin`, `php artisan optimize`.

HTTPS is required for login cookies and for installing on phones.

## Before real members use it

- Keep `DEMO_MODE=false`. Demo accounts let anyone in as administrator.
- Turn on daily database backups.
- Give each leader their own account. Appoint a treasurer: until there is one, an administrator handles the money.

See [docs/DEVELOPER.md](docs/DEVELOPER.md) for the code, the rules and what to build next.
