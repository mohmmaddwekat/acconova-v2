<?php

namespace App\Queries\Analytics;

use App\Models\FinancialDocument;
use App\Models\PaymentPlan;
use App\Models\Product;
use App\Models\Task;
use App\Models\User;
use App\Services\Analytics\Pulse\PulseCashflowAndFollowUps;
use App\Services\Finance\FinanceAuthorization;
use App\Support\TaskAccess;
use App\Tenancy\TenantContext;

class PulseBriefQuery
{
    public function __construct(private PulseCashflowAndFollowUps $pulse) {}

    /**
     * Counts of what needs attention today, limited to what the user may see.
     *
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        $canSales = FinanceAuthorization::allows($user, 'finance.sales.view');
        $canPurchases = FinanceAuthorization::allows($user, 'finance.purchases.view');
        $canCash = FinanceAuthorization::allows($user, 'finance.cash.view');

        return [
            'overdue_sales' => $canSales ? $this->overdueInvoices('sale_invoice') : 0,
            'overdue_purchases' => $canPurchases ? $this->overdueInvoices('purchase_invoice') : 0,
            'low_stock' => $this->lowStockProducts(),
            'overdue_tasks' => TaskAccess::applyVisible(Task::query()->operational(), $user)
                ->where('status', '!=', 'completed')
                ->whereDate('due_on', '<', today())
                ->count(),
            'due_payments' => $canCash
                ? PaymentPlan::query()
                    ->where('active', true)
                    ->where('direction', 'outgoing')
                    ->whereDate('next_due_on', '<=', today())
                    ->count()
                : 0,
            'inactive_customers' => $this->pulse->inactiveCustomersQuery(app(TenantContext::class)->id(), 90)->count(),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function overdueInvoices(string $kind): int
    {
        return FinancialDocument::query()
            ->where('kind', $kind)
            ->whereIn('status', PulseCashflowAndFollowUps::OPEN_DOCUMENT_STATUSES)
            ->whereDate('due_date', '<', today())
            ->where('balance_due', '>', 0)
            ->count();
    }

    private function lowStockProducts(): int
    {
        return Product::query()
            ->where('track_inventory', true)
            ->where('low_stock_threshold', '>', 0)
            ->withSum('inventoryBalances as on_hand_total', 'on_hand')
            ->get(['id', 'low_stock_threshold'])
            ->filter(fn (Product $product) => (float) ($product->on_hand_total ?? 0) <= (float) $product->low_stock_threshold)
            ->count();
    }
}
