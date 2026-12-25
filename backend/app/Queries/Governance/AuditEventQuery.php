<?php

namespace App\Queries\Governance;

use App\Services\Governance\AuditChangeDiff;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * The finance audit trail with a readable record label and link for each event.
 * Events have no model, so they are read as plain rows.
 */
class AuditEventQuery
{
    public function __construct(
        private TenantContext $tenant,
        private AuditChangeDiff $diff,
    ) {}

    /**
     * The 500 newest events matching the filters.
     *
     * @param  array<string, mixed>  $filters  validated user_id, type, action, from, to and search
     * @return list<array<string, mixed>>
     */
    public function search(array $filters): array
    {
        $events = DB::table('finance_audit_events as audit')
            ->leftJoin('users as user', 'user.id', '=', 'audit.created_by')
            ->where('audit.organization_id', $this->tenant->id())
            ->when($filters['user_id'] ?? null, fn ($query, $userId) => $query->where('audit.created_by', (int) $userId))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('audit.auditable_type', $type))
            ->when($filters['action'] ?? null, fn ($query, $action) => $query->where('audit.action', $action))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('audit.created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('audit.created_at', '<=', $to))
            ->when($filters['search'] ?? null, function ($query, $search): void {
                $needle = '%'.$search.'%';

                $query->where(fn ($inner) => $inner->where('audit.action', 'like', $needle)
                    ->orWhere('audit.reason', 'like', $needle)
                    ->orWhere('audit.auditable_type', 'like', $needle)
                    ->orWhere('user.name', 'like', $needle));
            })
            ->latest('audit.id')
            ->limit(500)
            ->get([
                'audit.id', 'audit.auditable_type', 'audit.auditable_id', 'audit.action', 'audit.reason',
                'audit.before_payload', 'audit.after_payload', 'audit.created_by', 'audit.created_at',
                'user.name as created_by_name',
            ]);

        $documents = DB::table('financial_documents')->where('organization_id', $this->tenant->id())
            ->whereIn('id', $events->where('auditable_type', 'FinancialDocument')->pluck('auditable_id'))
            ->get(['id', 'kind', 'number'])->keyBy('id');

        $movements = DB::table('cash_movements')->where('organization_id', $this->tenant->id())
            ->whereIn('id', $events->where('auditable_type', 'CashMovement')->pluck('auditable_id'))
            ->get(['id', 'direction', 'number'])->keyBy('id');

        return $events->map(function ($row) use ($documents, $movements): array {
            $label = '#'.$row->auditable_id;
            $url = null;

            if ($row->auditable_type === 'FinancialDocument' && ($document = $documents->get($row->auditable_id))) {
                $label = $document->number;
                $url = ($document->kind === 'sale_invoice' ? '/app/invoices/sales/' : '/app/invoices/purchases/').$document->id;
            }

            if ($row->auditable_type === 'CashMovement' && ($movement = $movements->get($row->auditable_id))) {
                $label = $movement->number;
                $url = ($movement->direction === 'incoming' ? '/app/receipts/' : '/app/payments/').$movement->id;
            }

            return [
                'id' => $row->id,
                'auditable_type' => $row->auditable_type,
                'auditable_id' => $row->auditable_id,
                'record_label' => $label,
                'action' => $row->action,
                'reason' => $row->reason,
                'created_by' => $row->created_by,
                'created_by_name' => $row->created_by_name,
                'created_at' => $row->created_at,
                'url' => $url,
                'diff' => $this->diff->between($row->before_payload, $row->after_payload),
            ];
        })->values()->all();
    }
}
