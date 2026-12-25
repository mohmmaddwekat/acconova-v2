# Backend architecture

Goal: any change should touch one small, well-named file, and a new developer should find it by name.

## Layers (a request flows top to bottom)

| Layer | Responsibility | Must not |
|---|---|---|
| Controller | Receive the request, call one Action or Service, return a response. | Hold business rules, build SQL, loop over data. |
| FormRequest | Validate input and authorize. | Query or change data. |
| Action (`app/Actions`) | One business operation, one public method. Example: `ConvertQuotationToInvoice`. | Know about HTTP. |
| Service / ReadModel (`app/Services`) | Shared business logic, or the queries behind a report or screen. | Return HTTP responses. |
| Resource (`app/Http/Resources`) | Shape the JSON the frontend receives. | Query data. |
| Enum | Fixed sets of values (status, type). | Be replaced by free strings. |

## Size limits

- A PHP file stays under 600 lines, a frontend file under 800 (enforced by `tests/Unit/Architecture/FileSizeLimitsTest.php`).
- Existing oversized files are listed in `oversized-files-baseline.json`. They may only shrink.
- When a file drops under the limit, delete its entry from that baseline.
- New behaviour goes into a new, named class. Do not append it to an oversized file.

## How to split a large controller (safe order)

1. Make sure a test protects the behaviour. If none, write a test that pins current behaviour first.
2. Move code without changing its logic (extract class, same bodies).
3. Keep route URLs and response shapes unchanged.
4. Rename for clarity in a separate step.
5. Run the narrowest tests, then Pint.

## Guardrails

- Money flows (ledger, payments, allocations) are never changed without a test that covers them.
- Every tenant query goes through the tenant scope (`BelongsToOrganization` or `TenantContext`).
- Sensitive admin actions write an audit entry (`PlatformAudit::record()`).
