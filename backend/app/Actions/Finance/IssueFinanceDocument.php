<?php

namespace App\Actions\Finance;

use App\Models\FinancialDocument;
use App\Models\User;
use App\Services\Finance\FinanceDocumentService;
use App\Services\Governance\ApprovalWorkflowService;

class IssueFinanceDocument
{
    public function __construct(
        private FinanceDocumentService $service,
        private ApprovalWorkflowService $approvals,
    ) {}

    public function execute(FinancialDocument $document, User $user, bool $acknowledgeWarnings): FinancialDocument
    {
        $this->approvals->assertDocumentApproved($document, $user->id);

        return $this->service->issue($document, $user->id, $acknowledgeWarnings);
    }
}
