<?php

namespace App\Http\Requests\Finance\Allocation;

/**
 * Applying needs permission to apply credit, and to receive or pay for each
 * kind of movement the plan actually allocates.
 */
class ApplyAutoAllocationRequest extends PreviewAutoAllocationRequest
{
    protected function permission(): string
    {
        return 'finance.documents.apply_credit';
    }

    protected function maxMovements(): int
    {
        return 500;
    }
}
