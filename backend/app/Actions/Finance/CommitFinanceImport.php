<?php

namespace App\Actions\Finance;

use App\Models\User;
use App\Services\Finance\CashMovementService;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\FinanceDocumentService;
use App\Services\Finance\Import\FinanceCashImport;
use App\Services\Finance\Import\FinanceImportSheet;
use App\Services\Finance\Import\FinanceInvoiceImport;

class CommitFinanceImport
{
    public function __construct(
        private FinanceImportSheet $sheet,
        private FinanceCashImport $cashImport,
        private FinanceInvoiceImport $invoiceImport,
        private FinanceDocumentService $documents,
        private CashMovementService $cash,
    ) {}

    /**
     * Import the rows of an uploaded file as invoices or cash movements.
     * A cash file needs the receive and pay permission of every direction it contains.
     *
     * @return array<string, mixed> the import result counts and messages
     */
    public function execute(User $user, string $type, string $path, string $extension): array
    {
        $rows = $this->sheet->readRows($path, $extension);

        [$required] = $this->sheet->requiredColumns($type);
        $missing = array_values(array_diff($required, array_keys($rows[0] ?? [])));

        abort_if($rows === [], 422, 'The uploaded file contains no data rows.');
        abort_if($missing !== [], 422, 'Missing required columns: '.implode(', ', $missing));

        if ($type === 'cash_movements') {
            $directions = collect($rows)->pluck('direction')
                ->map(fn ($value): string => strtolower(trim((string) $value)))
                ->unique();

            if ($directions->contains('incoming')) {
                FinanceAuthorization::authorize($user, 'finance.cash.receive');
            }

            if ($directions->contains('outgoing')) {
                FinanceAuthorization::authorize($user, 'finance.cash.pay');
            }

            return $this->cashImport->importCash($rows, $user->id, $this->cash);
        }

        return $this->invoiceImport->importInvoices(
            $rows,
            $type === 'sales_invoices' ? 'sale_invoice' : 'purchase_invoice',
            $user->id,
            $this->documents,
        );
    }
}
