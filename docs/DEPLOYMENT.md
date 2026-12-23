# Deployment

## Local database (one-time)
XAMPP's MySQL/MariaDB root has a password, so create the Tex database and a dedicated user yourself:
```sql
CREATE DATABASE tex_erp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'tex'@'localhost' IDENTIFIED BY '<choose-a-password>';
GRANT ALL PRIVILEGES ON tex_erp.* TO 'tex'@'localhost';
```
```bash
C:\xampp\mysql\bin\mysql.exe -u root -p
```
Set `DB_PASSWORD` in `.env`, then `php artisan migrate`. Note: XAMPP ships MariaDB 10.4; prefer MySQL 8.x (use the Docker `mysql` service) to match production.

## Docker (local/staging)
`cp .env.example .env`, set `APP_KEY` (`php artisan key:generate --show`), `DB_PASSWORD`, `DB_ROOT_PASSWORD`; then `docker compose up -d --build`. App at `http://localhost:8080`. First boot: `RUN_MIGRATIONS=true`.
Image: multi-stage (Composer deps → Vite build → php:8.4-fpm-alpine + Nginx via supervisord). Health check: `GET /up`. Persistent volumes: `tex_storage` (`storage/`), `tex_mysql`.

## Coolify
1. New resource → Dockerfile build pack (or Docker Compose) from the Git repo.
2. Provision MySQL 8 as a Coolify database; set env vars in Coolify (never in git): `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, `APP_URL`, `DB_HOST/PORT/DATABASE/USERNAME/PASSWORD`, `TEX_*`, `RUN_MIGRATIONS=true` for the first deploy.
3. Port 80, health check path `/up`, persistent storage mounted at `/var/www/html/storage`.
4. Queue worker / scheduler: add as separate Coolify services running `php artisan queue:work` / `php artisan schedule:work` when first needed.

Status: Docker config written but **not built or run** in Phase 01.01 (Docker is not installed on the dev machine).
