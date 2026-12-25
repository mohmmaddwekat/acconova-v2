<?php

namespace App\Services\Workspace\Permissions;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Maps an HTTP request to the permission it requires.
 */
class RequestPermissionResolver
{
    public static function resolveRequestPermission(Request $request): ?string
    {
        $method = strtoupper($request->method());
        $path = trim($request->path(), '/');

        if (
            $path === 'api/team-space'
            && $method === 'POST'
        ) {
            return $request->input('kind') === 'group'
                ? 'teamspace.groups.create'
                : 'teamspace.view';
        }

        // Dynamic business-control features.
        if (Str::is('api/control/*', $path)) {
            if (Str::is('api/control/expense-claims/*/receipt', $path)) {
                return $method === 'GET'
                    ? 'controls.expense_claims.view'
                    : 'controls.expense_claims.receipts.manage';
            }

            if (Str::is('api/control/petty-cash/*/transactions', $path)) {
                return 'controls.petty_cash.transactions.manage';
            }

            $feature = (string) $request->route('feature');
            $map = [
                'expiry-alerts' => 'controls.expiry_alerts',
                'landed-costs' => 'controls.landed_costs',
                'exchange-rates' => 'controls.exchange_rates',
                'budgets' => 'controls.budgets',
                'spending-limits' => 'controls.spending_limits',
                'expense-claims' => 'controls.expense_claims',
                'petty-cash' => 'controls.petty_cash',
                'recurring-expenses' => 'controls.recurring_expenses',
                'contracts' => 'controls.contracts',
                'document-expiry' => 'controls.document_expiry',
                'data-quality' => 'controls.data_quality',
            ];

            if (isset($map[$feature])) {
                if ($feature === 'expense-claims' && $method === 'POST') {
                    return 'controls.expense_claims.create';
                }

                return $map[$feature].($method === 'GET' ? '.view' : '.manage');
            }

            if (Str::is('api/control-lookups', $path)) {
                return 'controls.lookups.view';
            }
        }

        if ($path === 'api/control-lookups') {
            return 'controls.lookups.view';
        }

        // Dynamic commercial-operation features.
        if (Str::is('api/operations/*', $path)) {
            if (Str::is('api/operations/unallocated/*/prepare-allocation', $path)) {
                return 'operations.unallocated.allocate';
            }

            if (Str::is('api/operations/warranties/*/claims*', $path)) {
                return 'operations.warranties.manage';
            }

            $feature = (string) $request->route('feature');
            $slug = [
                'ar-aging' => 'ar_aging',
                'ap-aging' => 'ap_aging',
                'sales-orders' => 'sales_orders',
                'purchase-orders' => 'purchase_orders',
            ][$feature] ?? $feature;

            $viewOnly = [
                'unallocated',
                'collections',
                'ar_aging',
                'ap_aging',
                'backorders',
            ];

            $convertible = [
                'quotations',
                'proformas',
                'sales_orders',
                'purchase_orders',
            ];

            if (in_array($slug, $convertible, true) && Str::is('api/operations/*/*/convert', $path)) {
                return 'operations.'.$slug.'.convert';
            }

            if (in_array($slug, $viewOnly, true)) {
                return 'operations.'.$slug.'.view';
            }

            if (in_array($slug, [
                'promises',
                'pipeline',
                'returns',
                'warranties',
                'serials',
                'batches',
                ...$convertible,
            ], true)) {
                return 'operations.'.$slug.($method === 'GET' ? '.view' : '.manage');
            }
        }

        $rules = [
            // Products.
            ['GET', 'api/products/*/360', 'products.insights.view'],
            ['GET', 'api/products/import-template', 'products.import.preview'],
            ['POST', 'api/products/import/preview', 'products.import.preview'],
            ['POST', 'api/products/import', 'products.import.commit'],
            ['GET', 'api/products/export/*', 'products.export'],
            ['POST', 'api/products/bulk-action', 'products.bulk.actions'],
            ['POST', 'api/products/bulk-edit', 'products.bulk.edit'],
            ['DELETE', 'api/products/*/permanent', 'products.delete_permanent'],
            ['GET', 'api/products/*/production-recipe', 'products.production_recipe.view'],
            ['POST', 'api/products/*/production-recipe', 'products.production_recipe.manage'],
            ['GET', 'api/products/*/production', 'products.production_history.view'],
            ['GET', 'api/products/*/service-operations', 'products.service_operations.view'],

            // Parties.
            ['GET', 'api/parties/*/account', 'parties.account.view'],
            ['PATCH', 'api/parties/*/opening-balances', 'parties.account.opening_balance.manage'],
            ['DELETE', 'api/parties/*/opening-balances/*', 'parties.account.opening_balance.manage'],
            ['GET', 'api/parties/*/360', 'parties.insights.view'],
            ['PATCH', 'api/parties/*/notes', 'parties.notes.update'],
            ['GET', 'api/parties/import-template', 'parties.import.preview'],
            ['POST', 'api/parties/import/preview', 'parties.import.preview'],
            ['POST', 'api/parties/import', 'parties.import.commit'],
            ['GET', 'api/parties/export/*', 'parties.export'],
            ['POST', 'api/parties/bulk', 'parties.bulk.actions'],
            ['POST', 'api/parties/bulk-edit', 'parties.bulk.edit'],
            ['DELETE', 'api/parties/*/permanent', 'parties.delete_permanent'],
            ['GET', 'api/parties/*/prices', 'parties.pricing.view'],
            ['POST', 'api/parties/*/prices', 'parties.pricing.manage'],
            ['DELETE', 'api/parties/*/prices/*', 'parties.pricing.manage'],

            // Inventory and production.
            ['GET', 'api/inventory/overview', 'inventory.overview.view'],
            ['GET', 'api/inventory/intelligence', 'inventory.intelligence.view'],
            ['GET', 'api/inventory/products/*', 'inventory.product.view'],
            ['PATCH', 'api/inventory/products/*/settings', 'inventory.product_settings.manage'],
            ['POST', 'api/inventory/products/*/opening-stock', 'inventory.opening_stock.manage'],
            ['POST', 'api/inventory/products/*/adjust', 'inventory.adjustments.manage'],
            ['POST', 'api/inventory/products/*/transfer', 'inventory.stock_transfer.manage'],
            ['GET', 'api/inventory/transfer-requests', 'inventory.transfer_requests.view'],
            ['POST', 'api/inventory/transfer-requests', 'inventory.transfer_requests.create'],
            ['PATCH', 'api/inventory/transfer-requests/*', 'inventory.transfer_requests.review'],
            ['GET', 'api/warehouses', 'inventory.warehouses.view'],
            ['GET', 'api/warehouses/*/inventory-products', 'inventory.warehouses.view'],
            ['POST', 'api/warehouses', 'inventory.warehouses.manage'],
            ['PATCH', 'api/warehouses/*', 'inventory.warehouses.manage'],
            ['POST', 'api/warehouses/*/default', 'inventory.warehouses.default.manage'],
            ['DELETE', 'api/warehouses/*/permanent', 'inventory.warehouses.delete_permanent'],
            ['DELETE', 'api/warehouses/*', 'inventory.warehouses.archive'],
            ['POST', 'api/warehouses/*/restore', 'inventory.warehouses.archive'],
            ['POST', 'api/products/*/production', 'production.runs.post'],
            ['GET', 'api/production-runs', 'production.runs.view'],
            ['GET', 'api/production-runs/*', 'production.runs.view'],
            ['POST', 'api/production-runs', 'production.runs.create'],
            ['PATCH', 'api/production-runs/*', 'production.runs.update'],
            ['DELETE', 'api/production-runs/*', 'production.runs.delete'],
            ['POST', 'api/production-runs/*/post', 'production.runs.post'],
            ['POST', 'api/production-runs/*/reverse', 'production.runs.reverse'],
            ['POST', 'api/production-runs/*/outputs/*/reverse', 'production.runs.reverse'],

            // Invoice automation and document lifecycle.
            ['GET', 'api/finance/invoice-automation', 'finance.automation.view'],
            ['POST', 'api/finance/documents/*/templates', 'finance.automation.templates.manage'],
            ['POST', 'api/finance/invoice-templates/*/create-draft', 'finance.automation.templates.manage'],
            ['DELETE', 'api/finance/invoice-templates/*', 'finance.automation.templates.manage'],
            ['POST', 'api/finance/documents/*/recurring', 'finance.automation.recurring.manage'],
            ['PATCH', 'api/finance/recurring-invoices/*', 'finance.automation.recurring.manage'],
            ['DELETE', 'api/finance/recurring-invoices/*', 'finance.automation.recurring.manage'],
            ['GET', 'api/finance-import/template/*', 'finance.import.template'],
            ['POST', 'api/finance-import/preview', 'finance.import.preview'],
            ['POST', 'api/finance-import/commit', 'finance.import.commit'],
            ['GET', 'api/finance/lookups', 'finance.lookups.view'],
            ['GET', 'api/finance/reference-price', 'finance.reference_price.view'],
            ['POST', 'api/finance/documents', 'finance.documents.create'],
            ['POST', 'api/finance/documents/merge-same-day', 'finance.documents.create'],
            ['POST', 'api/finance/quick-entry', 'finance.documents.create'],
            ['PATCH', 'api/finance/documents/*', 'finance.documents.update'],
            ['DELETE', 'api/finance/documents/*', 'finance.documents.delete'],
            ['POST', 'api/finance/documents/*/issue', 'finance.documents.issue'],
            ['POST', 'api/finance/documents/*/correct', 'finance.documents.correct'],
            ['POST', 'api/finance/documents/*/void', 'finance.documents.void'],
            ['POST', 'api/finance/documents/*/apply-credit', 'finance.documents.apply_credit'],
            ['POST', 'api/finance/auto-allocation/preview', 'finance.cash.view'],
            ['POST', 'api/finance/auto-allocation/apply', 'finance.documents.apply_credit'],
            ['GET', 'api/finance/dispatch-certificates', 'finance.fulfillments.view'],
            ['POST', 'api/finance/dispatch-certificates', 'finance.fulfillments.manage'],
            ['PATCH', 'api/finance/dispatch-certificates/*', 'finance.fulfillments.manage'],
            ['GET', 'api/finance/tax-invoice-prints', 'finance.fulfillments.view'],
            ['POST', 'api/finance/tax-invoice-prints', 'finance.fulfillments.manage'],
            ['PATCH', 'api/finance/tax-invoice-prints/*', 'finance.fulfillments.manage'],
            ['GET', 'api/finance/documents/*/fulfillments', 'finance.fulfillments.view'],
            ['POST', 'api/finance/documents/*/fulfillments', 'finance.fulfillments.manage'],
            ['DELETE', 'api/finance/documents/*/fulfillments/*', 'finance.fulfillments.manage'],

            // Cash.
            ['POST', 'api/finance/cash-movements/duplicate-check', 'finance.cash.duplicate_check'],
            ['POST', 'api/finance/cash-movements', 'finance.cash.create'],
            ['PATCH', 'api/finance/cash-movements/*', 'finance.cash.update'],
            ['POST', 'api/finance/cash-movements/*/post', 'finance.cash.post'],
            ['POST', 'api/finance/cash-movements/*/reverse', 'finance.cash.reverse'],
            ['POST', 'api/finance/cash-movements/*/correct', 'finance.cash.correct'],
            ['PATCH', 'api/finance/cash-movements/*/check-status', 'finance.cash.check_status'],

            // Tax / approvals / requisitions / reconciliation.
            ['GET', 'api/approval-requests', 'finance.approvals.view'],
            ['PATCH', 'api/approval-requests/*', 'finance.approvals.review'],
            ['POST', 'api/finance/tax-rules', 'finance.taxes.rules.manage'],
            ['PATCH', 'api/finance/tax-rules/*', 'finance.taxes.rules.manage'],
            ['POST', 'api/finance/government-obligations', 'finance.taxes.obligations.manage'],
            ['GET', 'api/purchase-requisitions', 'finance.requisitions.view'],
            ['POST', 'api/purchase-requisitions', 'finance.requisitions.create'],
            ['PATCH', 'api/purchase-requisitions/*/review', 'finance.requisitions.review'],
            ['POST', 'api/purchase-requisitions/*/convert', 'finance.requisitions.convert'],
            ['GET', 'api/bank-reconciliation', 'finance.reconciliation.view'],
            ['POST', 'api/bank-reconciliation/import', 'finance.reconciliation.import'],
            ['GET', 'api/bank-reconciliation/*/candidates', 'finance.reconciliation.view'],
            ['POST', 'api/bank-reconciliation/*/match', 'finance.reconciliation.match'],
            ['POST', 'api/bank-reconciliation/*/ignore', 'finance.reconciliation.ignore'],

            // Payment plans.
            ['GET', 'api/payment-plans/reminders', 'payments.reminders.view'],
            ['GET', 'api/payment-records', 'payments.history.view'],
            ['PATCH', 'api/payment-plans/*', 'payments.plans.toggle'],

            // Reports.
            ['GET', 'api/report-builder', 'reports.builder.view'],
            ['POST', 'api/report-builder', 'reports.builder.create'],
            ['PATCH', 'api/report-builder/*', 'reports.builder.update'],
            ['DELETE', 'api/report-builder/*', 'reports.builder.delete'],
            ['POST', 'api/report-builder/run', 'reports.builder.run'],
            ['GET', 'api/report-builder/*/versions', 'reports.builder.versions.view'],
            ['POST', 'api/report-builder/*/versions/*/restore', 'reports.builder.versions.restore'],
            ['GET', 'api/report-studio', 'reports.studio.view'],
            ['POST', 'api/report-studio/run', 'reports.studio.run'],
            ['POST', 'api/report-studio/drill-down', 'reports.studio.drill_down'],
            ['POST', 'api/report-studio/visualizations', 'reports.studio.visualizations.manage'],
            ['POST', 'api/report-studio/configuration', 'reports.studio.configuration.manage'],
            ['POST', 'api/report-studio/natural-language', 'reports.studio.natural_language'],
            ['POST', 'api/report-studio/snapshots', 'reports.studio.snapshots.create'],
            ['POST', 'api/report-studio/annotations', 'reports.studio.annotations.manage'],
            ['POST', 'api/report-studio/comments', 'reports.studio.comments.manage'],
            ['POST', 'api/report-studio/approvals', 'reports.studio.approvals.review'],
            ['POST', 'api/report-studio/targets', 'reports.studio.targets.manage'],
            ['POST', 'api/report-studio/presets', 'reports.studio.presets.manage'],
            ['POST', 'api/report-studio/boards', 'reports.studio.boards.manage'],
            ['GET', 'api/scheduled-reports', 'reports.scheduled.view'],
            ['POST', 'api/scheduled-reports', 'reports.scheduled.create'],
            ['PATCH', 'api/scheduled-reports/*', 'reports.scheduled.update'],
            ['POST', 'api/scheduled-reports/*/run', 'reports.scheduled.run'],

            // Dashboard intelligence.
            ['GET', 'api/dashboard-intelligence', 'dashboard.view'],
            ['PATCH', 'api/dashboard-intelligence/preferences', 'dashboard.customize'],
            ['POST', 'api/dashboard-intelligence/kpi-targets', 'dashboard.targets.manage'],
            ['PATCH', 'api/dashboard-intelligence/kpi-targets/*', 'dashboard.targets.manage'],
            ['DELETE', 'api/dashboard-intelligence/kpi-targets/*', 'dashboard.targets.manage'],
            ['GET', 'api/business-pulse/brief', 'intelligence.business_pulse.view'],
            ['GET', 'api/business-pulse/follow-ups', 'intelligence.followups.view'],
            ['GET', 'api/business-pulse/cashflow', 'intelligence.cashflow.view'],
            ['GET', 'api/business-pulse/anomalies', 'intelligence.anomalies.view'],
            ['GET', 'api/customer-intelligence', 'intelligence.customers.view'],

            // Audit / restore.
            ['GET', 'api/audit-center', 'audit.center.view'],
            ['GET', 'api/bulk-action-history', 'audit.bulk_actions.view'],
            ['GET', 'api/restore-center', 'audit.restore.view'],
            ['POST', 'api/restore-center/*/*', 'audit.restore.execute'],
            ['GET', 'api/system-checks', 'audit.system_checks.view'],

            // Staff.
            ['POST', 'api/staff/*/invitation', 'staff.invitations.manage'],
            ['DELETE', 'api/staff/*', 'staff.delete'],
            ['GET', 'api/staff/*/workforce', 'staff.workforce.view'],
            ['POST', 'api/staff/*/adjustments', 'staff.workforce.adjustments.manage'],
            ['PATCH', 'api/staff/*/adjustments/*', 'staff.workforce.adjustments.manage'],
            ['POST', 'api/staff/*/adjustments/accrue', 'staff.workforce.adjustments.manage'],

            // Record collaboration.
            ['GET', 'api/records/*/*/collaboration', 'collaboration.view'],
            ['POST', 'api/records/*/*/tags', 'collaboration.tags.manage'],
            ['DELETE', 'api/records/*/*/tags/*', 'collaboration.tags.manage'],
            ['POST', 'api/records/*/*/comments', 'collaboration.comments.manage'],
            ['POST', 'api/records/*/*/attachments', 'collaboration.attachments.manage'],
            ['DELETE', 'api/records/*/*/attachments/*', 'collaboration.attachments.manage'],
            ['POST', 'api/records/*/*/reminders', 'collaboration.reminders.manage'],
            ['PATCH', 'api/records/*/*/reminders/*/complete', 'collaboration.reminders.manage'],
            ['POST', 'api/records/party/*/relationships', 'collaboration.relationships.manage'],
            ['DELETE', 'api/records/party/*/relationships/*', 'collaboration.relationships.manage'],

            // Team Space.
            ['GET', 'api/team-space', 'teamspace.view'],
            ['GET', 'api/team-space/people', 'teamspace.people.view'],
            ['POST', 'api/team-space', 'teamspace.groups.create'],
            ['GET', 'api/team-space/*/messages', 'teamspace.messages.view'],
            ['POST', 'api/team-space/*/messages', 'teamspace.messages.send'],
            ['PATCH', 'api/team-space/*/members', 'teamspace.members.manage'],
            ['GET', 'api/team-space/*/settings', 'teamspace.settings.view'],
            ['POST', 'api/team-space/*/settings', 'teamspace.settings.manage'],
            ['PUT', 'api/team-space/*/people/*/admin', 'teamspace.admins.manage'],
            ['PUT', 'api/team-space/*/people/*/restriction', 'teamspace.restrictions.manage'],
            ['GET', 'api/team-space/*/library', 'teamspace.library.view'],

            // Workspace settings and notifications.
            ['GET', 'api/departments', 'departments.view'],
            ['POST', 'api/departments', 'departments.manage'],
            ['PATCH', 'api/departments/*', 'departments.manage'],
            ['GET', 'api/workspace-settings', 'workspace.settings.view'],
            ['PATCH', 'api/workspace-settings', 'workspace.settings.manage'],
            ['POST', 'api/workspace-settings/logo', 'workspace.logo.manage'],
            ['GET', 'api/workspace-customization', 'workspace.customization.view'],
            ['POST', 'api/workspace-customization/fields', 'workspace.custom_fields.manage'],
            ['PATCH', 'api/workspace-customization/fields/*', 'workspace.custom_fields.manage'],
            ['DELETE', 'api/workspace-customization/fields/*', 'workspace.custom_fields.manage'],
            ['POST', 'api/workspace-customization/statuses', 'workspace.custom_statuses.manage'],
            ['PATCH', 'api/workspace-customization/statuses/*', 'workspace.custom_statuses.manage'],
            ['DELETE', 'api/workspace-customization/statuses/*', 'workspace.custom_statuses.manage'],
            ['POST', 'api/workspace-customization/approval-rules', 'workspace.approval_rules.manage'],
            ['PATCH', 'api/workspace-customization/approval-rules/*', 'workspace.approval_rules.manage'],
            ['DELETE', 'api/workspace-customization/approval-rules/*', 'workspace.approval_rules.manage'],
            ['PATCH', 'api/records/*/*/customization', 'workspace.record_customization.manage'],
            ['GET', 'api/notifications', 'notifications.view'],
            ['GET', 'api/notifications/digest', 'notifications.view'],
            ['GET', 'api/notification-rules', 'notifications.view'],
            ['POST', 'api/notification-rules', 'notifications.rules.manage'],
            ['PATCH', 'api/notification-rules/*', 'notifications.rules.manage'],
            ['DELETE', 'api/notification-rules/*', 'notifications.rules.manage'],
            ['POST', 'api/notifications/read-all', 'notifications.read.manage'],
            ['PATCH', 'api/notifications/*/read', 'notifications.read.manage'],
        ];

        foreach ($rules as [$ruleMethod, $pattern, $permission]) {
            if ($method === $ruleMethod && Str::is($pattern, $path)) {
                return $permission;
            }
        }

        return null;
    }

    /**
     * Server-side page gate: the permissions of which at least one must be held to open an /app page.
     *
     * The navigation hides pages the user cannot use, but hiding is not protection: anyone can type the URL. The first
     * matching pattern wins, so specific paths come before their parents. Pages that are not listed stay open to any
     * workspace member (their data endpoints still enforce their own rules).
     *
     * @return array<string, list<string>>
     */
    public static function pagePermissionRules(): array
    {
        return [
            'app/products/warranties' => ['operations.warranties.view'],
            'app/products*' => ['products.view'],

            'app/parties/contracts' => ['controls.contracts.view'],
            'app/parties/intelligence' => ['parties.insights.view'],
            'app/parties/payment-promises' => ['operations.promises.view'],
            'app/parties/*/aging' => ['parties.account.view'],
            'app/parties/*/statement' => ['parties.account.view'],
            'app/parties/*/invoices' => ['parties.account.view'],
            'app/parties/*/payments' => ['parties.account.view'],
            'app/parties*' => ['parties.view'],

            'app/invoices/purchases/create' => ['finance.documents.create'],
            'app/invoices/sales/create' => ['finance.documents.create'],
            'app/invoices/purchases*' => ['finance.purchases.view'],
            'app/invoices/sales*' => ['finance.sales.view'],
            'app/invoices*' => ['finance.sales.view', 'finance.purchases.view'],
            'app/misc-sales*' => ['finance.sales.view'],
            'app/quick-entry' => ['finance.documents.create'],

            'app/payments/create' => ['finance.cash.create', 'finance.cash.pay', 'finance.cash.receive'],
            'app/receipts/create' => ['finance.cash.create', 'finance.cash.pay', 'finance.cash.receive'],
            'app/payments/recurring' => ['payments.view'],
            'app/payments*' => ['finance.cash.view'],
            'app/receipts*' => ['finance.cash.view'],

            'app/finance/approvals' => ['finance.approvals.view', 'finance.approvals.review'],
            'app/finance/taxes' => ['finance.taxes.view'],
            'app/finance/bank-reconciliation' => ['finance.reconciliation.view'],
            'app/finance/cashflow' => ['intelligence.cashflow.view'],
            'app/finance/anomalies' => ['intelligence.anomalies.view'],
            'app/finance/collections' => ['operations.collections.view'],
            'app/finance/unallocated' => ['operations.unallocated.view'],
            'app/finance/budgets' => ['controls.budgets.view'],
            'app/finance/exchange-rates' => ['controls.exchange_rates.view'],
            'app/finance/petty-cash' => ['controls.petty_cash.view'],
            'app/finance/petty-expenses' => ['controls.petty_cash.view'],
            'app/finance/recurring-expenses' => ['controls.recurring_expenses.view'],
            'app/finance/import' => ['finance.import.preview'],

            'app/inventory/production' => ['production.view', 'inventory.view'],
            'app/inventory/transfers' => ['inventory.transfer_requests.view'],
            'app/inventory/batches' => ['operations.batches.view'],
            'app/inventory/serials' => ['operations.serials.view'],
            'app/inventory/expiry' => ['controls.expiry_alerts.view'],
            'app/inventory/intelligence' => ['inventory.intelligence.view'],
            'app/inventory*' => ['inventory.view', 'inventory.overview.view'],

            'app/purchases/landed-costs' => ['controls.landed_costs.view'],
            'app/purchases/requisitions' => ['finance.requisitions.view'],
            'app/purchases/tenders' => ['finance.tenders.view'],
            'app/purchases/contracts' => ['finance.contracts.view'],
            'app/purchases/orders' => ['operations.purchase_orders.view'],
            'app/sales/backorders' => ['operations.backorders.view'],
            'app/sales/orders' => ['operations.sales_orders.view'],
            'app/sales/proforma' => ['operations.proformas.view'],
            'app/sales/quotations' => ['operations.quotations.view'],
            'app/returns' => ['operations.returns.view'],

            'app/reports/ap-aging' => ['operations.ap_aging.view'],
            'app/reports/ar-aging' => ['operations.ar_aging.view'],
            'app/reports/builder' => ['reports.builder.view'],
            'app/reports/scheduled' => ['reports.scheduled.view'],
            'app/reports/studio' => ['reports.studio.view'],
            'app/reports*' => ['reports.view'],

            'app/staff/import' => ['staff.import'],
            'app/staff/insights' => ['staff.insights.view'],
            'app/staff/expense-claims' => ['controls.expense_claims.view'],
            'app/staff/payroll' => ['staff.pay', 'staff.team_pay'],
            'app/staff/attendance' => ['staff.attendance', 'staff.team_attendance'],
            'app/staff*' => ['staff.view', 'staff.team_view'],

            'app/audit/bulk-actions' => ['audit.bulk_actions.view'],
            'app/audit' => ['audit.center.view'],
            'app/admin/restore' => ['audit.restore.view'],
            'app/system-checks' => ['audit.system_checks.view'],

            'app/data-quality' => ['controls.data_quality.view'],
            'app/documents/expiry' => ['controls.document_expiry.view'],
            'app/departments/spending-limits' => ['controls.spending_limits.view'],
            'app/departments' => ['departments.view'],
            'app/crm/pipeline' => ['operations.pipeline.view'],
            'app/follow-ups' => ['intelligence.followups.view'],
            'app/notifications' => ['notifications.view'],
            'app/team-space' => ['teamspace.view'],
            'app/settings/customization' => ['workspace.customization.view'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function resolvePagePermissions(string $path): array
    {
        $path = trim($path, '/');

        foreach (self::pagePermissionRules() as $pattern => $permissions) {
            if (Str::is($pattern, $path)) {
                return $permissions;
            }
        }

        return [];
    }
}
