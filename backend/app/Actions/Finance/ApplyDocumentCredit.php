<?php

namespace App\Actions\Finance;

use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\User;
use App\Queries\Finance\FinanceDocumentQuery;
use App\Services\Finance\CashMovementService;

class ApplyDocumentCredit
{
    public function __construct(
        private CashMovementService $cash,
        private FinanceDocumentQuery $documents,
    ) {}

    /**
     * Settle part of an invoice from an existing receipt / payment's
     * unallocated balance and return the refreshed invoice.
     */
    public function execute(FinancialDocument $document, User $user, int $movementId, string $amount): FinancialDocument
    {
        $movement = CashMovement::query()->findOrFail($movementId);

        $this->cash->applyAvailableCredit($movement, $document, $amount, $user->id);

        return $this->documents->loadDetail(FinancialDocument::query()->findOrFail($document->id));
    }
}
