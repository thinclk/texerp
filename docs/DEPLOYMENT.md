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
Set `DB_PASSWORD` in `.env`, then `php artisan migrate`. Note: XAMPP ships MariaDB 10.4; prefer MySQL 8.x to match production.

## Docker (local/staging)
`cp .env.example .env`, set `APP_KEY` (`php artisan key:generate --show`), `DB_PASSWORD` and, if MySQL is not on the Docker host, `DOCKER_DB_HOST`; then `docker compose up -d --build`. App at `http://localhost:8080`. First boot: `RUN_MIGRATIONS=true`.
Image: multi-stage (Composer deps → Vite build → php:8.4-fpm-alpine + Nginx via supervisord). Health check: `GET /up`. Persistent volume: `tex_storage` (`storage/`). MySQL is not part of the stack; run it separately and allow the `DB_USERNAME` user to connect from the container (a `'tex'@'localhost'` grant is not enough).

## Coolify
1. Have a MySQL 8 database reachable from the container (run separately).
2. New resource → this Git repository → **Dockerfile** build pack. Ports Exposes: `80`.
3. Environment variables (runtime, never in git):
   - `APP_KEY` (`php artisan key:generate --show`; keep it, changing it breaks encrypted data)
   - `APP_URL=https://<your-domain>`
   - `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT=3306`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
   - `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`
   - `RUN_MIGRATIONS=true`
   - `TEX_*` as needed (see `.env.example`)
4. Persistent storage: volume mounted at `/var/www/html/storage`.
5. Health check path `/up`.
6. After the first deploy, seed from the container terminal (see `docs/SEEDERS.md`), then remove `TEX_ADMIN_PASSWORD` from Coolify.

The image already defaults to `APP_ENV=production`, `APP_DEBUG=false` and `LOG_CHANNEL=stderr`.
The scheduler runs inside the container, so run one replica only. No queue worker is needed yet (nothing is queued).
The app trusts `X-Forwarded-*` headers: do not publish the container port directly to the internet.
