<?php

namespace App\Services\Finance;

use App\Models\FinancialDocument;
use App\Models\User;
use App\Services\Collaboration\MentionNotifier;
use App\Tenancy\TenantContext;

class DocumentNoteMentions
{
    public function __construct(private MentionNotifier $mentions) {}

    /**
     * Notify teammates @mentioned in the invoice's internal notes.
     */
    public function notify(User $author, FinancialDocument $document, ?string $notes, string $eventKey): void
    {
        $this->mentions->notify(
            app(TenantContext::class)->id(),
            $author,
            (string) $notes,
            $eventKey,
            $document->isSale() ? '/app/invoices/sales/'.$document->id : '/app/invoices/purchases/'.$document->id,
        );
    }
}
