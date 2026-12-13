# User Guide Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An in-app guide (`/app/guide`) plus a "?" button that opens a side panel with the guide entry for the current page, starting with the Inventory section.

**Architecture:** Typed bilingual content files per section feed one pure matcher `findGuideEntry(pathname)`. The Inertia page `Guide/Index` renders all sections with search; a `GuidePanel` drawer opened from the top bar (`ContextBar`) renders the entry for the current page and falls back to a link to the full guide.

**Tech Stack:** Laravel 12 + Inertia + React/TypeScript, Tailwind, lucide-react, existing `useLocale()` from `@/lib/i18n`. No new dependencies.

**Spec:** `docs/superpowers/specs/2026-12-13-user-guide-design.md`

## Global Constraints

- No new dependencies; no database; no admin editor.
- All copy bilingual (`ar`, `en`); Arabic is the primary voice, simple Jordanian-friendly wording is fine.
- Steps must match the real UI: read the page source before writing its entry.
- Follow existing styling tokens (`--ac-surface`, `--ac-line`, `--ac-text-muted`) as used in `ContextBar.tsx`.
- Run `vendor/bin/pint --dirty --format agent` after PHP changes and `npm run build` after frontend work (project rule).

## Review Focus

- Path with query string or trailing slash (`/app/inventory/?tab=x`) still matches its entry.
- Page with no guide entry: panel shows the "open full guide" fallback, not an empty drawer.
- Search with no results shows an empty state; Arabic and English queries both match.
- RTL layout: drawer opens on the correct side in Arabic.
- Unauthenticated user hitting `/app/guide` is redirected like other `/app` pages.

---

### Task 1: Content model and matcher

**Files:**
- Create: `resources/js/features/guide/types.ts`
- Create: `resources/js/features/guide/index.ts`
- Create: `resources/js/features/guide/content/inventory.ts` (skeleton with one entry; filled in Task 4)

**Interfaces:**
- Produces:
  - `type Bilingual = { ar: string; en: string }`
  - `type GuideEntry = { id: string; paths: string[]; title: Bilingual; benefit: Bilingual; steps: Bilingual[]; tips?: Bilingual[]; href: string }` (`paths` are pathname prefixes the entry covers)
  - `type GuideSection = { id: string; title: Bilingual; entries: GuideEntry[] }`
  - `guideSections: GuideSection[]`
  - `findGuideEntry(pathname: string): GuideEntry | null` — strips query/hash/trailing slash, picks the entry whose longest `paths` prefix matches.
  - `searchGuide(query: string, locale: 'ar' | 'en'): GuideSection[]` — case-insensitive match on title, benefit and steps; empty query returns all sections.

- [ ] **Step 1:** Create `types.ts` with the types above.
- [ ] **Step 2:** Create `content/inventory.ts` exporting `inventorySection: GuideSection` with one placeholder entry for `/app/inventory`.
- [ ] **Step 3:** Create `index.ts` exporting `guideSections = [inventorySection]`, `findGuideEntry`, `searchGuide`. Longest-prefix wins so `/app/inventory/transfers` beats `/app/inventory`.
- [ ] **Step 4:** Run `npx tsc --noEmit`. Expected: no errors in `features/guide`.
- [ ] **Step 5:** Commit `add guide content model and matcher`.

### Task 2: Guide page and route

**Files:**
- Create: `resources/js/pages/Guide/Index.tsx`
- Modify: `routes/web.php` (add next to the `/app/inventory` routes, same auth middleware group)
- Test: `tests/Feature/UserGuideTest.php` (create via `php artisan make:test --phpunit UserGuideTest`)

**Interfaces:**
- Consumes: `guideSections`, `searchGuide`, `GuideEntry` from `@/features/guide`.
- Produces: route name `app.guide` at `/app/guide` rendering `Guide/Index`; component `default function GuideIndex()` (no props).

- [ ] **Step 1: Write failing tests** in `UserGuideTest`: `test_guest_is_redirected_from_guide` (GET `/app/guide`, assert redirect like other `/app` pages) and `test_member_can_open_guide` (`actingAs` a user as done in an existing `/app` page test, `assertOk()->assertInertia(fn ($page) => $page->component('Guide/Index'))`).
- [ ] **Step 2:** Run `php artisan test --compact --filter=UserGuideTest`. Expected: FAIL (404).
- [ ] **Step 3:** Add the route `Route::get('/app/guide', fn () => Inertia::render('Guide/Index'))->name('app.guide');`.
- [ ] **Step 4:** Build `Guide/Index.tsx` using the same shell/page pattern as `pages/Inventory/Transfers.tsx`: search input, section headings, entry cards (title, benefit, numbered steps, optional tips, "Open page" `Link` to `entry.href`), empty state when `searchGuide` returns nothing.
- [ ] **Step 5:** Run the tests. Expected: PASS. Then `npx tsc --noEmit`.
- [ ] **Step 6:** Commit `add user guide page`.

### Task 3: "?" button and context panel

**Files:**
- Create: `resources/js/components/navigation/GuidePanel.tsx`
- Modify: `resources/js/components/navigation/ContextBar.tsx` (add the button right before `<LanguageSwitcher />`, around line 431)

**Interfaces:**
- Consumes: `findGuideEntry` from `@/features/guide`; current path from the Inertia page (`ContextBar` already reads `pathname`).
- Produces: `GuidePanel({ open, onClose, pathname }: { open: boolean; onClose: () => void; pathname: string })`.

- [ ] **Step 1:** Implement `GuidePanel`: drawer anchored to the inline-end edge (RTL-safe, use logical classes like `end-0`), Escape and backdrop close, shows entry title, benefit, numbered steps, tips; when `findGuideEntry` is null shows a short message plus a link to `/app/guide`; always shows an "Open full guide" link. Focus moves into the drawer on open and returns to the button on close.
- [ ] **Step 2:** In `ContextBar`, add a `CircleHelp` icon button (same size/classes as the pin button, `aria-label` bilingual "Help"/"مساعدة") with `useState` for `open`, rendering `<GuidePanel />`.
- [ ] **Step 3:** Run `npx tsc --noEmit` and `npm run build`. Expected: success.
- [ ] **Step 4:** Verify in the browser at `/app/inventory`: button opens the panel, Escape closes it, Arabic opens on the correct side; on a page without an entry the fallback shows.
- [ ] **Step 5:** Commit `add guide help button and panel`.

### Task 4: Inventory content from the real pages

**Files:**
- Modify: `resources/js/features/guide/content/inventory.ts`
- Read first: `pages/Inventory/Index.tsx`, `Inventory/Transfers.tsx`, `Inventory/Intelligence.tsx`, serials/batches/expiry routes (`routes/web.php` ~lines 750–762), the matching `lib/locales/inventory.ts` labels.

**Interfaces:**
- Consumes: `GuideSection`, `GuideEntry` from Task 1.
- Produces: `inventorySection` with one entry each for: warehouses and stock overview (`/app/inventory`), adjusting stock and stocktake, transfers (`/app/inventory/transfers`), intelligence (`/app/inventory/intelligence`), serial numbers, batches, expiry. Each has `benefit`, 3–7 `steps` using the exact button and field names from `lib/locales/inventory.ts`, and `href`.

- [ ] **Step 1:** Read the listed pages and write each entry's steps from what the UI actually offers; drop any feature the page does not have.
- [ ] **Step 2:** Run `npx tsc --noEmit` and `npm run build`. Expected: success.
- [ ] **Step 3:** Click every "Open page" link in the browser and confirm none 404s. Check `/app/guide` in Arabic and English: every inventory card renders, search finds "تحويل" and "transfer", and the "?" panel shows the right entry on each inventory page.
- [ ] **Step 4:** Commit `add inventory guide content`.
