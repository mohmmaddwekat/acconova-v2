<?php

use App\Http\Controllers\Account\ProfileCenterController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\PublicProfileController;
use App\Http\Controllers\Analytics\BusinessControlController;
use App\Http\Controllers\Analytics\BusinessPulseController;
use App\Http\Controllers\Analytics\DashboardIntelligenceController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\MobileAuthController;
use App\Http\Controllers\Billing\BillingCheckoutController;
use App\Http\Controllers\Billing\BillingOverviewController;
use App\Http\Controllers\Billing\BillingWebhookController;
use App\Http\Controllers\Collaboration\RecordCollaborationController;
use App\Http\Controllers\Documents\DocumentFulfillmentController;
use App\Http\Controllers\Finance\AccountingPeriodController;
use App\Http\Controllers\Finance\AssetRegisterController;
use App\Http\Controllers\Finance\AutoAllocationController;
use App\Http\Controllers\Finance\BankReconciliationController;
use App\Http\Controllers\Finance\CashMovementController;
use App\Http\Controllers\Finance\DispatchCertificateController;
use App\Http\Controllers\Finance\FinanceArchiveController;
use App\Http\Controllers\Finance\FinanceDocumentController;
use App\Http\Controllers\Finance\FinanceImportController;
use App\Http\Controllers\Finance\FinanceLookupController;
use App\Http\Controllers\Finance\FinancePartnerController;
use App\Http\Controllers\Finance\FinanceSavingsController;
use App\Http\Controllers\Finance\InvoiceAutomationController;
use App\Http\Controllers\Finance\MiscSaleController;
use App\Http\Controllers\Finance\PaymentPlanController;
use App\Http\Controllers\Finance\PettyExpenseController;
use App\Http\Controllers\Finance\QuickEntryController;
use App\Http\Controllers\Finance\QuickEntryHistoryController;
use App\Http\Controllers\Finance\ReturnedChequeController;
use App\Http\Controllers\Finance\TaxComplianceController;
use App\Http\Controllers\Finance\TaxInvoicePrintController;
use App\Http\Controllers\Governance\ApprovalWorkflowController;
use App\Http\Controllers\Governance\AuditCenterController;
use App\Http\Controllers\Governance\BulkActionHistoryController;
use App\Http\Controllers\Governance\NotificationRuleController;
use App\Http\Controllers\Governance\RestoreCenterController;
use App\Http\Controllers\Governance\SystemCheckController;
use App\Http\Controllers\Inventory\StocktakeController;
use App\Http\Controllers\Live\LiveVersionController;
use App\Http\Controllers\Operations\CommercialOperationsController;
use App\Http\Controllers\Parties\CustomerIntelligenceController;
use App\Http\Controllers\Parties\PartyPricingController;
use App\Http\Controllers\Procurement\PurchaseRequisitionController;
use App\Http\Controllers\Reports\CashBoxReviewController;
use App\Http\Controllers\Reports\GeneralLedgerController;
use App\Http\Controllers\Reports\ReportBuilderController;
use App\Http\Controllers\Reports\ReportInsightsController;
use App\Http\Controllers\Reports\ReportOverviewController;
use App\Http\Controllers\Reports\ReportStudioController;
use App\Http\Controllers\Reports\ScheduledReportController;
use App\Http\Controllers\Staff\DepartmentController;
use App\Http\Controllers\Staff\StaffArchiveController;
use App\Http\Controllers\Staff\StaffController;
use App\Http\Controllers\Staff\StaffCorrectionController;
use App\Http\Controllers\Staff\StaffImportController;
use App\Http\Controllers\Staff\StaffInvitationController;
use App\Http\Controllers\Staff\StaffWorkforceController;
use App\Http\Controllers\Workspace\WorkspaceBackupController;
use App\Http\Controllers\Workspace\WorkspaceConversationController;
use App\Http\Controllers\Workspace\WorkspaceConversationSettingsController;
use App\Http\Controllers\Workspace\WorkspaceCustomizationController;
use App\Http\Controllers\Workspace\WorkspaceMessageMemberController;
use App\Http\Controllers\Workspace\WorkspaceNotificationController;
use App\Http\Controllers\Workspace\WorkspaceRoleController;
use App\Http\Controllers\Workspace\WorkspaceSettingsController;
use App\Http\Middleware\AuthorizePagePermission;
use App\Http\Middleware\EnsureInventoryPermission;
use App\Http\Middleware\RequireActiveSubscription;
use App\Http\Middleware\ResolveOrganization;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

require __DIR__.'/tasks.php';
require __DIR__.'/procurement-tenders.php';
require __DIR__.'/order-flow-reports.php';
require __DIR__.'/ledger-activity-reports.php';
require __DIR__.'/actual-cash-flow.php';

Route::post(
    '/api/billing/webhook',
    BillingWebhookController::class,
)->middleware('throttle:120,1');

Route::get(
    '/join-staff/{token}',
    [
        StaffInvitationController::class,
        'show',
    ],
)
    ->middleware(
        'throttle:30,1',
    )
    ->name(
        'staff.invitation',
    );

Route::post(
    '/api/staff-invitations/{token}/accept',
    [
        StaffInvitationController::class,
        'accept',
    ],
)->middleware([
    'auth',
    'verified',
    'throttle:10,1',
]);

Route::get(
    '/',
    function (Request $request) {
        if ($request->user()) {
            return redirect('/app');
        }

        if ($request->header('X-Inertia')) {
            return redirect('/login');
        }

        return response()->json([
            'name' => 'AccoNova',
            'phase' => 0,
        ]);
    },
);

/*
 * Guest browser authentication and account-recovery pages.
 */
Route::middleware(
    'guest',
)->group(function (): void {
    Route::get(
        '/login',
        fn () => Inertia::render(
            'Auth/Login',
        ),
    )->name(
        'login',
    );

    Route::get(
        '/register',
        function (Request $request) {
            $referral = strtoupper(trim((string) $request->query('ref', '')));

            if (preg_match('/^[A-Z0-9]{4,24}$/', $referral) === 1) {
                Cookie::queue('ac_ref', $referral, 60 * 24 * 30);
            }

            return Inertia::render(
                'Auth/Register',
            );
        },
    )->name(
        'register',
    );

    Route::get(
        '/forgot-password',
        fn () => Inertia::render(
            'Auth/ForgotPassword',
        ),
    )->name(
        'password.request',
    );

    Route::get(
        '/reset-password/{token}',
        /**
         * Forward Laravel's reset token and account email into React.
         */
        fn (
            Request $request,
            string $token,
        ) => Inertia::render(
            'Auth/ResetPassword',
            [
                'token' => $token,

                'email' => $request
                    ->string(
                        'email',
                    )
                    ->toString(),
            ],
        ),
    )->name(
        'password.reset',
    );
});

/*
 * Authenticated users may access verification pages before verification.
 */
Route::middleware(
    'auth',
)->group(function (): void {
    Route::get(
        '/verify-email',
        /**
         * Verified users should return to the application immediately.
         */
        function (
            Request $request,
        ) {
            if (
                $request
                    ->user()
                    ->hasVerifiedEmail()
            ) {
                return redirect(
                    '/app',
                );
            }

            return Inertia::render(
                'Auth/VerifyEmail',
            );
        },
    )->name(
        'verification.notice',
    );

    Route::get(
        '/verify-email/{id}/{hash}',
        [
            EmailVerificationController::class,
            'verify',
        ],
    )
        ->middleware([
            'signed',
            'throttle:6,1',
        ])
        ->name(
            'verification.verify',
        );
});

/*
 * Normal application pages require authentication and verified email.
 */
Route::middleware([
    'auth',
    'verified',
    RequireActiveSubscription::class,
    AuthorizePagePermission::class,
])->group(function (): void {
    Route::get(
        '/app/billing',
        function (Request $request) {
            WorkspaceFeaturePermissions::authorize(
                $request->user(),
                'workspace.settings.view',
            );

            return Inertia::render('BillingRequired');
        },
    )
        ->middleware(ResolveOrganization::class)
        ->name('app.billing');

    Route::get(
        '/app/subscription-required',
        fn () => Inertia::render(
            'SubscriptionRequired',
        ),
    )
        ->middleware(ResolveOrganization::class)
        ->name('app.subscription-required');

    Route::get(
        '/app/ai',
        function (Request $request) {
            WorkspaceFeaturePermissions::authorize(
                $request->user(),
                'ai.assistant.use',
            );

            return Inertia::render('AiAssistant', [
                'canBusinessAdvisor' => WorkspaceFeaturePermissions::allows($request->user(), 'ai.business_data.use'),
            ]);
        },
    )
        ->middleware(ResolveOrganization::class)
        ->name('app.ai');

    Route::get('/app/ai/business-advisor', function (Request $request) {
        WorkspaceFeaturePermissions::authorize($request->user(), 'ai.assistant.use');
        WorkspaceFeaturePermissions::authorize($request->user(), 'ai.business_data.use');

        return Inertia::render('BusinessAdvisor');
    })->middleware(ResolveOrganization::class)->name('app.ai.business-advisor');

    Route::get('/app/profile', fn () => Inertia::render('Profile'))->name('app.profile');
    Route::get('/app/people/{user}', fn (int $user) => Inertia::render('PublicProfile', ['userId' => $user]))
        ->whereNumber('user')
        ->name('app.people.show');
    Route::get('/app/team-space', fn () => Inertia::render('TeamSpace'))->name('app.team-space');
    Route::get(
        '/app/staff',
        fn () => Inertia::render(
            'StaffHub',
            [
                'staffView' => 'overview',
            ],
        ),
    )->name(
        'app.staff',
    );

    Route::get(
        '/app/staff/directory',
        fn () => Inertia::render(
            'Staff',
        ),
    )->name(
        'app.staff.directory',
    );

    Route::get(
        '/app/staff/attendance',
        fn () => Inertia::render(
            'StaffHub',
            [
                'staffView' => 'attendance',
            ],
        ),
    )->name(
        'app.staff.attendance',
    );

    Route::get(
        '/app/staff/payroll',
        fn () => Inertia::render(
            'StaffHub',
            [
                'staffView' => 'payroll',
            ],
        ),
    )->name(
        'app.staff.payroll',
    );

    Route::get(
        '/app/staff/insights',
        fn () => Inertia::render(
            'StaffHub',
            [
                'staffView' => 'insights',
            ],
        ),
    )->name(
        'app.staff.insights',
    );

    Route::get(
        '/app/staff/import',
        fn () => Inertia::render(
            'StaffImport',
        ),
    )->name(
        'app.staff.import',
    );

    Route::get(
        '/app/departments',
        fn () => Inertia::render(
            'Departments',
        ),
    )->name(
        'app.departments',
    );

    Route::get(
        '/app/roles',
        fn () => Inertia::render(
            'Roles',
        ),
    )->name(
        'app.roles',
    );

    Route::get(
        '/app/settings/notifications',
        fn () => Inertia::render(
            'Settings/Notifications',
        ),
    )
        ->middleware(ResolveOrganization::class)
        ->name('app.settings.notifications');

    Route::get(
        '/app/settings',
        function (Request $request) {
            WorkspaceFeaturePermissions::authorize(
                $request->user(),
                'workspace.settings.view',
            );

            return Inertia::render('Settings');
        },
    )
        ->middleware(ResolveOrganization::class)
        ->name('app.settings');

    Route::get(
        '/app/settings/customization',
        function (Request $request) {
            WorkspaceFeaturePermissions::authorize(
                $request->user(),
                'workspace.customization.view',
            );

            return Inertia::render('Settings/Customization');
        },
    )
        ->middleware(ResolveOrganization::class)
        ->name('app.settings.customization');

    Route::get(
        '/app/system-checks',
        function (Request $request) {
            WorkspaceFeaturePermissions::authorize(
                $request->user(),
                'audit.system_checks.view',
            );

            return Inertia::render('SystemChecks');
        },
    )
        ->middleware(ResolveOrganization::class)
        ->name('app.system-checks');

    Route::get(
        '/app/finance',
        function (Request $request) {
            $hasFinanceAccess =
                FinanceAuthorization::allows($request->user(), 'finance.sales.view')
                || FinanceAuthorization::allows($request->user(), 'finance.purchases.view')
                || FinanceAuthorization::allows($request->user(), 'finance.cash.view')
                || FinanceAuthorization::allows($request->user(), 'finance.taxes.view');

            abort_unless($hasFinanceAccess, 403);

            return Inertia::render('Finance/Index', [
                'financeView' => 'hub',
            ]);
        },
    )
        ->middleware(ResolveOrganization::class)
        ->name('app.finance');

    Route::get(
        '/app/finance/import',
        fn () => Inertia::render('FinanceImport'),
    )->name('app.finance.import');

    Route::get(
        '/app/invoices',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'sales-list']),
    )->name('app.invoices');

    Route::get(
        '/app/invoices/sales/create',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'sales-create']),
    )->name('app.invoices.sales.create');

    Route::get(
        '/app/invoices/sales/{document}',
        fn (string $document) => Inertia::render('Finance/Index', ['financeView' => 'sales-detail', 'recordId' => (int) $document]),
    )->whereNumber('document')->name('app.invoices.sales.show');

    Route::get(
        '/app/invoices/purchases',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'purchase-list']),
    )->name('app.invoices.purchases');

    Route::get(
        '/app/invoices/purchases/create',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'purchase-create']),
    )->name('app.invoices.purchases.create');

    Route::get(
        '/app/invoices/purchases/{document}',
        fn (string $document) => Inertia::render('Finance/Index', ['financeView' => 'purchase-detail', 'recordId' => (int) $document]),
    )->whereNumber('document')->name('app.invoices.purchases.show');

    Route::get(
        '/app/payments/recurring',
        fn () => Inertia::render('Finance/RecurringPaymentsPanel'),
    )->name('app.payments.recurring');

    Route::get(
        '/app/payments',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'payment-list']),
    )->name('app.payments');

    Route::get(
        '/app/misc-sales',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'misc-sales-list']),
    )->name('app.misc-sales');

    Route::get(
        '/app/misc-sales/create',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'misc-sales-create']),
    )->name('app.misc-sales.create');

    Route::get(
        '/app/finance/petty-expenses',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'petty-expenses']),
    )->name('app.finance.petty-expenses');

    Route::get(
        '/app/payments/create',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'payment-create']),
    )->name('app.payments.create');

    Route::get(
        '/app/payments/{movement}',
        fn (string $movement) => Inertia::render('Finance/Index', ['financeView' => 'payment-detail', 'recordId' => (int) $movement]),
    )->whereNumber('movement')->name('app.payments.show');

    Route::get(
        '/app/receipts',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'receipt-list']),
    )->name('app.receipts');

    Route::get(
        '/app/receipts/create',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'receipt-create']),
    )->name('app.receipts.create');

    Route::get(
        '/app/receipts/{movement}',
        fn (string $movement) => Inertia::render('Finance/Index', ['financeView' => 'receipt-detail', 'recordId' => (int) $movement]),
    )->whereNumber('movement')->name('app.receipts.show');

    Route::get(
        '/app/finance/taxes',
        fn () => Inertia::render('Finance/Index', ['financeView' => 'taxes']),
    )->name('app.finance.taxes');

    Route::get(
        '/app/finance/cashflow',
        fn () => Inertia::render('Finance/CashflowCalendar'),
    )->name('app.finance.cashflow');

    Route::get(
        '/app/finance/anomalies',
        fn () => Inertia::render('Finance/AnomalyCenter'),
    )->name('app.finance.anomalies');

    Route::get(
        '/app/quick-entry',
        fn () => Inertia::render('QuickEntry/Index'),
    )->name('app.quick-entry');

    Route::redirect('/app/finance/quick-entry', '/app/quick-entry')->name('app.finance.quick-entry');

    Route::get(
        '/app/finance/dispatch-certificates',
        fn () => Inertia::render('Finance/DispatchCertificates'),
    )->name('app.finance.dispatch-certificates');

    Route::get(
        '/app/finance/tax-invoice-prints',
        fn () => Inertia::render('Finance/TaxInvoicePrints'),
    )->name('app.finance.tax-invoice-prints');

    Route::get('/app/finance/partners', fn () => Inertia::render('Finance/Partners'))->name('app.finance.partners');
    Route::get('/app/finance/returned-cheques', fn () => Inertia::render('Finance/ReturnedCheques'))->name('app.finance.returned-cheques');
    Route::get('/app/finance/savings-groups', fn () => Inertia::render('Finance/SavingsGroups'))->name('app.finance.savings-groups');

    Route::get(
        '/app/finance/offsets',
        fn () => Inertia::render('Finance/PartyOffsets'),
    )->name('app.finance.offsets');

    Route::get(
        '/app/finance/unallocated',
        fn () => Inertia::render('Finance/AutoAllocation'),
    )->name('app.finance.unallocated');

    Route::get(
        '/app/finance/collections',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'collections']),
    )->name('app.finance.collections');

    Route::get(
        '/app/reports',
        fn () => Inertia::render('Reports/Index'),
    )->name('app.reports');

    Route::get(
        '/app/reports/income-statement',
        fn () => Inertia::render('Reports/IncomeStatement'),
    )->name('app.reports.income-statement');

    Route::get(
        '/app/reports/profitability',
        fn () => Inertia::render('Reports/Profitability'),
    )->name('app.reports.profitability');

    Route::get(
        '/app/reports/sales',
        fn () => Inertia::render('Reports/Sales'),
    )->name('app.reports.sales');

    Route::get(
        '/app/reports/comparison',
        fn () => Inertia::render('Reports/Comparison'),
    )->name('app.reports.comparison');

    Route::get(
        '/app/reports/purchase-prices',
        fn () => Inertia::render('Reports/PurchasePrices'),
    )->name('app.reports.purchase-prices');

    Route::get(
        '/app/reports/suppliers',
        fn () => Inertia::render('Reports/Suppliers'),
    )->name('app.reports.suppliers');

    Route::get(
        '/app/reports/payment-behavior',
        fn () => Inertia::render('Reports/PaymentBehavior'),
    )->name('app.reports.payment-behavior');

    Route::get(
        '/app/reports/cash-box',
        fn () => Inertia::render('Reports/CashBox'),
    )->name('app.reports.cash-box');

    Route::get(
        '/app/reports/cash-forecast',
        fn () => Inertia::render('Reports/CashForecast'),
    )->name('app.reports.cash-forecast');

    Route::get(
        '/app/reports/production',
        fn () => Inertia::render('Reports/Production'),
    )->name('app.reports.production');

    Route::get(
        '/app/reports/stocktake',
        fn () => Inertia::render('Reports/Stocktake'),
    )->name('app.reports.stocktake');

    Route::get(
        '/app/reports/discounts',
        fn () => Inertia::render('Reports/Discounts'),
    )->name('app.reports.discounts');

    Route::get(
        '/app/reports/petty-expenses',
        fn () => Inertia::render('Reports/PettyExpenses'),
    )->name('app.reports.petty-expenses');

    Route::get(
        '/app/reports/builder',
        fn () => Inertia::render('Reports/Builder'),
    )->name('app.reports.builder');

    Route::get(
        '/app/reports/studio',
        fn () => Inertia::render('Reports/Studio'),
    )->name('app.reports.studio');

    Route::get(
        '/app/reports/scheduled',
        fn () => Inertia::render('Reports/Scheduled'),
    )->name('app.reports.scheduled');

    Route::get(
        '/app/reports/trial-balance',
        fn () => Inertia::render('Reports/TrialBalance'),
    )->name('app.reports.trial-balance');

    Route::get(
        '/app/reports/ledger-reconciliation',
        fn () => Inertia::render('Reports/LedgerReconciliation'),
    )->name('app.reports.ledger-reconciliation');

    Route::get(
        '/app/reports/ledger-income-statement',
        fn () => Inertia::render('Reports/LedgerIncomeStatement'),
    )->name('app.reports.ledger-income-statement');

    Route::get(
        '/app/reports/balance-sheet',
        fn () => Inertia::render('Reports/BalanceSheet'),
    )->name('app.reports.balance-sheet');

    Route::get(
        '/app/reports/month-close',
        fn () => Inertia::render('Reports/MonthClose'),
    )->name('app.reports.month-close');

    Route::get(
        '/app/reports/ar-aging',
        fn () => Inertia::render('Reports/Aging', ['side' => 'customer']),
    )->name('app.reports.ar-aging');

    Route::get(
        '/app/reports/ap-aging',
        fn () => Inertia::render('Reports/Aging', ['side' => 'supplier']),
    )->name('app.reports.ap-aging');

    Route::get(
        '/app/parties/payment-promises',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'promises']),
    )->name('app.parties.payment-promises');

    Route::get(
        '/app/crm/pipeline',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'pipeline']),
    )->name('app.crm.pipeline');

    Route::get(
        '/app/sales/quotations',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'quotations']),
    )->name('app.sales.quotations');

    Route::get(
        '/app/sales/proforma',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'proformas']),
    )->name('app.sales.proforma');

    Route::get(
        '/app/sales/orders',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'sales-orders']),
    )->name('app.sales.orders');

    Route::get(
        '/app/purchases/orders',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'purchase-orders']),
    )->name('app.purchases.orders');

    Route::get(
        '/app/sales/backorders',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'backorders']),
    )->name('app.sales.backorders');

    Route::get(
        '/app/returns',
        fn () => Inertia::render('Operations/Returns'),
    )->name('app.returns');

    Route::get(
        '/app/products/warranties',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'warranties']),
    )->name('app.products.warranties');

    Route::get(
        '/app/inventory/serials',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'serials']),
    )->name('app.inventory.serials');

    Route::get(
        '/app/inventory/batches',
        fn () => Inertia::render('Operations/Workspace', ['feature' => 'batches']),
    )->name('app.inventory.batches');

    Route::get(
        '/app/inventory/expiry',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'expiry-alerts']),
    )->name('app.inventory.expiry');

    Route::get(
        '/app/purchases/landed-costs',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'landed-costs']),
    )->name('app.purchases.landed-costs');

    Route::get(
        '/app/finance/exchange-rates',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'exchange-rates']),
    )->name('app.finance.exchange-rates');

    Route::get(
        '/app/finance/budgets',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'budgets']),
    )->name('app.finance.budgets');

    Route::get(
        '/app/departments/spending-limits',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'spending-limits']),
    )->name('app.departments.spending-limits');

    Route::get(
        '/app/staff/expense-claims',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'expense-claims']),
    )->name('app.staff.expense-claims');

    Route::get(
        '/app/finance/petty-cash',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'petty-cash']),
    )->name('app.finance.petty-cash');

    Route::get(
        '/app/finance/recurring-expenses',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'recurring-expenses']),
    )->name('app.finance.recurring-expenses');

    Route::get(
        '/app/parties/contracts',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'contracts']),
    )->name('app.parties.contracts');

    Route::get(
        '/app/documents/expiry',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'document-expiry']),
    )->name('app.documents.expiry');

    Route::get(
        '/app/data-quality',
        fn () => Inertia::render('Controls/Workspace', ['feature' => 'data-quality']),
    )->name('app.data-quality');

    Route::get(
        '/app/audit',
        fn () => Inertia::render('Audit/Center'),
    )->name('app.audit');

    Route::get(
        '/app/audit/bulk-actions',
        fn () => Inertia::render('Audit/BulkActions'),
    )->name('app.audit.bulk-actions');

    Route::get(
        '/app/admin/restore',
        fn () => Inertia::render('Admin/RestoreCenter'),
    )->name('app.admin.restore');

    Route::get(
        '/app/finance/archive',
        fn () => Inertia::render('Finance/Archive'),
    )->name('app.finance.archive');

    Route::get(
        '/app/finance/approvals',
        fn () => Inertia::render('Finance/Approvals'),
    )->name('app.finance.approvals');

    Route::get(
        '/app/finance/bank-reconciliation',
        fn () => Inertia::render('Finance/BankReconciliation'),
    )->name('app.finance.bank-reconciliation');

    Route::get(
        '/app/purchases/requisitions',
        fn () => Inertia::render('Finance/PurchaseRequisitions'),
    )->name('app.purchases.requisitions');

    Route::get(
        '/app/parties/intelligence',
        fn () => Inertia::render('Parties/CustomerIntelligence'),
    )->name('app.parties.intelligence');

    Route::get(
        '/app/follow-ups',
        fn () => Inertia::render('FollowUpQueue'),
    )->name('app.follow-ups');

    Route::get(
        '/app/notifications',
        fn () => Inertia::render(
            'Notifications',
        ),
    )->name(
        'app.notifications',
    );

    Route::get(
        '/onboarding/workspace',
        fn () => Inertia::render(
            'Onboarding/Workspace',
        ),
    )->name(
        'onboarding.workspace',
    );

    Route::get(
        '/app',
        fn () => Inertia::render(
            'Dashboard',
        ),
    )->name(
        'app.dashboard',
    );

    Route::get(
        '/app/parties',
        fn () => Inertia::render(
            'Parties/Index',
        ),
    )->name(
        'app.parties',
    );

    Route::get(
        '/app/parties/{party}',
        fn (string $party) => Inertia::render(
            'Parties/Account',
            [
                'partyId' => (int) $party,
            ],
        ),
    )
        ->whereNumber(
            'party',
        )
        ->name(
            'app.parties.account',
        );

    foreach ([
        'statement' => 'statement',
        'invoices' => 'invoices',
        'payments' => 'payments',
        'aging' => 'aging',
    ] as $segment => $tab) {
        Route::get(
            '/app/parties/{party}/'.$segment,
            fn (string $party) => Inertia::render(
                'Parties/Account',
                [
                    'partyId' => (int) $party,
                    'initialTab' => $tab,
                ],
            ),
        )
            ->whereNumber('party')
            ->name('app.parties.account.'.$segment);
    }

    Route::get(
        '/app/products',
        fn () => Inertia::render(
            'Products/Index',
        ),
    )->name(
        'app.products',
    );

    Route::get(
        '/app/inventory',
        fn () => Inertia::render(
            'Inventory/Index',
        ),
    )->name(
        'app.inventory',
    );

    /*
     * Production is part of Inventory but gets its own operating surface.
     */
    Route::get(
        '/app/inventory/production',
        fn () => Inertia::render(
            'Production/Index',
        ),
    )->name(
        'app.inventory.production',
    );

    Route::get(
        '/app/guide',
        fn () => Inertia::render(
            'Guide/Index',
        ),
    )->name(
        'app.guide',
    );

    Route::get(
        '/app/inventory/transfers',
        fn () => Inertia::render(
            'Inventory/Transfers',
        ),
    )->name(
        'app.inventory.transfers',
    );

    Route::get(
        '/app/inventory/intelligence',
        fn () => Inertia::render(
            'Inventory/Intelligence',
        ),
    )->name(
        'app.inventory.intelligence',
    );
});

/*
 * Session-authenticated JSON APIs retain Laravel's web middleware stack.
 */
Route::prefix(
    'api',
)->group(function (): void {
    Route::middleware([
        'auth',
        'verified',
        ResolveOrganization::class,
    ])->group(function (): void {
        Route::get(
            'departments',
            [
                DepartmentController::class,
                'index',
            ],
        );

        Route::post(
            'departments',
            [
                DepartmentController::class,
                'store',
            ],
        );

        Route::patch(
            'departments/{department}',
            [
                DepartmentController::class,
                'update',
            ],
        )->whereNumber(
            'department',
        );

        Route::post(
            'staff/{staff}/invitation',
            [
                StaffInvitationController::class,
                'store',
            ],
        )
            ->whereNumber(
                'staff',
            )
            ->middleware(
                'throttle:10,1',
            );

        Route::post(
            'staff/{staff}/accrue',
            [
                StaffController::class,
                'accrue',
            ],
        )->whereNumber(
            'staff',
        );

        Route::delete('staff/{staff}', [StaffCorrectionController::class, 'destroy'])->whereNumber('staff');
        Route::get('staff-archive', [StaffArchiveController::class, 'index']);
        Route::post('staff/{staff}/restore', [StaffArchiveController::class, 'restore'])->whereNumber('staff');
        Route::delete('staff/{staff}/permanent', [StaffArchiveController::class, 'destroyPermanently'])->whereNumber('staff');
        Route::match(['PATCH', 'DELETE'], 'staff/{staff}/entries/{entry}', [StaffCorrectionController::class, 'entry'])->whereNumber(['staff', 'entry']);
        Route::match(['PATCH', 'DELETE'], 'staff/{staff}/attendance/{attendance}', [StaffCorrectionController::class, 'attendance'])->whereNumber(['staff', 'attendance']);
        Route::match(['PATCH', 'DELETE'], 'staff/{staff}/adjustments/{adjustment}/correct', [StaffCorrectionController::class, 'adjustment'])->whereNumber(['staff', 'adjustment']);
        Route::get('team-space', [WorkspaceConversationController::class, 'index']);
        Route::get('team-space/people', [WorkspaceConversationController::class, 'people']);
        Route::put('team-space/{conversation}/people/{member}/admin', [WorkspaceMessageMemberController::class, 'admin'])->whereNumber(['conversation', 'member'])->middleware('throttle:30,1');
        Route::get('team-space/{conversation}/settings', [WorkspaceConversationSettingsController::class, 'show'])->whereNumber('conversation');
        Route::post('team-space/{conversation}/settings', [WorkspaceConversationSettingsController::class, 'update'])->whereNumber('conversation')->middleware('throttle:30,1');
        Route::get('team-space/{conversation}/library', [WorkspaceConversationSettingsController::class, 'library'])->whereNumber('conversation');
        Route::get('team-space/{conversation}/avatar', [WorkspaceConversationSettingsController::class, 'avatar'])->whereNumber('conversation')->name('team-space.avatar');
        Route::get('team-space/{conversation}/people/{member}', [WorkspaceMessageMemberController::class, 'show'])->whereNumber(['conversation', 'member']);
        Route::get('team-space/{conversation}/people/{member}/avatar', [WorkspaceMessageMemberController::class, 'avatar'])->whereNumber(['conversation', 'member'])->name('team-space.member-avatar');
        Route::put('team-space/{conversation}/people/{member}/restriction', [WorkspaceMessageMemberController::class, 'update'])->whereNumber(['conversation', 'member'])->middleware('throttle:30,1');
        Route::post('team-space', [WorkspaceConversationController::class, 'store'])->middleware('throttle:10,1');
        Route::get('team-space/{conversation}/messages', [WorkspaceConversationController::class, 'messages'])->whereNumber('conversation');
        Route::post('team-space/{conversation}/messages', [WorkspaceConversationController::class, 'send'])->whereNumber('conversation')->middleware('throttle:60,1');
        Route::patch('team-space/{conversation}/members', [WorkspaceConversationController::class, 'members'])->whereNumber('conversation');
        Route::match(['PATCH', 'DELETE'], 'team-space/{conversation}/messages/{message}', [WorkspaceConversationController::class, 'updateMessage'])->whereNumber(['conversation', 'message']);
        Route::get(
            'staff',
            [
                StaffController::class,
                'index',
            ],
        );

        Route::get(
            'staff-overview',
            [
                StaffController::class,
                'overview',
            ],
        );

        Route::post(
            'staff-import/preview',
            [
                StaffImportController::class,
                'preview',
            ],
        )->middleware(
            'throttle:12,1',
        );

        Route::post(
            'staff-import/commit',
            [
                StaffImportController::class,
                'commit',
            ],
        )->middleware(
            'throttle:6,1',
        );

        Route::post(
            'staff',
            [
                StaffController::class,
                'store',
            ],
        );

        Route::patch(
            'staff/{staff}',
            [
                StaffController::class,
                'update',
            ],
        )->whereNumber(
            'staff',
        );

        Route::get(
            'staff/{staff}/ledger',
            [
                StaffController::class,
                'ledger',
            ],
        )->whereNumber(
            'staff',
        );

        Route::get('staff/{staff}/workforce', [StaffWorkforceController::class, 'index'])->whereNumber('staff');
        Route::post('staff/{staff}/attendance', [StaffWorkforceController::class, 'attendance'])->whereNumber('staff');
        Route::post('staff/{staff}/adjustments', [StaffWorkforceController::class, 'adjustment'])->whereNumber('staff');
        Route::patch('staff/{staff}/adjustments/{adjustment}', [StaffWorkforceController::class, 'stopAdjustment'])->whereNumber(['staff', 'adjustment']);
        Route::post('staff/{staff}/adjustments/accrue', [StaffWorkforceController::class, 'accrue'])->whereNumber('staff');
        Route::post(
            'staff/{staff}/entries',
            [
                StaffController::class,
                'record',
            ],
        )->whereNumber(
            'staff',
        );

        Route::get(
            'records/{type}/{record}/collaboration',
            [RecordCollaborationController::class, 'index'],
        )->whereNumber('record');

        Route::post(
            'records/{type}/{record}/tags',
            [RecordCollaborationController::class, 'addTag'],
        )->whereNumber('record');

        Route::delete(
            'records/{type}/{record}/tags/{tag}',
            [RecordCollaborationController::class, 'removeTag'],
        )->whereNumber(['record', 'tag']);

        Route::post(
            'records/{type}/{record}/comments',
            [RecordCollaborationController::class, 'comment'],
        )->whereNumber('record');

        Route::post(
            'records/{type}/{record}/attachments',
            [RecordCollaborationController::class, 'upload'],
        )->whereNumber('record');

        Route::get(
            'records/{type}/{record}/attachments/{attachment}/preview',
            [RecordCollaborationController::class, 'preview'],
        )
            ->whereNumber(['record', 'attachment'])
            ->name('record-collaboration.attachment.preview');

        Route::delete(
            'records/{type}/{record}/attachments/{attachment}',
            [RecordCollaborationController::class, 'deleteAttachment'],
        )->whereNumber(['record', 'attachment']);

        Route::post(
            'records/{type}/{record}/reminders',
            [RecordCollaborationController::class, 'reminder'],
        )->whereNumber('record');

        Route::patch(
            'records/{type}/{record}/reminders/{reminder}/complete',
            [RecordCollaborationController::class, 'completeReminder'],
        )->whereNumber(['record', 'reminder']);

        Route::get(
            'records/party/{record}/relationship-options',
            [RecordCollaborationController::class, 'relationshipOptions'],
        )->whereNumber('record');

        Route::post(
            'records/party/{record}/relationships',
            [RecordCollaborationController::class, 'addRelationship'],
        )->whereNumber('record');

        Route::delete(
            'records/party/{record}/relationships/{relationship}',
            [RecordCollaborationController::class, 'deleteRelationship'],
        )->whereNumber(['record', 'relationship']);

        Route::get(
            'parties/{party}/prices',
            [PartyPricingController::class, 'index'],
        )->whereNumber('party');

        Route::post(
            'parties/{party}/prices',
            [PartyPricingController::class, 'store'],
        )->whereNumber('party');

        Route::delete(
            'parties/{party}/prices/{product}',
            [PartyPricingController::class, 'destroy'],
        )->whereNumber(['party', 'product']);

        Route::get(
            'parties/{party}/prices/suggestions',
            [PartyPricingController::class, 'suggestions'],
        )->whereNumber('party');

        Route::get(
            'finance/invoice-automation',
            [InvoiceAutomationController::class, 'index'],
        );

        Route::post(
            'finance/documents/{document}/templates',
            [InvoiceAutomationController::class, 'saveTemplate'],
        )->whereNumber('document');

        Route::post(
            'finance/invoice-templates/{template}/create-draft',
            [InvoiceAutomationController::class, 'createFromTemplate'],
        )->whereNumber('template');

        Route::delete(
            'finance/invoice-templates/{template}',
            [InvoiceAutomationController::class, 'deleteTemplate'],
        )->whereNumber('template');

        Route::post(
            'finance/documents/{document}/recurring',
            [InvoiceAutomationController::class, 'saveRecurring'],
        )->whereNumber('document');

        Route::patch(
            'finance/recurring-invoices/{profile}',
            [InvoiceAutomationController::class, 'updateRecurring'],
        )->whereNumber('profile');

        Route::delete(
            'finance/recurring-invoices/{profile}',
            [InvoiceAutomationController::class, 'deleteRecurring'],
        )->whereNumber('profile');

        Route::get(
            'scheduled-reports',
            [ScheduledReportController::class, 'index'],
        );

        Route::post(
            'scheduled-reports',
            [ScheduledReportController::class, 'store'],
        );

        Route::patch(
            'scheduled-reports/{schedule}',
            [ScheduledReportController::class, 'update'],
        )->whereNumber('schedule');

        Route::post(
            'scheduled-reports/{schedule}/run',
            [ScheduledReportController::class, 'run'],
        )->whereNumber('schedule');

        Route::get(
            'audit-center',
            [AuditCenterController::class, 'index'],
        );

        Route::get(
            'bulk-action-history',
            [BulkActionHistoryController::class, 'index'],
        );

        Route::get(
            'restore-center',
            [RestoreCenterController::class, 'index'],
        );

        Route::post(
            'restore-center/{type}/{record}',
            [RestoreCenterController::class, 'restore'],
        )->whereNumber('record');

        Route::get(
            'control-lookups',
            [BusinessControlController::class, 'lookups'],
        );

        Route::get(
            'control/{feature}',
            [BusinessControlController::class, 'index'],
        );

        Route::post(
            'control/{feature}',
            [BusinessControlController::class, 'store'],
        );

        Route::patch(
            'control/{feature}/{record}',
            [BusinessControlController::class, 'update'],
        )->whereNumber('record');

        Route::post(
            'control/expense-claims/{record}/receipt',
            [BusinessControlController::class, 'uploadExpenseReceipt'],
        )->whereNumber('record');

        Route::get(
            'control/expense-claims/{record}/receipt',
            [BusinessControlController::class, 'expenseReceipt'],
        )->whereNumber('record');

        Route::post(
            'control/petty-cash/{fund}/transactions',
            [BusinessControlController::class, 'pettyCashTransaction'],
        )->whereNumber('fund');

        Route::get(
            'operations/{feature}',
            [CommercialOperationsController::class, 'index'],
        );

        Route::post(
            'operations/{feature}',
            [CommercialOperationsController::class, 'store'],
        );

        Route::patch(
            'operations/{feature}/{record}',
            [CommercialOperationsController::class, 'update'],
        )->whereNumber('record');

        Route::post(
            'operations/{feature}/{record}/convert',
            [CommercialOperationsController::class, 'convert'],
        )->whereNumber('record');

        Route::post(
            'operations/unallocated/{record}/prepare-allocation',
            [CommercialOperationsController::class, 'prepareAllocation'],
        )->whereNumber('record');

        Route::post(
            'operations/warranties/{record}/claims',
            [CommercialOperationsController::class, 'claim'],
        )->whereNumber('record');

        Route::patch(
            'operations/warranties/{record}/claims/{claim}',
            [CommercialOperationsController::class, 'updateClaim'],
        )->whereNumber([
            'record',
            'claim',
        ]);

        Route::get(
            'dashboard-intelligence',
            [DashboardIntelligenceController::class, 'index'],
        );

        Route::patch(
            'dashboard-intelligence/preferences',
            [DashboardIntelligenceController::class, 'updatePreferences'],
        );

        Route::post(
            'dashboard-intelligence/kpi-targets',
            [DashboardIntelligenceController::class, 'storeTarget'],
        );

        Route::patch(
            'dashboard-intelligence/kpi-targets/{target}',
            [DashboardIntelligenceController::class, 'updateTarget'],
        )->whereNumber('target');

        Route::delete(
            'dashboard-intelligence/kpi-targets/{target}',
            [DashboardIntelligenceController::class, 'deleteTarget'],
        )->whereNumber('target');

        Route::get(
            'report-builder',
            [ReportBuilderController::class, 'index'],
        );

        Route::post(
            'report-builder',
            [ReportBuilderController::class, 'store'],
        );

        Route::patch(
            'report-builder/{report}',
            [ReportBuilderController::class, 'update'],
        )->whereNumber('report');

        Route::delete(
            'report-builder/{report}',
            [ReportBuilderController::class, 'destroy'],
        )->whereNumber('report');

        Route::post(
            'report-builder/run',
            [ReportBuilderController::class, 'run'],
        );

        Route::get(
            'report-builder/{report}/versions',
            [ReportBuilderController::class, 'versions'],
        )->whereNumber('report');

        Route::post(
            'report-builder/{report}/versions/{version}/restore',
            [ReportBuilderController::class, 'restoreVersion'],
        )->whereNumber(['report', 'version']);

        Route::get('reports/overview', [ReportOverviewController::class, 'overview']);
        Route::get('reports/cash-box', [ReportOverviewController::class, 'cashBox']);
        Route::get('reports/cash-box/audit', [ReportOverviewController::class, 'cashBoxAudit']);
        Route::post('reports/cash-box/physical-other-batch', [ReportOverviewController::class, 'confirmOtherCashBatch']);
        Route::post('reports/cash-box/physical-pair', [ReportOverviewController::class, 'confirmCashEndorsement']);
        Route::post('reports/cash-box/physical/{movement}', [ReportOverviewController::class, 'confirmPhysicalCash'])->whereNumber('movement');
        Route::get('reports/cash-box/review', [CashBoxReviewController::class, 'index']);
        Route::post('reports/cash-box/review/convert-batch', [CashBoxReviewController::class, 'convertBatch']);
        Route::post('reports/cash-box/review/{adjustment}/convert', [CashBoxReviewController::class, 'convert'])->whereNumber('adjustment');
        Route::get('reports/ledger/trial-balance', [GeneralLedgerController::class, 'trialBalance']);
        Route::get('reports/ledger/entries', [GeneralLedgerController::class, 'entries']);
        Route::get('reports/ledger/reconciliation', [GeneralLedgerController::class, 'reconciliation']);
        Route::get('reports/ledger/income-statement', [GeneralLedgerController::class, 'incomeStatement']);
        Route::get('reports/ledger/balance-sheet', [GeneralLedgerController::class, 'balanceSheet']);
        Route::get('reports/ledger/account-opening', [GeneralLedgerController::class, 'accountOpening']);
        Route::put('reports/ledger/account-opening', [GeneralLedgerController::class, 'setAccountOpening']);
        Route::get('fixed-assets', [AssetRegisterController::class, 'index']);
        Route::post('fixed-assets', [AssetRegisterController::class, 'store']);
        Route::post('fixed-assets/depreciation', [AssetRegisterController::class, 'post']);
        Route::get('accounting-years/{year}', [AccountingPeriodController::class, 'year'])->where('year', '[0-9]{4}');
        Route::post('accounting-years/{year}/close', [AccountingPeriodController::class, 'closeYear'])->where('year', '[0-9]{4}');
        Route::get('accounting-periods', [AccountingPeriodController::class, 'index']);
        Route::get('accounting-periods/{month}', [AccountingPeriodController::class, 'review']);
        Route::post('accounting-periods/{month}/close', [AccountingPeriodController::class, 'close']);
        Route::post('accounting-periods/{month}/reopen', [AccountingPeriodController::class, 'reopen']);
        Route::post('reports/cost-corrections', [ReportOverviewController::class, 'saveReportCost']);
        Route::post('reports/factory-reviews', [ReportOverviewController::class, 'saveFactoryReview']);
        Route::get('reports/income-statement', [ReportOverviewController::class, 'incomeStatement']);
        Route::get('reports/profitability', [ReportOverviewController::class, 'profitability']);
        Route::get('reports/sales', [ReportOverviewController::class, 'sales']);
        Route::get('reports/aging', [ReportOverviewController::class, 'aging']);
        Route::get('reports/comparison', [ReportInsightsController::class, 'comparison']);
        Route::get('reports/purchase-prices', [ReportInsightsController::class, 'purchasePrices']);
        Route::get('reports/suppliers', [ReportInsightsController::class, 'suppliers']);
        Route::get('reports/payment-behavior', [ReportInsightsController::class, 'paymentBehavior']);
        Route::get('reports/cash-forecast', [ReportInsightsController::class, 'cashForecast']);
        Route::get('reports/discounts', [ReportInsightsController::class, 'discounts']);
        Route::get('reports/petty-expenses', [PettyExpenseController::class, 'report']);
        Route::get('reports/production', [ReportInsightsController::class, 'production']);
        Route::middleware(EnsureInventoryPermission::class.':view')->group(function (): void {
            Route::get('reports/stocktake', [StocktakeController::class, 'sheet']);
            Route::get('reports/stocktake/position', [StocktakeController::class, 'position']);
            Route::get('reports/stocktakes', [StocktakeController::class, 'archive']);
            Route::get('reports/stocktakes/{stocktake}', [StocktakeController::class, 'show'])->whereNumber('stocktake');
        });
        Route::middleware(EnsureInventoryPermission::class.':manage')->group(function (): void {
            Route::put('reports/stocktake', [StocktakeController::class, 'save']);
            Route::post('reports/stocktakes/{stocktake}/approve', [StocktakeController::class, 'approve'])->whereNumber('stocktake');
        });
        Route::get('report-studio', [ReportStudioController::class, 'index']);
        Route::post('report-studio/run', [ReportStudioController::class, 'run']);
        Route::post('report-studio/drill-down', [ReportStudioController::class, 'drillDown']);
        Route::post('report-studio/visualizations', [ReportStudioController::class, 'saveVisualization']);
        Route::post('report-studio/configuration', [ReportStudioController::class, 'saveConfiguration']);
        Route::post('report-studio/natural-language', [ReportStudioController::class, 'naturalLanguage']);
        Route::post('report-studio/snapshots', [ReportStudioController::class, 'snapshot']);
        Route::post('report-studio/annotations', [ReportStudioController::class, 'annotation']);
        Route::post('report-studio/comments', [ReportStudioController::class, 'comment']);
        Route::post('report-studio/approvals', [ReportStudioController::class, 'approval']);
        Route::post('report-studio/targets', [ReportStudioController::class, 'saveTarget']);
        Route::post('report-studio/presets', [ReportStudioController::class, 'preset']);
        Route::post('report-studio/boards', [ReportStudioController::class, 'board']);

        Route::get(
            'business-pulse/brief',
            [BusinessPulseController::class, 'brief'],
        );

        Route::get(
            'business-pulse/follow-ups',
            [BusinessPulseController::class, 'followUps'],
        );

        Route::get(
            'business-pulse/cashflow',
            [BusinessPulseController::class, 'cashflow'],
        );

        Route::get(
            'business-pulse/anomalies',
            [BusinessPulseController::class, 'anomalies'],
        );

        Route::get(
            'customer-intelligence',
            [CustomerIntelligenceController::class, 'index'],
        );

        Route::get(
            'approval-requests',
            [ApprovalWorkflowController::class, 'index'],
        );

        Route::patch(
            'approval-requests/{approval}',
            [ApprovalWorkflowController::class, 'review'],
        )->whereNumber('approval');

        Route::get(
            'purchase-requisitions',
            [PurchaseRequisitionController::class, 'index'],
        );

        Route::post(
            'purchase-requisitions',
            [PurchaseRequisitionController::class, 'store'],
        );

        Route::patch(
            'purchase-requisitions/{requisition}/review',
            [PurchaseRequisitionController::class, 'review'],
        )->whereNumber('requisition');

        Route::post(
            'purchase-requisitions/{requisition}/convert',
            [PurchaseRequisitionController::class, 'convert'],
        )->whereNumber('requisition');

        Route::get(
            'bank-reconciliation',
            [BankReconciliationController::class, 'index'],
        );

        Route::post(
            'bank-reconciliation/import',
            [BankReconciliationController::class, 'import'],
        );

        Route::get(
            'bank-reconciliation/{line}/candidates',
            [BankReconciliationController::class, 'candidates'],
        )->whereNumber('line');

        Route::post(
            'bank-reconciliation/{line}/match',
            [BankReconciliationController::class, 'match'],
        )->whereNumber('line');

        Route::post(
            'bank-reconciliation/{line}/ignore',
            [BankReconciliationController::class, 'ignore'],
        )->whereNumber('line');

        Route::get('finance/lookups', FinanceLookupController::class);
        Route::get('finance/reference-price', [FinanceLookupController::class, 'referencePrice']);

        Route::get('finance-import/template/{type}', [FinanceImportController::class, 'template']);
        Route::post('finance-import/preview', [FinanceImportController::class, 'preview'])->middleware('throttle:12,1');
        Route::post('finance-import/commit', [FinanceImportController::class, 'commit'])->middleware('throttle:6,1');

        Route::get('finance/archive', [FinanceArchiveController::class, 'index']);
        Route::post('finance/archive/delete', [FinanceArchiveController::class, 'destroy'])->middleware('throttle:20,1');
        Route::patch('finance/archive/settings', [FinanceArchiveController::class, 'settings']);

        Route::get('finance/dispatch-certificates', [DispatchCertificateController::class, 'index']);
        Route::post('finance/dispatch-certificates', [DispatchCertificateController::class, 'store']);
        Route::patch('finance/dispatch-certificates/{certificate}', [DispatchCertificateController::class, 'update'])->whereNumber('certificate');
        Route::get('finance/tax-invoice-prints', [TaxInvoicePrintController::class, 'index']);
        Route::post('finance/tax-invoice-prints', [TaxInvoicePrintController::class, 'store']);
        Route::patch('finance/tax-invoice-prints/{invoice}', [TaxInvoicePrintController::class, 'update'])->whereNumber('invoice');

        Route::get('finance/documents', [FinanceDocumentController::class, 'index']);
        Route::post('finance/documents', [FinanceDocumentController::class, 'store']);
        Route::post('finance/documents/merge-same-day', [FinanceDocumentController::class, 'mergeSameDay']);
        Route::get('finance/documents/{document}', [FinanceDocumentController::class, 'show'])->whereNumber('document');
        Route::get('finance/documents/{document}/warnings', [FinanceDocumentController::class, 'warnings'])->whereNumber('document');
        Route::patch('finance/documents/{document}', [FinanceDocumentController::class, 'update'])->whereNumber('document');
        Route::delete('finance/documents/{document}', [FinanceDocumentController::class, 'destroy'])->whereNumber('document');
        Route::post('finance/documents/{document}/issue', [FinanceDocumentController::class, 'issue'])->whereNumber('document');
        Route::post('finance/documents/{document}/correct', [FinanceDocumentController::class, 'correct'])->whereNumber('document');
        Route::post('finance/documents/{document}/void', [FinanceDocumentController::class, 'void'])->whereNumber('document');
        Route::get('finance/documents/{document}/available-credits', [FinanceDocumentController::class, 'availableCredits'])->whereNumber('document');
        Route::post('finance/documents/{document}/apply-credit', [FinanceDocumentController::class, 'applyCredit'])->whereNumber('document');

        Route::post('finance/quick-entry', [QuickEntryController::class, 'store']); // kept for the mobile app
        Route::post('quick-entry', [QuickEntryController::class, 'store']);
        Route::get('quick-entry/history', [QuickEntryHistoryController::class, 'index']);
        Route::post('quick-entry/history/production/{run}/correct', [QuickEntryHistoryController::class, 'correctProduction'])->whereNumber('run');
        Route::get('quick-entry/progress', [QuickEntryController::class, 'progress']);
        Route::get('quick-entry/balances', [QuickEntryController::class, 'balances']);
        Route::get('quick-entry/petty-items', [QuickEntryController::class, 'pettyItems']);
        Route::get('quick-entry/usage', [QuickEntryController::class, 'usage']);
        Route::post('finance/settlement-discount', [QuickEntryController::class, 'settlementDiscount'])->middleware('throttle:60,1');
        Route::get('quick-entry/existing', [QuickEntryController::class, 'existing']);

        Route::get('finance/auto-allocation', [AutoAllocationController::class, 'index']);
        Route::post('finance/auto-allocation/preview', [AutoAllocationController::class, 'preview']);
        Route::post('finance/auto-allocation/apply', [AutoAllocationController::class, 'apply']);

        Route::get(
            'finance/documents/{document}/fulfillments',
            [DocumentFulfillmentController::class, 'index'],
        )->whereNumber('document');

        Route::post(
            'finance/documents/{document}/fulfillments',
            [DocumentFulfillmentController::class, 'store'],
        )->whereNumber('document');

        Route::delete(
            'finance/documents/{document}/fulfillments/{fulfillment}',
            [DocumentFulfillmentController::class, 'destroy'],
        )->whereNumber(['document', 'fulfillment']);

        Route::post(
            'finance/cash-movements/duplicate-check',
            [CashMovementController::class, 'duplicateCheck'],
        );
        Route::get('finance/returned-cheques', [ReturnedChequeController::class, 'index']);
        Route::post('finance/returned-cheques', [ReturnedChequeController::class, 'store']);
        Route::patch('finance/returned-cheques/{movement}', [ReturnedChequeController::class, 'correct'])->whereNumber('movement');
        Route::get('finance/cash-movements/cheques-on-hand', [CashMovementController::class, 'chequesOnHand']);
        Route::get('finance/misc-sales/summary', [MiscSaleController::class, 'summary']);
        Route::post('finance/misc-sales', [MiscSaleController::class, 'store']);
        Route::post('finance/misc-sales/{document}/correct', [MiscSaleController::class, 'correct'])->whereNumber('document');
        Route::get('finance/savings-groups', [FinanceSavingsController::class, 'index']);
        Route::post('finance/savings-groups', [FinanceSavingsController::class, 'saveGroup']);
        Route::patch('finance/savings-groups/{group}', [FinanceSavingsController::class, 'saveGroup'])->whereNumber('group');
        Route::post('finance/savings-groups/entries', [FinanceSavingsController::class, 'saveEntry']);
        Route::patch('finance/savings-groups/entries/{entry}', [FinanceSavingsController::class, 'saveEntry'])->whereNumber('entry');
        Route::delete('finance/savings-groups/entries/{entry}', [FinanceSavingsController::class, 'voidEntry'])->whereNumber('entry');
        Route::get('finance/partners', [FinancePartnerController::class, 'index']);
        Route::get('finance/partners/profit', [FinancePartnerController::class, 'profit']);
        Route::post('finance/partners', [FinancePartnerController::class, 'savePartner']);
        Route::patch('finance/partners/{partner}', [FinancePartnerController::class, 'savePartner'])->whereNumber('partner');
        Route::post('finance/partners/entries', [FinancePartnerController::class, 'saveEntry']);
        Route::patch('finance/partners/entries/{entry}', [FinancePartnerController::class, 'saveEntry'])->whereNumber('entry');
        Route::delete('finance/partners/entries/{entry}', [FinancePartnerController::class, 'voidEntry'])->whereNumber('entry');
        Route::post('finance/partners/distributions', [FinancePartnerController::class, 'distribute']);
        Route::delete('finance/partners/distributions/{distribution}', [FinancePartnerController::class, 'voidDistribution'])->whereNumber('distribution');
        Route::get('finance/petty-expenses/summary', [PettyExpenseController::class, 'summary']);
        Route::post('finance/petty-expenses', [PettyExpenseController::class, 'store']);
        Route::post('finance/petty-expenses/delete', [PettyExpenseController::class, 'destroyMany']);
        Route::patch('finance/petty-expenses/{movement}', [PettyExpenseController::class, 'update'])->whereNumber('movement');
        Route::get('finance/cash-movements', [CashMovementController::class, 'index']);
        Route::post('finance/cash-movements', [CashMovementController::class, 'store']);
        Route::get('finance/cash-movements/{movement}', [CashMovementController::class, 'show'])->whereNumber('movement');
        Route::patch('finance/cash-movements/{movement}', [CashMovementController::class, 'update'])->whereNumber('movement');
        Route::post('finance/cash-movements/{movement}/post', [CashMovementController::class, 'post'])->whereNumber('movement');
        Route::post('finance/cash-movements/{movement}/reverse', [CashMovementController::class, 'reverse'])->whereNumber('movement');
        Route::post('finance/cash-movements/{movement}/correct', [CashMovementController::class, 'correct'])->whereNumber('movement');
        Route::patch('finance/cash-movements/{movement}/check-status', [CashMovementController::class, 'checkStatus'])->whereNumber('movement');

        Route::get('finance/taxes', [TaxComplianceController::class, 'index']);
        Route::post('finance/tax-rules', [TaxComplianceController::class, 'storeRule']);
        Route::patch('finance/tax-rules/{taxRule}', [TaxComplianceController::class, 'updateRule'])->whereNumber('taxRule');
        Route::post('finance/government-obligations', [TaxComplianceController::class, 'storeObligation']);

        Route::get(
            'workspace-roles',
            [
                WorkspaceRoleController::class,
                'index',
            ],
        );

        Route::patch(
            'workspace-roles/{workspaceRole}',
            [
                WorkspaceRoleController::class,
                'store',
            ],
        )->whereNumber(
            'workspaceRole',
        );

        Route::post(
            'workspace-roles',
            [
                WorkspaceRoleController::class,
                'store',
            ],
        );

        Route::post(
            'workspace-roles/preview',
            [
                WorkspaceRoleController::class,
                'preview',
            ],
        );

        Route::post(
            'workspace-roles/assign',
            [
                WorkspaceRoleController::class,
                'assign',
            ],
        );

        Route::get(
            'system-checks',
            SystemCheckController::class,
        );

        Route::get(
            'workspace-customization',
            [WorkspaceCustomizationController::class, 'index'],
        );

        Route::post(
            'workspace-customization/fields',
            [WorkspaceCustomizationController::class, 'storeField'],
        );

        Route::patch(
            'workspace-customization/fields/{field}',
            [WorkspaceCustomizationController::class, 'updateField'],
        )->whereNumber('field');

        Route::delete(
            'workspace-customization/fields/{field}',
            [WorkspaceCustomizationController::class, 'deleteField'],
        )->whereNumber('field');

        Route::post(
            'workspace-customization/statuses',
            [WorkspaceCustomizationController::class, 'storeStatus'],
        );

        Route::patch(
            'workspace-customization/statuses/{status}',
            [WorkspaceCustomizationController::class, 'updateStatus'],
        )->whereNumber('status');

        Route::delete(
            'workspace-customization/statuses/{status}',
            [WorkspaceCustomizationController::class, 'deleteStatus'],
        )->whereNumber('status');

        Route::post(
            'workspace-customization/approval-rules',
            [WorkspaceCustomizationController::class, 'storeApprovalRule'],
        );

        Route::patch(
            'workspace-customization/approval-rules/{rule}',
            [WorkspaceCustomizationController::class, 'updateApprovalRule'],
        )->whereNumber('rule');

        Route::delete(
            'workspace-customization/approval-rules/{rule}',
            [WorkspaceCustomizationController::class, 'deleteApprovalRule'],
        )->whereNumber('rule');

        Route::get(
            'records/{type}/{record}/customization',
            [WorkspaceCustomizationController::class, 'record'],
        )->whereNumber('record');

        Route::patch(
            'records/{type}/{record}/customization',
            [WorkspaceCustomizationController::class, 'updateRecord'],
        )->whereNumber('record');

        Route::get(
            'billing/overview',
            [
                BillingOverviewController::class,
                'show',
            ],
        );

        Route::post(
            'billing/checkout',
            [
                BillingCheckoutController::class,
                'checkout',
            ],
        )->middleware('throttle:12,1');

        Route::post(
            'billing/portal',
            [
                BillingCheckoutController::class,
                'portal',
            ],
        )->middleware('throttle:12,1');

        Route::get(
            'workspace-settings',
            [
                WorkspaceSettingsController::class,
                'show',
            ],
        );

        Route::patch(
            'workspace-settings',
            [
                WorkspaceSettingsController::class,
                'update',
            ],
        );

        Route::prefix('workspace-backups')->group(function (): void {
            Route::get('/', [WorkspaceBackupController::class, 'overview']);
            Route::post('jobs', [WorkspaceBackupController::class, 'store']);
            Route::patch('jobs/{job}', [WorkspaceBackupController::class, 'update']);
            Route::delete('jobs/{job}', [WorkspaceBackupController::class, 'destroy']);
            Route::post('jobs/{job}/run', [WorkspaceBackupController::class, 'run'])->middleware('throttle:20,1');
            Route::get('runs/{run}/download', [WorkspaceBackupController::class, 'download']);
            Route::delete('runs/{run}', [WorkspaceBackupController::class, 'destroyRun']);
            Route::post('restore/inspect', [WorkspaceBackupController::class, 'inspectRestore'])->middleware('throttle:20,1');
            Route::post('restore', [WorkspaceBackupController::class, 'restore'])->middleware('throttle:20,1');
        });

        Route::post(
            'workspace-settings/logo',
            [
                WorkspaceSettingsController::class,
                'uploadLogo',
            ],
        );

        Route::get(
            'workspace-settings/logo',
            [
                WorkspaceSettingsController::class,
                'logo',
            ],
        );

        Route::get(
            'notifications',
            [
                WorkspaceNotificationController::class,
                'index',
            ],
        );

        Route::get(
            'notifications/digest',
            [
                WorkspaceNotificationController::class,
                'digest',
            ],
        );

        Route::get(
            'notification-rules',
            [
                NotificationRuleController::class,
                'index',
            ],
        );

        Route::post(
            'notification-rules',
            [
                NotificationRuleController::class,
                'store',
            ],
        );

        Route::patch(
            'notification-rules/{rule}',
            [
                NotificationRuleController::class,
                'update',
            ],
        )->whereNumber('rule');

        Route::delete(
            'notification-rules/{rule}',
            [
                NotificationRuleController::class,
                'destroy',
            ],
        )->whereNumber('rule');

        Route::get(
            'notifications/count',
            [
                WorkspaceNotificationController::class,
                'count',
            ],
        );

        Route::post(
            'notifications/read-all',
            [
                WorkspaceNotificationController::class,
                'readAll',
            ],
        );

        Route::patch(
            'notifications/{notification}/read',
            [
                WorkspaceNotificationController::class,
                'read',
            ],
        )->whereNumber(
            'notification',
        );
    });

    Route::middleware([
        'auth',
        'verified',
        ResolveOrganization::class,
    ])->group(function (): void {
        Route::get('live/version', LiveVersionController::class);

        Route::get(
            'payment-plans',
            [
                PaymentPlanController::class,
                'index',
            ],
        );

        Route::post(
            'payment-plans',
            [
                PaymentPlanController::class,
                'store',
            ],
        );

        Route::get(
            'payment-plans/reminders',
            [
                PaymentPlanController::class,
                'reminders',
            ],
        );

        Route::get(
            'payment-records',
            [
                PaymentPlanController::class,
                'history',
            ],
        );

        Route::patch(
            'payment-plans/{plan}',
            [
                PaymentPlanController::class,
                'toggle',
            ],
        )->whereNumber(
            'plan',
        );

        Route::post(
            'payment-plans/{plan}/record',
            [
                PaymentPlanController::class,
                'record',
            ],
        )->whereNumber(
            'plan',
        );
    });

    require __DIR__
        .'/api/auth.php';

    require __DIR__
        .'/api/organizations.php';

    require __DIR__
        .'/api/memberships.php';

    require __DIR__
        .'/api/parties.php';

    require __DIR__
        .'/api/collections.php';

    require __DIR__
        .'/api/products.php';

    require __DIR__
        .'/api/inventory.php';
});

Route::middleware(['auth', 'throttle:30,1'])->prefix('api/profile')->group(function (): void {
    Route::get('/center', [ProfileCenterController::class, 'show']);
    Route::get('/preferences', [ProfileCenterController::class, 'preferenceSettings']);
    Route::put('/preferences', [ProfileCenterController::class, 'preferences']);
    Route::post('/files', [ProfileCenterController::class, 'upload']);
    Route::patch('/files/{file}', [ProfileCenterController::class, 'updateFile'])->whereNumber('file');
    Route::get('/files/{file}/download', [ProfileCenterController::class, 'download'])->whereNumber('file')->name('profile.files.download');
    Route::get('/', [ProfileController::class, 'show']);
    Route::patch('/', [ProfileController::class, 'update']);
    Route::get('/avatar', [ProfileController::class, 'avatar'])->name('profile.avatar');
    Route::post('/avatar', [ProfileController::class, 'uploadAvatar']);
    Route::patch('/password', [ProfileController::class, 'password'])->middleware('throttle:6,1');
    Route::delete('/sessions', [ProfileController::class, 'sessions'])->middleware('throttle:6,1');
    Route::post('/email', [ProfileController::class, 'email'])->middleware('throttle:6,1');
    Route::get('/email/confirm', [ProfileController::class, 'confirmEmail'])->middleware('signed')->name('profile.email.confirm');
    Route::patch('/privacy', [ProfileController::class, 'privacy']);
    Route::get('/people/{user}', [PublicProfileController::class, 'show'])->whereNumber('user');
    Route::get('/people/{user}/avatar', [PublicProfileController::class, 'avatar'])->whereNumber('user')->name('profile.people.avatar');
});

require __DIR__.'/api/ai.php';

/*
 * Mobile API — token-based authentication via Laravel Passport.
 * Guest endpoints return a Bearer token; protected endpoints require one.
 */
Route::prefix('api/mobile')->withoutMiddleware([
    ValidateCsrfToken::class,
])->group(function (): void {
    Route::post('login', [MobileAuthController::class, 'login'])
        ->middleware(['guest:api', 'throttle:auth'])
        ->name('mobile.login');

    Route::middleware('auth:api')->group(function (): void {
        Route::post('logout', [MobileAuthController::class, 'logout'])
            ->name('mobile.logout');

        Route::get('user', [MobileAuthController::class, 'user'])
            ->name('mobile.user');
    });
});
