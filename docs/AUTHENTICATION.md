# Authentication

Session-based Laravel authentication, guard `web`. Code: `app/Modules/Core` (Actions/Auth, Http/Controllers/Auth, Http/Middleware).

## Signing in
- `/login` accepts a **username or email** plus password. Input is trimmed and lower-cased. An identifier containing `@` is looked up as an email, otherwise as a username (usernames can never contain `@`, so identities are unambiguous).
- Remember-me, password visibility toggle, CSRF on every form, session ID regenerated on login, session invalidated + CSRF token regenerated on logout (`POST /logout` only).
- **Rate limiting:** 5 failed attempts per (identifier + IP) → locked for 60 s (`TEX_LOGIN_MAX_ATTEMPTS`, `TEX_LOGIN_LOCKOUT_SECONDS`). Locked-out attempts are refused even with the right password.
- Failure messages are generic ("These credentials do not match our records"). A distinct "account is inactive/suspended" message appears only after the correct password was supplied.
- Only `active` accounts authenticate. `EnsureUserIsActive` re-checks status on **every** request (including Livewire updates), so deactivating/suspending cuts a live session at its next request on any session driver. Deactivation also rotates the remember-me token and deletes stored sessions when `SESSION_DRIVER=database`.
- `AuthenticateSession` signs out all other sessions when a password changes.
- No public registration exists (`/register` is 404). Users are created by authorised administrators.

## Passwords
- Hashed with Laravel's hasher. Standard policy: ≥10 chars, upper+lower case, number. First administrator: ≥12 chars and a symbol.
- **Forced change:** `users.must_change_password` redirects every page to *Change Password* until done, and denies all permission checks meanwhile (`Gate::before`).
- **Administrator-assisted reset (works with no email):** Users → user → Actions → *Reset password*. Leave blank to generate a temporary password; it is shown once, never stored in logs or audit, the user is signed out everywhere and must change it at next sign-in.
- **Email reset** (`/forgot-password`, `/reset-password/{token}`) is **disabled by default** (`TEX_EMAIL_RECOVERY=false`). While disabled the page tells users to ask an administrator. Enable it only after outgoing mail (`MAIL_*`) has been configured and a real message verified. Responses are always neutral (no account enumeration) and only active accounts receive links. *Mail delivery has not been verified in this project.*

## Middleware
`auth` · `active` (status) · `session.current` (session issued after the last revocation) · `password.changed` (forced change) · `locale` · `AuthenticateSession`. `active`, `session.current`, `AuthenticateSession`, `password.changed` and `locale` are also Livewire *persistent* middleware (Livewire re-runs them on every component update, evaluated against the page route that hosts the component), alongside Livewire's own `Authorize`. **No middleware trusts a request header**: the former `X-Livewire` exemption in the forced-change check was removed.

## Routes
| Name | Method + URL |
|---|---|
| core.auth.login / login.store | GET, POST `/login` |
| core.auth.logout | POST `/logout` |
| core.auth.forgot-password(.store) | GET, POST `/forgot-password` |
| core.auth.reset-password(.store) | GET `/reset-password/{token}`, POST `/reset-password` |
| core.home | GET `/` |
| core.account.profile / password / appearance | GET `/account/profile`, `/account/password`, `/account/appearance` |
| core.account.theme.update | POST `/account/theme` |
| core.avatars.show | GET `/avatars/{user}` (authenticated; private storage) |
| core.users.index/create/show/edit | `/admin/users`, `/create`, `/{user}`, `/{user}/edit` |
| core.roles.index/show | `/admin/roles`, `/admin/roles/{role}` |
| core.permissions.index | `/admin/permissions` |
| core.audit.index | `/admin/activity-log` |
| core.settings.index | `/admin/settings` |

## Profile pictures
Validated (jpg/png/webp, ≤2 MB, ≤6000 px), **re-encoded** to a 256×256 JPEG (strips metadata/payloads) and stored on the private `local` disk, served through an authenticated route. Never on the public disk.

## Initial administrator
See `docs/SEEDERS.md`.

## Security hardening (0.2.1)
- **Rate limits** (failed attempts per `TEX_LOGIN_LOCKOUT_SECONDS`): per identifier+IP (`TEX_LOGIN_MAX_ATTEMPTS`, 5), per identifier from anywhere (`TEX_LOGIN_MAX_PER_ACCOUNT`, 10) and per IP (`TEX_LOGIN_MAX_PER_IP`, 30). Unknown identifiers are throttled the same way. Trade-off: an attacker can lock a *named* account for one window by guessing against it; the pair limit and administrator reset limit the harm.
- **Audit of failures** stores `identifier_fingerprint` (first 16 hex of HMAC-SHA256 with the app key), never what was typed, because a password typed into the wrong box looks like a username.
- **Revocation**: `users.sessions_revoked_at` is set on suspend/deactivate, administrator reset, "require password change", own password change and token reset; each session records its issue time (`tex.session_issued_at`) and is refused if older. This works with every session driver and keeps old sessions dead if the account is re-activated. The remember-me token is rotated, and with `SESSION_DRIVER=database` (the project default) the user's stored sessions are deleted. A session rebuilt from a still-valid remember cookie is re-stamped (the cookie cannot have survived a revocation).
- **One-time passwords** (generated on create / admin reset) live in a *protected* Livewire property for the single response that shows them. Public properties, even `#[Locked]`, are serialised into the browser-visible snapshot and re-posted on every request. After that response the dialog says the password is no longer available. `dontFlash` also covers `newPassword`, `new_password`, `token`.
- **Email**: changing an address clears `email_verified_at`; password recovery only ever targets an active account with a verified address, and stays disabled. Verification itself (sending/confirming links) is not implemented, so no address is ever verified by the application today.
- **Password length**: more than 72 bytes is rejected (bcrypt ignores the rest). Login accepts at most 255 characters.
- **Concurrency**: `LastSuperAdminGuard` runs inside the changing transaction and takes a locking read (join of users, role assignments, roles) over every Super Administrator row including the one being demoted, ordered by id; concurrent demotions serialise and the second sees the first's committed result.
