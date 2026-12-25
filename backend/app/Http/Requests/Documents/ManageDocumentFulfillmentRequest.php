<?php

namespace App\Http\Requests\Documents;

/**
 * Requires permission to manage the invoice (no body to validate).
 */
class ManageDocumentFulfillmentRequest extends DocumentFulfillmentRequest
{
    protected function managesDocument(): bool
    {
        return true;
    }
}
