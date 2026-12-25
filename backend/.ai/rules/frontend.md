# Frontend structure

## Where code lives

| Place | Holds |
|---|---|
| `resources/js/pages/` | Thin screens. Compose components and hooks. Target under 300 lines. |
| `resources/js/features/<feature>/components` | Components used by one feature. |
| `resources/js/features/<feature>/hooks` | Data loading and state for that feature. |
| `resources/js/components/ui` | Shared building blocks (Select, Dialog, ...). Reuse before creating. |
| `resources/js/lib` | Pure helpers shared across features (`money.ts`, `http.ts`, `i18n.ts`). |

## Rules

- One file, one purpose. A page that grows past 800 lines is split into feature components.
- Do not redefine a helper that exists in `lib/`. Search first (`grep -rn "function formatDate" resources/js`).
- Money in minor units is formatted by `formatMinorMoney` in `lib/money.ts`.
- Styling uses the `--ac-*` design tokens and shared components.
- Run `npx tsc --noEmit` and `npm run build` before finishing.
