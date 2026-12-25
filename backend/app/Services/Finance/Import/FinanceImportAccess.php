<?php

namespace App\Services\Finance\Import;

use App\Models\User;
use App\Services\Finance\FinanceAuthorization;

/**
 * Who may import which kind of finance data.
 */
class FinanceImportAccess
{
    /**
     * Invoices need manage access to sales or purchases; cash movements need
     * the right to receive or pay. An unknown type is a 404.
     */
    public function authorizeType(User $user, string $type): void
    {
        if ($type === 'cash_movements') {
            abort_unless(
                FinanceAuthorization::allows($user, 'finance.cash.pay')
                || FinanceAuthorization::allows($user, 'finance.cash.receive'),
                403,
            );

            return;
        }

        $permission = match ($type) {
            'sales_invoices' => 'finance.sales.manage',
            'purchase_invoices' => 'finance.purchases.manage',
            default => abort(404),
        };

        FinanceAuthorization::authorize($user, $permission);
    }
}
