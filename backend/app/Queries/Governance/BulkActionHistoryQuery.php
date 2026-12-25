<?php

namespace App\Queries\Governance;

use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bulk archive, restore and edit runs on parties and products.
 * They have no model, so they are read as plain rows.
 */
class BulkActionHistoryQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * The 500 newest bulk actions matching the filters.
     *
     * @param  array<string, mixed>  $filters  validated entity_type, action, user_id, from and to
     * @return Collection<int, array<string, mixed>>
     */
    public function search(array $filters): Collection
    {
        return DB::table('bulk_action_history as history')
            ->leftJoin('users as user', 'user.id', '=', 'history.user_id')
            ->where('history.organization_id', $this->tenant->id())
            ->when($filters['entity_type'] ?? null, fn ($query, $entityType) => $query->where('history.entity_type', $entityType))
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('history.action', $action))
            ->when($filters['user_id'] ?? null, fn ($query, $userId) => $query->where('history.user_id', (int) $userId))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('history.created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('history.created_at', '<=', $to))
            ->latest('history.id')
            ->limit(500)
            ->get([
                'history.id', 'history.entity_type', 'history.action', 'history.record_count', 'history.record_ids',
                'history.changes', 'history.user_id', 'history.created_at', 'user.name as user_name',
            ])
            ->map(fn ($row): array => [
                ...((array) $row),
                'record_ids' => $row->record_ids ? json_decode($row->record_ids, true) : [],
                'changes' => $row->changes ? json_decode($row->changes, true) : null,
            ])
            ->values();
    }
}
