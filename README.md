# Tex ERP

Manufacturing ERP for **Bluetex Private Limited (BPL)** — Socks and Garment divisions. Laravel 13, Livewire 4, Alpine.js, Tailwind CSS 4, MySQL.

Status: **version 0.6.1 — Phases 01.01–01.09**: shell, authentication, users/roles/permissions, Organisation, Human Resources (HR masters, employee management, employment lifecycle) and shift, scheduling and holiday management ([docs/SCHEDULING.md](docs/SCHEDULING.md)) and attendance ([docs/ATTENDANCE.md](docs/ATTENDANCE.md); no direct device connection yet). See [docs/PROGRESS.md](docs/PROGRESS.md) and [docs/HR.md](docs/HR.md).

Human Resources needs the scheduler for future-dated transfers: `* * * * * php artisan schedule:run` (or run `php artisan hr:apply-transfers` daily).

## Requirements
PHP 8.4+ (with `pdo_mysql`, `mbstring`, `intl`, `zip`, `gd`), Composer 2, Node 22+, MySQL 8 (or Docker).

## Quick start
```bash
composer install
cp .env.example .env
php artisan key:generate
# create the database + user (see docs/DEPLOYMENT.md), set DB_PASSWORD in .env
php artisan migrate
npm install
npm run build        # or: npm run dev
php artisan serve    # http://localhost:8000
```
Or run everything with `composer setup` then `composer dev`.

## Docker
```bash
cp .env.example .env   # set APP_KEY, DB_PASSWORD, DB_ROOT_PASSWORD
docker compose up -d --build   # http://localhost:8080
```
Deployment (Coolify): [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Tests
Tests need a dedicated MySQL database `tex_erp_test` (see docs/TESTING.md).

```bash
php artisan test
```

## First run
Run `php artisan migrate` and `php artisan db:seed` (see docs/SEEDERS.md). Sign in at `/login` as `admin` with `TEX_ADMIN_PASSWORD` or the one-time password the seeder prints, and change it. Passwords, roles and permissions: docs/AUTHENTICATION.md, docs/PERMISSIONS.md.

## Documentation
[Project overview](docs/PROJECT_OVERVIEW.md) · [HR](docs/HR.md) · [Attendance](docs/ATTENDANCE.md) · [Leave & overtime](docs/LEAVE_OVERTIME.md) · [Payroll](docs/PAYROLL.md) · [Reports](docs/REPORTS.md) · [Requirements](docs/REQUIREMENTS.md) · [Architecture & conventions](docs/ARCHITECTURE.md) · [Roadmap](docs/DEVELOPMENT_ROADMAP.md) · [Database](docs/DATABASE_SCHEMA.md) · [Decisions](docs/DECISIONS.md) · [Deployment](docs/DEPLOYMENT.md) · [Testing](docs/TESTING.md) · [Changelog](docs/CHANGELOG.md) · [Progress](docs/PROGRESS.md) · AI instructions: [CLAUDE.md](CLAUDE.md)
