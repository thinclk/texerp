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

## Phase 01.02–01.04 additions
(Folded into the original create migrations: `0001_01_01_000000_create_users_table`, the Spatie tables migration and `…create_audit_logs_table`.)

### `users` (columns added to the create migration)
`id`, `name`, `username` (unique, ≤64, lower-case, no `@`), `email` (nullable, unique when present), `email_verified_at`, `password`, `avatar_path` (private disk), `status` (`active|inactive|suspended`, default active, indexed), `must_change_password` (bool), `last_login_at`, `sessions_revoked_at` (nullable; sessions issued before it are invalid; added by migration `2026_12_23_230000`), `preferred_theme` (`light|dark|system`), `preferred_locale` (nullable), `remember_token`, timestamps. Hidden when serialised: `password`, `remember_token`, `avatar_path`. No soft deletes — deactivate instead of delete.

### Spatie tables (`2026_12_23_195329`)
`permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`. `roles` additionally has `description` and `is_protected`. Guard `web`.

### `audit_logs`
`id`, `user_id` (nullable FK → users, `nullOnDelete`), `event` (indexed), `entity_type`, `entity_id`, `entity_label`, `old_values` JSON, `new_values` JSON, `ip_address`, `user_agent`, `created_at` (indexed). Index `(entity_type, entity_id)`. Append-only (no `updated_at`).
