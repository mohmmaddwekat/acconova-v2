<?php

namespace App\Actions\Finance;

use App\Models\FinancialDocument;
use App\Models\User;
use App\Services\Finance\DocumentNoteMentions;
use App\Services\Finance\FinanceDocumentService;

class SaveFinanceDocument
{
    public function __construct(
        private FinanceDocumentService $service,
        private DocumentNoteMentions $mentions,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): FinancialDocument
    {
        $document = $this->service->createDraft($data, $user->id);

        $this->mentions->notify($user, $document, $data['internal_notes'] ?? null, 'finance-notes:create:'.$document->id);

        return $document;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, FinancialDocument $document, array $data): FinancialDocument
    {
        $document = $this->service->updateDraft($document, $data, $user->id);

        $this->mentions->notify(
            $user,
            $document,
            $data['internal_notes'] ?? null,
            'finance-notes:update:'.$document->id.':'.$document->updated_at?->getTimestamp(),
        );

        return $document;
    }
}
