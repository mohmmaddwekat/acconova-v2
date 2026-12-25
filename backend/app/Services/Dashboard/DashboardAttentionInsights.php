<?php

namespace App\Services\Dashboard;

use App\Enums\OrganizationRole;
use App\Http\Controllers\Staff\StaffController;
use App\Models\FinancialDocument;
use App\Models\Party;
use App\Models\PaymentPlan;
use App\Models\Product;
use App\Models\Task;
use App\Services\Finance\FinanceAuthorization;
use App\Support\TaskAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Dashboard items that need attention: changes since last visit, morning actions, exceptions and low stock.
 */
class DashboardAttentionInsights
{
    /**
     * @return list<array<string, mixed>>
     */
    public function changedSince(
        Request $request,
        int $organizationId,
        CarbonImmutable $since,
    ): array {
        $canViewFinance =
            FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.view',
            )
            || FinanceAuthorization::allows(
                $request->user(),
                'finance.purchases.view',
            )
            || FinanceAuthorization::allows(
                $request->user(),
                'finance.cash.view',
            );

        $finance =
            $canViewFinance
                ? DB::table(
                    'finance_audit_events as audit',
                )
                    ->leftJoin(
                        'users as user',
                        'user.id',
                        '=',
                        'audit.created_by',
                    )
                    ->where(
                        'audit.organization_id',
                        $organizationId,
                    )
                    ->where(
                        'audit.created_at',
                        '>',
                        $since,
                    )
                    ->latest(
                        'audit.id',
                    )
                    ->limit(12)
                    ->get([
                        'audit.id',
                        'audit.auditable_type',
                        'audit.auditable_id',
                        'audit.action',
                        'audit.reason',
                        'audit.created_at',
                        'user.name as actor',
                    ])
                    ->map(
                        fn ($row): array => [
                            'key' => 'finance-'
                                .$row->id,
                            'kind' => 'finance',
                            'title' => $row->action
                                .' · '
                                .$row
                                    ->auditable_type
                                .' #'
                                .$row
                                    ->auditable_id,
                            'detail' => $row->reason,
                            'actor' => $row->actor,
                            'created_at' => $row->created_at,
                            'url' => '/app/audit',
                        ],
                    )
                : collect();

        $canViewBulkAudit =
            in_array(
                app(
                    TenantContext::class,
                )->role(),
                [
                    OrganizationRole::Owner,
                    OrganizationRole::Admin,
                    OrganizationRole::Manager,
                ],
                true,
            );

        $bulk =
            $canViewBulkAudit
                ? DB::table(
                    'bulk_action_history as history',
                )
                    ->leftJoin(
                        'users as user',
                        'user.id',
                        '=',
                        'history.user_id',
                    )
                    ->where(
                        'history.organization_id',
                        $organizationId,
                    )
                    ->where(
                        'history.created_at',
                        '>',
                        $since,
                    )
                    ->latest(
                        'history.id',
                    )
                    ->limit(8)
                    ->get([
                        'history.id',
                        'history.entity_type',
                        'history.action',
                        'history.record_count',
                        'history.created_at',
                        'user.name as actor',
                    ])
                    ->map(
                        fn ($row): array => [
                            'key' => 'bulk-'
                                .$row->id,
                            'kind' => 'bulk',
                            'title' => $row->action
                                .' · '
                                .$row
                                    ->record_count
                                .' '
                                .$row
                                    ->entity_type,
                            'detail' => null,
                            'actor' => $row->actor,
                            'created_at' => $row->created_at,
                            'url' => '/app/audit/bulk-actions',
                        ],
                    )
                : collect();

        $parties =
            Gate::forUser(
                $request->user(),
            )->allows(
                'viewAny',
                Party::class,
            )
                ? Party::query()
                    ->where(
                        'updated_at',
                        '>',
                        $since,
                    )
                    ->latest(
                        'updated_at',
                    )
                    ->limit(6)
                    ->get([
                        'id',
                        'type',
                        'name',
                        'company_name',
                        'updated_at',
                    ])
                    ->map(
                        fn (
                            Party $row,
                        ): array => [
                            'key' => 'party-'
                                .$row->id,
                            'kind' => 'party',
                            'title' => $row->company_name
                                ?: $row->name
                                ?: 'Party #'
                                    .$row->id,
                            'detail' => 'Customer / supplier record updated',
                            'actor' => null,
                            'created_at' => $row->updated_at,
                            'url' => '/app/parties?focus='
                                .$row->id,
                        ],
                    )
                : collect();

        $products =
            Gate::forUser(
                $request->user(),
            )->allows(
                'viewAny',
                Product::class,
            )
                ? Product::query()
                    ->where(
                        'updated_at',
                        '>',
                        $since,
                    )
                    ->latest(
                        'updated_at',
                    )
                    ->limit(6)
                    ->get([
                        'id',
                        'name',
                        'updated_at',
                    ])
                    ->map(
                        fn (
                            Product $row,
                        ): array => [
                            'key' => 'product-'
                                .$row->id,
                            'kind' => 'product',
                            'title' => $row->name,
                            'detail' => 'Product record updated',
                            'actor' => null,
                            'created_at' => $row->updated_at,
                            'url' => '/app/products?focus='
                                .$row->id,
                        ],
                    )
                : collect();

        $tasks =
            TaskAccess::applyVisible(
                Task::query()
                    ->operational(),
                $request->user(),
            )
                ->where(
                    'updated_at',
                    '>',
                    $since,
                )
                ->latest(
                    'updated_at',
                )
                ->limit(8)
                ->get([
                    'id',
                    'title',
                    'status',
                    'updated_at',
                ])
                ->map(
                    fn (
                        Task $row,
                    ): array => [
                        'key' => 'task-'
                            .$row->id,
                        'kind' => 'task',
                        'title' => $row->title,
                        'detail' => $row->status,
                        'actor' => null,
                        'created_at' => $row->updated_at,
                        'url' => '/app/task-management/'
                            .$row->id,
                    ],
                );

        return $finance
            ->concat($bulk)
            ->concat($parties)
            ->concat($products)
            ->concat($tasks)
            ->sortByDesc(
                fn (
                    array $row,
                ) => $row['created_at'],
            )
            ->take(20)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function morningActions(
        Request $request,
        int $organizationId,
    ): array {
        $items = collect();

        if (
            FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.view',
            )
        ) {
            $count = FinancialDocument::query()
                ->where(
                    'kind',
                    'sale_invoice',
                )
                ->whereIn(
                    'status',
                    [
                        'issued',
                        'partially_paid',
                    ],
                )
                ->whereDate(
                    'due_date',
                    '<',
                    today(),
                )
                ->where(
                    'balance_due',
                    '>',
                    0,
                )
                ->count();

            if ($count) {
                $items->push([
                    'kind' => 'overdue_sales',
                    'title' => 'Collect overdue sales invoices',
                    'count' => $count,
                    'priority' => 'high',
                    'url' => '/app/reports/ar-aging',
                ]);
            }
        }

        $overdueTasks =
            TaskAccess::applyVisible(
                Task::query()
                    ->operational(),
                $request->user(),
            )
                ->where(
                    'status',
                    '!=',
                    'completed',
                )
                ->whereDate(
                    'due_on',
                    '<',
                    today(),
                )
                ->count();

        if (
            $overdueTasks
            > 0
        ) {
            $items->push([
                'kind' => 'overdue_tasks',
                'title' => 'Review overdue tasks',
                'count' => $overdueTasks,
                'priority' => 'high',
                'url' => '/app/task-management',
            ]);
        }

        $followUps =
            (int) DB::table(
                'record_reminders',
            )
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->where(
                    'user_id',
                    $request->user()->id,
                )
                ->whereNull(
                    'completed_at',
                )
                ->where(
                    'due_at',
                    '<=',
                    now()
                        ->endOfDay(),
                )
                ->count();

        if (
            $followUps > 0
        ) {
            $items->push([
                'kind' => 'follow_ups',
                'title' => 'Complete due follow-ups',
                'count' => $followUps,
                'priority' => 'medium',
                'url' => '/app/notifications',
            ]);
        }

        if (
            FinanceAuthorization::allows(
                $request->user(),
                'finance.cash.view',
            )
        ) {
            $duePayments =
                PaymentPlan::query()
                    ->where(
                        'active',
                        true,
                    )
                    ->where(
                        'direction',
                        'outgoing',
                    )
                    ->whereDate(
                        'next_due_on',
                        '<=',
                        today(),
                    )
                    ->count();

            if (
                $duePayments > 0
            ) {
                $items->push([
                    'kind' => 'due_payments',
                    'title' => 'Process due payments',
                    'count' => $duePayments,
                    'priority' => 'medium',
                    'url' => '/app/payments?view=recurring',
                ]);
            }
        }

        if (
            Gate::forUser(
                $request->user(),
            )->allows(
                'viewAny',
                Product::class,
            )
        ) {
            $lowStock =
                $this->lowStockCount(
                    $organizationId,
                );

            if (
                $lowStock > 0
            ) {
                $items->push([
                    'kind' => 'low_stock',
                    'title' => 'Replenish low stock',
                    'count' => $lowStock,
                    'priority' => 'medium',
                    'url' => '/app/inventory/intelligence',
                ]);
            }
        }

        $approvals =
            FinanceAuthorization::allows(
                $request->user(),
                'finance.approvals.review',
            )
                ? (int) DB::table(
                    'approval_requests',
                )
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->where(
                        'status',
                        'pending',
                    )
                    ->count()
                : 0;

        if (
            $approvals > 0
        ) {
            $items->push([
                'kind' => 'approvals',
                'title' => 'Review pending approvals',
                'count' => $approvals,
                'priority' => 'high',
                'url' => '/app/finance/approvals',
            ]);
        }

        $ordered =
            $items
                ->sortBy(
                    fn (
                        array $item,
                    ): int => $item['priority']
                        === 'high'
                            ? 0
                            : 1,
                )
                ->values();

        return [
            'total_actions' => (int) $ordered
                ->sum(
                    'count',
                ),
            'items' => $ordered
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function exceptions(
        Request $request,
        int $organizationId,
    ): array {
        $items = collect();

        if (
            Gate::forUser(
                $request->user(),
            )->allows(
                'viewAny',
                Product::class,
            )
        ) {
            $lowStock =
                $this->lowStockCount(
                    $organizationId,
                );

            if ($lowStock) {
                $items->push([
                    'kind' => 'low_stock',
                    'severity' => 'warning',
                    'title' => 'Products below low-stock threshold',
                    'count' => $lowStock,
                    'url' => '/app/inventory/intelligence',
                ]);
            }
        }

        $approvals =
            FinanceAuthorization::allows(
                $request->user(),
                'finance.approvals.review',
            )
                ? (int) DB::table(
                    'approval_requests',
                )
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->where(
                        'status',
                        'pending',
                    )
                    ->count()
                : 0;

        if ($approvals) {
            $items->push([
                'kind' => 'approval',
                'severity' => 'decision',
                'title' => 'Transactions awaiting approval',
                'count' => $approvals,
                'url' => '/app/finance/approvals',
            ]);
        }

        if (
            FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.view',
            )
        ) {
            $overdue =
                FinancialDocument::query()
                    ->where(
                        'kind',
                        'sale_invoice',
                    )
                    ->whereIn(
                        'status',
                        [
                            'issued',
                            'partially_paid',
                        ],
                    )
                    ->whereDate(
                        'due_date',
                        '<',
                        today(),
                    )
                    ->where(
                        'balance_due',
                        '>',
                        0,
                    )
                    ->count();

            if ($overdue) {
                $items->push([
                    'kind' => 'overdue_receivables',
                    'severity' => 'critical',
                    'title' => 'Overdue customer invoices',
                    'count' => $overdue,
                    'url' => '/app/reports/ar-aging',
                ]);
            }
        }

        $canViewExpiringDocuments =
            StaffController::allowed(
                'staff.view',
            )
            || StaffController::allowed(
                'staff.team_view',
            )
            || Gate::forUser(
                $request->user(),
            )->allows(
                'viewAny',
                Party::class,
            );

        $expiredDocuments =
            $canViewExpiringDocuments
                ? (int) DB::table(
                    'expiring_documents',
                )
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->where(
                        'status',
                        'active',
                    )
                    ->whereDate(
                        'expires_on',
                        '<',
                        today(),
                    )
                    ->count()
                : 0;

        if (
            $expiredDocuments
            > 0
        ) {
            $items->push([
                'kind' => 'expired_documents',
                'severity' => 'critical',
                'title' => 'Expired tracked documents',
                'count' => $expiredDocuments,
                'url' => '/app/documents/expiry',
            ]);
        }

        return [
            'total' => (int) $items
                ->sum(
                    'count',
                ),
            'items' => $items
                ->values()
                ->all(),
        ];
    }

    public function lowStockCount(
        int $organizationId,
    ): int {
        return Product::withoutGlobalScopes()
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'track_inventory',
                true,
            )
            ->where(
                'low_stock_threshold',
                '>',
                0,
            )
            ->withSum(
                'inventoryBalances as on_hand_total',
                'on_hand',
            )
            ->get([
                'id',
                'low_stock_threshold',
            ])
            ->filter(
                fn (
                    Product $product,
                ): bool => (float) (
                    $product
                        ->on_hand_total
                    ?? 0
                )
                    <= (float) $product
                        ->low_stock_threshold,
            )
            ->count();
    }
}
