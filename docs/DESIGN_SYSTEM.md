# Design system

Compact, neutral ERP UI. Tailwind 4 with **semantic tokens only** (`bg-canvas`, `bg-surface`, `bg-surface-muted`, `border-line`, `text-ink`, `text-muted`, `text-brand`, `success/warning/danger`) defined in `resources/css/app.css`; light/dark by overriding the token values (no `dark:` variants). 14 px base, system fonts, no gradients, no decorative animation.

## Shell
`layouts/base` (head, theme bootstrap, toasts) → `layouts/app` (sidebar + header + content) or `layouts/guest` (auth pages). Sidebar is collapsible on desktop (remembered) and an off-canvas drawer on mobile; items come from `NavigationRegistry` (label, icon, route, parent, module, order, availability, permission, method). Themes: light / dark / system (saved to the account and localStorage, applied before first paint). Skip-link, visible focus rings, `Esc` closes menus/dialogs, dropdown arrow-key navigation, ARIA labels on icon buttons.

## Components (`resources/views/components`)
- `ui/`: page-header, breadcrumbs, button, icon-button, icon, badge, status-badge, avatar, wordmark, card, table, th (sortable), pagination (with record count), search, dropdown, dropdown-item, tabs, modal, confirm, empty-state, alert, flash, toasts, loading-bar
- `form/`: field (label + control + hint + error), label, input, password (visibility toggle), select, checkbox, error

Pattern for a list page: `page-header` (+ action button) → `card` containing a filter bar (`search`, `form.select`, column picker `dropdown`) → `table` with `th` sort headers → `pagination`; `empty-state` row when empty; `confirm` for destructive/status changes. Forms: `card` + `form.field`. Toasts: `$this->dispatch('toast', type: 'success', message: '…')` or session flash (`success`, `warning`, `error`, `info`).

## Colours
Brand = Bluetex logo indigo `#303890`; accent = periwinkle `#8090C0` (used as the brand colour in dark mode). Neutrals are plain white/black based (`--tx-*` in `resources/css/app.css`).

## Record page pattern (all modules)
See "Record page (detail view) convention" in CLAUDE.md. Components: `x-ui.page-header` (badge slot), `x-ui.breadcrumbs`, `x-ui.tabs`, `x-ui.record-info`, `x-ui.icon-button` (link or button), `App\Modules\Core\Support\AuditSentence` for timeline wording.

## Workspace pages
Sidebar = workspaces only (Home, Administration today; later Human Resources, Inventory, Manufacturing, Buying, Selling, Accounting, Assets, Reports), compact and collapsible, mobile drawer, active workspace highlighted (also on its subpages). Account items (My Profile, Change Password, Appearance, Sign Out) live in the top-right profile dropdown. Landing page components in `resources/views/components/workspace/`: `header`, `stat` (dashboard card), `shortcut` (quick action), `section` (always-expanded group), `link`, `empty`. Breadcrumbs on sub-pages include the workspace (`Home › Administration › Users`).
