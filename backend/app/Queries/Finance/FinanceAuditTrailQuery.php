<?php

namespace App\Queries\Finance;

use App\Models\FinanceAuditEvent;
use Illuminate\Database\Eloquent\Collection;

class FinanceAuditTrailQuery
{
    /**
     * The 100 most recent audit events of a finance record.
     *
     * @return Collection<int, FinanceAuditEvent>
     */
    public function for(string $auditableType, int $auditableId): Collection
    {
        return FinanceAuditEvent::query()
            ->where('auditable_type', $auditableType)
            ->where('auditable_id', $auditableId)
            ->latest('id')
            ->limit(100)
            ->get();
    }
}
