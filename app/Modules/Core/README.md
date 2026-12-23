# Core module

Shared platform capabilities used by every module: application settings (company, currency, financial year), configurable document numbering, the Draft/Submit/Cancel/Amend document lifecycle, audit logging and import/export plumbing.

**Status:** not implemented (placeholder created in Phase 01.01).

## Ownership rules

- This module owns the domain logic, models, actions, policies, events and Livewire components for the area above.
- Other modules interact with it only through its public actions/services/events, never by editing its tables directly.
- Create sub-folders (`Models`, `Actions`, `Services`, `Enums`, `Policies`, `Livewire`, `Http`) only when the first real class needs them.
- Views live in `resources/views/modules/Core`; table names use this module's prefix. See `docs/ARCHITECTURE.md`.
