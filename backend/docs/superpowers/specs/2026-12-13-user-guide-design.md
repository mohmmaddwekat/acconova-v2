# User guide (tutorial) — design

## Intent
New users should learn what each feature is for and the exact steps to use it, inside the app. Approved by the owner in conversation on 2026-12-13.

## Goals
- A `/app/guide` page, split by sidebar sections; each feature is a card: one-line benefit, numbered steps, "Open page" link; searchable.
- A "?" button in the top bar that opens a side panel with the guide entry for the current page (falls back to the full guide).
- All text bilingual (ar/en) in per-section content files under `resources/js/features/guide/content/`.
- First section delivered: Inventory (written from the real pages, not guessed). Then Quick entry, Finance/Invoices, Parties, Reports, Settings.

## Audience and tone (added 2026-12-13)
Readers are shop owners, factory owners and accountants, not programmers. Entries are phrased as goals ("I bought stock, how do I add it?"), in plain Arabic/English with button and field names exactly as shown on screen and no technical terms. Each entry may carry an `audience` tag (shop, factory, accountant) for a future filter; there is NO filter in the first version (owner decision).

## Non-goals
- No database-backed content or admin editor.
- No third-party tour library. The interactive tour is phase 2.

## Anti-goals
- Steps that do not match the real UI.
- Any new dependency without approval.

## Approaches
1. Typed TS content files per section + guide page + context panel (chosen: no DB, typed, split for maintainability).
2. DB content with admin editor (rejected: much larger, not needed now).
3. Markdown files (rejected: harder to link to pages and search).

## Constraints
Follow existing Inertia/React conventions, locale helpers in `resources/js/lib/i18n.ts`, and run `npm run build` after frontend work.
