# Naming

A name must say what the thing is for. A reader should not need to open the file to guess.

## PHP

| Thing | Convention | Good | Avoid |
|---|---|---|---|
| Controller | Noun for the resource | `QuotationController` | `CommercialOperationsController` |
| Action | Verb + object | `ConvertQuotationToInvoice`, `RecordSupplierPayment` | `QuotationHandler` |
| Service | Noun for the capability | `LedgerPostingService` | `Helper`, `Manager`, `Utils` |
| Read model | `<Screen>ReadModel` | `CollectionsReadModel` | `DataService` |
| Method | Verb that states the effect | `convertToInvoice`, `calculateRemainingBalance` | `convert`, `handle`, `process`, `run` |
| Boolean | `is` / `has` / `can` | `isOverdue`, `canBeConverted` | `overdue`, `flag` |
| Variable | The domain thing | `$overdueInvoice`, `$remainingBalance` | `$row`, `$data`, `$item`, `$payload` |

`$row`, `$data` and similar are acceptable only inside a closure of a few lines.

## Frontend (TypeScript / React)

| Thing | Convention | Good | Avoid |
|---|---|---|---|
| Component | PascalCase noun | `QuotationTable` | `Table2`, `Index` for non-pages |
| Hook | `use` + what it provides | `useQuotations` | `useData` |
| Formatter | `format` + what | `formatMinorMoney` | `money`, `fmt` |
| Event handler | `handle` + event | `handleConvertClick` | `onClick2` |
| API function | verb + resource | `convertQuotationToInvoice` | `post1` |

## General

- Use the same word for the same concept everywhere (invoice, not bill in one place and receipt in another).
- No abbreviations a new developer would not recognize.
- Comments explain why, never what.
