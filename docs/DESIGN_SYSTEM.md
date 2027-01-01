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
Sidebar = workspaces and their sub-workspaces (one level), compact. A parent is a link to its overview with a separate chevron button that expands it (state remembered per browser; opened automatically inside it). The most specific entry carries `aria-current="page"`. In the collapsed rail the sub-workspaces of an expanded parent show as icons with tooltips. Mobile uses the same drawer. Account items (My Profile, Change Password, Appearance, Sign Out) live in the top-right profile dropdown.
Dashboard components in `resources/views/components/workspace/`: `header`, `stat`, `chart`, `shortcut`, `section`, `link`, `empty`. Order: KPIs, charts, areas (parent only), grouped links. Configuration workspaces carry links only. Breadcrumbs: `Home › Parent › Workspace › Page`.

### Charts (`x-workspace.chart`)
`bars` (one series, horizontal, value labels), `columns` (1+ series, grouped or `stacked`, legend for 2+, hover text and a "View as table" fallback), `table`. Colours are tokens: `brand`; `context` (muted grey) for the comparison series such as "Scheduled"; `success` / `warning` / `danger` only for states. Do not pair `brand` with `accent` as two categories (too close in dark mode). One axis; `empty` text when there is nothing to draw.

### 0.7.0 additions
`donut` (parts of a whole, total in the centre, legend with values), `line` (trend with a table view) and `list` (label and value, status dot, link). Categorical colours `series-1`…`series-6` are theme tokens in `app.css`, validated for colour-blind separation; status colours (success, warning, danger) keep their meaning. `x-workspace.stat` takes a `hint`.
