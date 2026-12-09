<?php

namespace App\Services\Reports;

use Illuminate\Database\Query\Builder;

/**
 * Posted receipts and payments use the same recognition rule on both sides.
 * Pending cheques are recorded settlement instruments, not physical cash.
 */
class RecordedSettlementScope
{
    public static function apply(Builder $query, string $prefix = ''): Builder
    {
        return $query->where(fn ($q) => $q->where($prefix.'method', '!=', 'check')
            ->orWhere(fn ($check) => $check->where($prefix.'method', 'check')
                ->where(fn ($status) => $status->whereNull($prefix.'check_status')
                    ->orWhereIn($prefix.'check_status', ['pending', 'cleared']))));
    }
}
