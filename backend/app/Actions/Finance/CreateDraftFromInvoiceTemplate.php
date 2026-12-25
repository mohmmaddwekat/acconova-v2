<?php

namespace App\Actions\Finance;

use App\Models\FinancialDocument;
use App\Models\User;
use App\Services\Finance\InvoiceAutomationService;

class CreateDraftFromInvoiceTemplate
{
    public function __construct(private InvoiceAutomationService $automation) {}

    public function execute(User $user, object $template): FinancialDocument
    {
        $snapshot = json_decode($template->snapshot, true, 512, JSON_THROW_ON_ERROR);

        return $this->automation->createDraft($snapshot, $user->id);
    }
}
