<?php

namespace App\Services\Controls;

use Illuminate\Http\Request;

/**
 * Maps each business-control feature slug to the service methods that list,
 * create and update it. An operation a feature does not declare is a 404.
 */
class ControlFeatureRegistry
{
    /**
     * `index_with_request` marks list methods that also need the request.
     *
     * @var array<string, array{service: class-string, index: string, index_with_request?: bool, store?: string, update?: string}>
     */
    private const FEATURES = [
        'expiry-alerts' => ['service' => ExpiringDocumentControl::class, 'index' => 'expiryAlerts'],
        'landed-costs' => ['service' => LandedCostControl::class, 'index' => 'landedCosts', 'store' => 'storeLandedCost', 'update' => 'updateLandedCost'],
        'exchange-rates' => ['service' => ControlInsights::class, 'index' => 'exchangeRates'],
        'budgets' => ['service' => BudgetControl::class, 'index' => 'budgets', 'store' => 'storeBudget'],
        'spending-limits' => ['service' => SpendingLimitControl::class, 'index' => 'spendingLimits', 'store' => 'storeSpendingLimit', 'update' => 'updateSpendingLimit'],
        'expense-claims' => ['service' => ExpenseClaimControl::class, 'index' => 'expenseClaims', 'index_with_request' => true, 'store' => 'storeExpenseClaim', 'update' => 'updateExpenseClaim'],
        'petty-cash' => ['service' => PettyCashControl::class, 'index' => 'pettyCash', 'store' => 'storePettyCashFund', 'update' => 'updatePettyCashFund'],
        'recurring-expenses' => ['service' => RecurringExpenseControl::class, 'index' => 'recurringExpenses', 'store' => 'storeRecurringExpense', 'update' => 'updateRecurringExpense'],
        'contracts' => ['service' => ContractControl::class, 'index' => 'contracts', 'store' => 'storeContract', 'update' => 'updateContract'],
        'document-expiry' => ['service' => ExpiringDocumentControl::class, 'index' => 'expiringDocuments', 'store' => 'storeExpiringDocument', 'update' => 'updateExpiringDocument'],
        'data-quality' => ['service' => ControlInsights::class, 'index' => 'dataQuality'],
    ];

    /**
     * @return array<mixed>
     */
    public function index(string $feature, Request $request, int $organizationId): array
    {
        $definition = $this->definition($feature, 'index');

        $arguments = ($definition['index_with_request'] ?? false)
            ? [$request, $organizationId]
            : [$organizationId];

        return app($definition['service'])->{$definition['index']}(...$arguments);
    }

    public function store(string $feature, Request $request, int $organizationId): object
    {
        $definition = $this->definition($feature, 'store');

        return app($definition['service'])->{$definition['store']}($request, $organizationId);
    }

    public function update(string $feature, Request $request, int $organizationId, int $record): object
    {
        $definition = $this->definition($feature, 'update');

        return app($definition['service'])->{$definition['update']}($request, $organizationId, $record);
    }

    /**
     * @return array{service: class-string, index: string, index_with_request?: bool, store?: string, update?: string}
     */
    private function definition(string $feature, string $operation): array
    {
        $definition = self::FEATURES[$feature] ?? null;

        abort_unless($definition !== null && isset($definition[$operation]), 404);

        return $definition;
    }
}
