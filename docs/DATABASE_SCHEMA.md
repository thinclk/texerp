# Database Schema

Engine MySQL, InnoDB, utf8mb4 / utf8mb4_unicode_ci. Local dev database: `tex_erp`.

## Current tables (Phase 01.01)
Standard Laravel initialisation migrations only:
- `users`, `password_reset_tokens`, `sessions`
- `cache`, `cache_locks`
- `jobs`, `job_batches`, `failed_jobs`
- `migrations`

No business tables exist yet. Spatie Permission migrations are **not** published yet (Phase 01.04).

## Conventions
See ARCHITECTURE.md → Naming. Money as `decimal(18,2)`; quantities `decimal(18,4)`; every business table has `created_at/updated_at`, and `created_by/updated_by` where audit requires. Division is a first-class dimension on transactional tables (Phase 01.05).
