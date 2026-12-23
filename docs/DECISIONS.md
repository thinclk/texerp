# Decisions

| ID | Decision | Reason |
|---|---|---|
| D-001 | Laravel 13, PHP ≥ 8.4, Livewire 4, Tailwind 4, Vite 8 | Matches the reference project's supported stack (Laravel 13, PHP 8.4/8.5, Tailwind 4, Vite 8); current packages. |
| D-002 | Livewire's bundled Alpine; no separate `alpinejs` package | One Alpine instance, avoids double-init. |
| D-003 | Business code in `app/Modules/*`; no top-level `Actions/Services/Contracts/Enums/Events/Listeners/Jobs/Policies` | Avoids duplication and unclear ownership. |
| D-004 | PHPUnit (Laravel default), not Pest | Fewer dependencies. |
| D-005 | Single migration history in `database/migrations`, module-prefixed table names | Ordered, conventional; ownership by prefix. |
| D-006 | File session/cache for now | Foundation boots without DB; revisit in 01.03. |
| D-007 | Company, currency, financial year: `config/tex.php` env defaults now → DB settings later | Requirement: must become configurable. |
| D-008 | Single Docker image (Nginx + PHP-FPM via supervisord) plus compose with MySQL | Simplest for Coolify; queue/scheduler workers added when needed. |
| D-009 | System font stack, no external font CDN | Offline/LAN friendly, privacy. |
| D-010 | Docker runtime PHP 8.4; local PHP 8.5 | 8.4 is the reference's production runtime; code is compatible with both. |
| D-011 | `.npmrc` `ignore-scripts=true` retained from skeleton/reference | Supply-chain safety. |
| D-012 | Skeleton `AGENTS.md`/`CLAUDE.md` (Laravel Boost bootstrap) replaced; Boost not installed | Avoid unnecessary packages. |
