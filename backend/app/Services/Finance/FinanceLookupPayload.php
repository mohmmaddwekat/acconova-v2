<?php

namespace App\Services\Finance;

use App\Models\Department;
use App\Models\FinancialDocument;
use App\Models\GovernmentObligation;
use App\Models\Party;
use App\Models\Product;
use App\Models\TaxRule;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Workspace\WorkspacePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * Everything the finance forms need to open: workspace settings, pickers
 * (parties, products, warehouses, tax rules...) and the user's finance permissions.
 * Each list is only included when the user may use it.
 */
class FinanceLookupPayload
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @return array<string, mixed>
     */
    public function for(User $user): array
    {
        $allows = fn (string $permission): bool => FinanceAuthorization::allows($user, $permission);
        $canSalesView = $allows('finance.sales.view');
        $canSalesManage = $allows('finance.sales.manage');
        $canPurchasesView = $allows('finance.purchases.view');
        $canPurchasesManage = $allows('finance.purchases.manage');
        $canCashView = $allows('finance.cash.view');
        $canCashPay = $allows('finance.cash.pay');
        $canCashReceive = $allows('finance.cash.receive');
        $canTaxesView = $allows('finance.taxes.view');

        $organization = $this->tenant->organization();
        $preferences = $organization->preferences ?? [];

        return [
            'currency' => $preferences['currency'] ?? 'ILS',
            'settings' => $this->settings($organization, $preferences),
            'parties' => ($canSalesView || $canPurchasesView || $canCashView) ? $this->parties($canSalesView) : collect(),
            'products' => ($canSalesView || $canPurchasesView) ? $this->products() : collect(),
            'warehouses' => ($canSalesManage || $canPurchasesManage) ? $this->warehouses() : collect(),
            'departments' => ($canSalesManage || $canPurchasesManage || $canCashPay || $canCashReceive)
                ? Department::query()->orderBy('name')->get(['id', 'name'])
                : collect(),
            'tax_rules' => ($canSalesManage || $canPurchasesManage || $canTaxesView) ? $this->taxRules() : collect(),
            'government_obligations' => ($canTaxesView || $canCashPay) ? $this->obligations() : collect(),
            'permissions' => [
                'sales_view' => $canSalesView,
                'sales_manage' => $canSalesManage,
                'purchases_view' => $canPurchasesView,
                'purchases_manage' => $canPurchasesManage,
                'cash_view' => $canCashView,
                'cash_pay' => $canCashPay,
                'cash_receive' => $canCashReceive,
                'cash_correct' => $allows('finance.cash.correct'),
                'documents_correct' => $allows('finance.documents.correct'),
                'approvals_review' => $allows('finance.approvals.review'),
                'taxes_view' => $canTaxesView,
                'taxes_manage' => $allows('finance.taxes.manage'),
                'recurring_payments_view' => $this->canViewRecurringPayments($user),
            ],
        ];
    }

    private function canViewRecurringPayments(User $user): bool
    {
        $customRole = WorkspacePermissions::custom($user->id, $this->tenant->id());

        return $customRole
            ? in_array('payments.view', $customRole->permissions, true)
            : in_array($this->tenant->role()->value, ['owner', 'admin', 'manager', 'accountant'], true);
    }

    /**
     * @param  array<string, mixed>  $preferences
     * @return array<string, mixed>
     */
    private function settings(object $organization, array $preferences): array
    {
        return [
            'decimal_places' => (int) ($preferences['decimal_places'] ?? 2),
            'payment_methods' => array_values($preferences['payment_methods'] ?? ['bank_transfer', 'card', 'cash', 'check']),
            'validate_check_date' => (bool) ($preferences['validate_check_date'] ?? true),
            'post_dated_checks_pending' => (bool) ($preferences['post_dated_checks_pending'] ?? true),
            'bank_accounts' => array_values($preferences['bank_accounts'] ?? []),
            'organization' => [
                'name' => $organization->name,
                'legal_name' => $preferences['legal_name'] ?? $organization->name,
                'trade_name' => $preferences['trade_name'] ?? $organization->name,
                'support_email' => $preferences['support_email'] ?? '',
                'phone' => $preferences['phone'] ?? '',
                'commercial_registration' => $preferences['commercial_registration'] ?? '',
                'vat_number' => $preferences['vat_number'] ?? '',
                'website' => $preferences['website'] ?? '',
                'country' => $preferences['country'] ?? '',
                'city' => $preferences['city'] ?? '',
                'address' => $preferences['address'] ?? '',
                'invoice_footer' => $preferences['invoice_footer'] ?? '',
                'logo_url' => ! empty($preferences['logo_path'])
                    ? '/api/workspace-settings/logo?v='.urlencode((string) $organization->updated_at?->timestamp)
                    : null,
            ],
            'invoice' => [
                'template' => $preferences['invoice_template'] ?? 'professional',
                'purchase_template' => $preferences['purchase_template'] ?? 'professional',
                'receipt_template' => $preferences['receipt_template'] ?? 'professional',
                'accent_color' => $preferences['invoice_accent_color'] ?? '#2563EB',
                'paper_size' => $preferences['print_paper_size'] ?? 'a4',
                'margins' => $preferences['print_margins'] ?? 'normal',
                'logo_position' => $preferences['logo_position'] ?? 'center',
                'show_logo' => (bool) ($preferences['show_invoice_logo'] ?? true),
                'show_contact' => (bool) ($preferences['show_invoice_contact'] ?? true),
                'show_tax_number' => (bool) ($preferences['show_invoice_tax_number'] ?? true),
                'show_notes' => (bool) ($preferences['show_invoice_notes'] ?? true),
                'show_qr' => (bool) ($preferences['show_invoice_qr'] ?? false),
                'columns' => array_values($preferences['invoice_columns'] ?? ['description', 'quantity', 'unit_price', 'discount', 'tax', 'total']),
            ],
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function parties(bool $withCreditUsage): Collection
    {
        $creditUsage = $withCreditUsage
            ? FinancialDocument::query()
                ->where('kind', 'sale_invoice')
                ->whereIn('status', ['issued', 'partially_paid'])
                ->whereNotNull('party_id')
                ->selectRaw('party_id, SUM(balance_due) as amount')
                ->groupBy('party_id')
                ->pluck('amount', 'party_id')
            : collect();

        return Party::query()
            ->usableForNewBusiness()
            ->with('roles')
            ->orderByRaw('COALESCE(company_name, name)')
            ->limit(500)
            ->get()
            ->map(fn (Party $party): array => [
                'id' => $party->id,
                'name' => $party->company_name ?: $party->name,
                'email' => $party->email,
                'phone' => $party->phone,
                'tax_number' => $party->tax_number,
                'address_line_1' => $party->address_line_1,
                'address_line_2' => $party->address_line_2,
                'city' => $party->city,
                'postal_code' => $party->postal_code,
                'credit_limit' => $party->credit_limit,
                'credit_used' => (string) ($creditUsage[$party->id] ?? '0'),
                'country_code' => $party->country_code,
                'region_code' => $party->state,
                'roles' => $party->roles->pluck('role')->map(fn ($role) => $role->value)->values()->all(),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function products(): Collection
    {
        return Product::query()
            ->usableForNewBusiness()
            ->orderBy('name')
            ->limit(1000)
            ->get()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'type' => $product->type->value,
                'usage' => $product->usage?->value ?? 'both',
                'unit' => $product->unit,
                'unit_price' => $product->unit_price,
                'cost_price' => $product->cost_price,
                'tax_rate' => $product->tax_rate,
                'track_inventory' => (bool) $product->track_inventory,
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function warehouses(): Collection
    {
        return Warehouse::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'is_default'])
            ->map(fn (Warehouse $warehouse): array => [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'is_default' => (bool) $warehouse->is_default,
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function taxRules(): Collection
    {
        return TaxRule::query()
            ->where('active', true)
            ->orderBy('country_code')
            ->orderBy('region_code')
            ->orderBy('name')
            ->get()
            ->map(fn (TaxRule $rule): array => [
                'id' => $rule->id,
                'name' => $rule->name,
                'code' => $rule->code,
                'tax_type' => $rule->tax_type,
                'country_code' => $rule->country_code,
                'region_code' => $rule->region_code,
                'applies_to' => $rule->applies_to,
                'rate' => $rule->rate,
                'inclusive' => (bool) $rule->inclusive,
                'recoverable' => (bool) $rule->recoverable,
                'effective_from' => $rule->effective_from?->format('Y-m-d'),
                'effective_to' => $rule->effective_to?->format('Y-m-d'),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function obligations(): Collection
    {
        return GovernmentObligation::query()
            ->whereIn('status', ['open', 'partial'])
            ->orderBy('due_date')
            ->get()
            ->map(fn (GovernmentObligation $obligation): array => [
                'id' => $obligation->id,
                'title' => $obligation->title,
                'authority_name' => $obligation->authority_name,
                'country_code' => $obligation->country_code,
                'region_code' => $obligation->region_code,
                'due_date' => $obligation->due_date->format('Y-m-d'),
                'amount' => $obligation->amount,
                'paid_total' => $obligation->paid_total,
                'balance_due' => $obligation->balance_due,
                'currency' => $obligation->currency,
                'status' => $obligation->status,
            ]);
    }
}
