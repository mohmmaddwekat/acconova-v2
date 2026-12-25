<?php

namespace App\Services\Controls;

use App\Http\Controllers\Staff\StaffController;
use App\Models\Party;
use App\Models\Product;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Lookup lists used by the business controls screens.
 */
class ControlLookups
{
    public function lookups(
        Request $request,
    ): JsonResponse {
        $tenant = app(
            TenantContext::class,
        );
        $organizationId =
            $tenant->id();

        $canFinance =
            FinanceAuthorization::allows(
                $request->user(),
                'finance.cash.view',
            )
            || FinanceAuthorization::allows(
                $request->user(),
                'finance.purchases.view',
            )
            || FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.view',
            );

        $canStaff =
            StaffController::allowed(
                'staff.view',
            )
            || StaffController::allowed(
                'staff.team_view',
            );

        $canParties =
            $request->user()?->can(
                'viewAny',
                Party::class,
            )
            ?? false;

        $departments =
            ($canFinance || $canStaff)
                ? DB::table('departments')
                    ->where(
                        'organization_id',
                        $organizationId,
                    )
                    ->orderBy('name')
                    ->get([
                        'id',
                        'name',
                    ])
                : DB::table(
                    'staff_members as staff',
                )
                    ->join(
                        'departments as department',
                        'department.id',
                        '=',
                        'staff.department_id',
                    )
                    ->where(
                        'staff.organization_id',
                        $organizationId,
                    )
                    ->where(
                        'staff.user_id',
                        $request->user()->id,
                    )
                    ->get([
                        'department.id',
                        'department.name',
                    ]);

        $parties = $canParties
            ? Party::query()
                ->usableForNewBusiness()
                ->orderByRaw(
                    'COALESCE(company_name, name)',
                )
                ->limit(500)
                ->get([
                    'id',
                    'name',
                    'company_name',
                ])
                ->map(fn (Party $party): array => [
                    'id' => $party->id,
                    'name' => $party->company_name
                        ?: $party->name,
                ])
            : collect();

        $purchaseDocuments =
            FinanceAuthorization::allows(
                $request->user(),
                'finance.purchases.view',
            )
                ? DB::table(
                    'financial_documents as document',
                )
                    ->leftJoin(
                        'parties as party',
                        'party.id',
                        '=',
                        'document.party_id',
                    )
                    ->where(
                        'document.organization_id',
                        $organizationId,
                    )
                    ->where(
                        'document.kind',
                        'purchase_invoice',
                    )
                    ->whereIn(
                        'document.status',
                        [
                            'issued',
                            'partially_paid',
                            'paid',
                            'overpaid',
                        ],
                    )
                    ->latest(
                        'document.issue_date',
                    )
                    ->limit(250)
                    ->get([
                        'document.id',
                        'document.number',
                        'document.total',
                        'document.currency',
                        'party.name as party_name',
                        'party.company_name',
                    ])
                    ->map(fn ($row): array => [
                        'id' => $row->id,
                        'number' => $row->number,
                        'total' => $row->total,
                        'currency' => $row->currency,
                        'party' => $row->company_name
                            ?: $row->party_name,
                    ])
                : collect();

        $staff = $canStaff
            ? DB::table('staff_members')
                ->where(
                    'organization_id',
                    $organizationId,
                )
                ->where('active', true)
                ->orderBy('name')
                ->limit(500)
                ->get([
                    'id',
                    'name',
                    'department_id',
                ])
            : collect();

        return response()->json([
            'currency' => strtoupper(
                (string) (
                    $tenant->organization()
                        ->preferences['currency']
                    ?? 'ILS'
                ),
            ),
            'departments' => $departments,
            'parties' => $parties,
            'purchase_documents' => $purchaseDocuments,
            'staff' => $staff,
            'can_review_expense_claims' => app(ExpenseClaimControl::class)->canReviewExpenseClaims(
                $request,
            ),
        ]);
    }

    public function authorizeFeature(
        Request $request,
        string $feature,
        bool $manage,
    ): void {
        $slug = [
            'expiry-alerts' => 'expiry_alerts',
            'landed-costs' => 'landed_costs',
            'exchange-rates' => 'exchange_rates',
            'spending-limits' => 'spending_limits',
            'expense-claims' => 'expense_claims',
            'petty-cash' => 'petty_cash',
            'recurring-expenses' => 'recurring_expenses',
            'document-expiry' => 'document_expiry',
            'data-quality' => 'data_quality',
        ][$feature] ?? $feature;

        $permission =
            'controls.'
            .$slug
            .(
                $manage
                    ? (
                        $feature === 'expense-claims'
                            ? '.manage'
                            : '.manage'
                    )
                    : '.view'
            );

        if (
            WorkspaceFeaturePermissions::allows(
                $request->user(),
                $permission,
            )
        ) {
            return;
        }

        if ($feature === 'expiry-alerts') {
            abort_unless(
                $request->user()?->can(
                    'viewAny',
                    Product::class,
                ),
                403,
            );

            return;
        }

        if ($feature === 'landed-costs') {
            FinanceAuthorization::authorize(
                $request->user(),
                $manage
                    ? 'finance.purchases.manage'
                    : 'finance.purchases.view',
            );

            return;
        }

        if ($feature === 'exchange-rates') {
            abort_unless(
                FinanceAuthorization::allows(
                    $request->user(),
                    'finance.sales.view',
                )
                || FinanceAuthorization::allows(
                    $request->user(),
                    'finance.purchases.view',
                ),
                403,
            );

            abort_if(
                $manage,
                403,
            );

            return;
        }

        if (
            in_array(
                $feature,
                [
                    'budgets',
                    'spending-limits',
                    'petty-cash',
                    'recurring-expenses',
                ],
                true,
            )
        ) {
            FinanceAuthorization::authorize(
                $request->user(),
                $manage
                    ? 'finance.cash.pay'
                    : 'finance.cash.view',
            );

            return;
        }

        if ($feature === 'expense-claims') {
            abort_unless(
                $request->user(),
                403,
            );

            return;
        }

        if ($feature === 'contracts') {
            abort_unless(
                $request->user()?->can(
                    $manage
                        ? 'create'
                        : 'viewAny',
                    Party::class,
                ),
                403,
            );

            return;
        }

        if ($feature === 'document-expiry') {
            if ($manage) {
                abort_unless(
                    StaffController::allowed(
                        'staff.manage',
                    )
                    || StaffController::allowed(
                        'staff.team_manage',
                    )
                    || in_array(
                        app(TenantContext::class)
                            ->role()
                            ->value,
                        [
                            'owner',
                            'admin',
                            'manager',
                        ],
                        true,
                    ),
                    403,
                );

                return;
            }

            abort_unless(
                StaffController::allowed(
                    'staff.view',
                )
                || StaffController::allowed(
                    'staff.team_view',
                )
                || $request->user()?->can(
                    'viewAny',
                    Party::class,
                ),
                403,
            );

            return;
        }

        if ($feature === 'data-quality') {
            abort_if(
                $manage,
                403,
            );

            abort_unless(
                $request->user()?->can(
                    'viewAny',
                    Party::class,
                )
                || $request->user()?->can(
                    'viewAny',
                    Product::class,
                ),
                403,
            );

            return;
        }

        abort(404);
    }
}
