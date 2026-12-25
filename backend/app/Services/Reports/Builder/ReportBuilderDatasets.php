<?php

namespace App\Services\Reports\Builder;

use App\Models\Party;
use App\Models\Product;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Report builder datasets: what each dataset exposes, who may use it, and how filters become queries.
 */
class ReportBuilderDatasets
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function datasets(): array
    {
        $documentColumns = [
            'number' => [
                'label' => 'Document number',
                'type' => 'text',
                'expression' => 'document.number',
            ],
            'party' => [
                'label' => 'Customer / supplier',
                'type' => 'text',
                'expression' => "COALESCE(party.company_name, party.name, '')",
            ],
            'issue_date' => [
                'label' => 'Issue date',
                'type' => 'date',
                'expression' => 'document.issue_date',
            ],
            'due_date' => [
                'label' => 'Due date',
                'type' => 'date',
                'expression' => 'document.due_date',
            ],
            'status' => [
                'label' => 'Status',
                'type' => 'text',
                'expression' => 'document.status',
            ],
            'subtotal' => [
                'label' => 'Subtotal',
                'type' => 'number',
                'expression' => 'document.subtotal',
            ],
            'discount_total' => [
                'label' => 'Discount',
                'type' => 'number',
                'expression' => 'document.discount_total',
            ],
            'tax_total' => [
                'label' => 'Tax',
                'type' => 'number',
                'expression' => 'document.tax_total',
            ],
            'total' => [
                'label' => 'Total',
                'type' => 'number',
                'expression' => 'document.total',
            ],
            'paid_total' => [
                'label' => 'Paid',
                'type' => 'number',
                'expression' => 'document.paid_total',
            ],
            'balance_due' => [
                'label' => 'Balance due',
                'type' => 'number',
                'expression' => 'document.balance_due',
            ],
            'currency' => [
                'label' => 'Currency',
                'type' => 'text',
                'expression' => 'document.currency',
            ],
        ];

        return [
            'sales_invoices' => [
                'label' => 'Sales invoices',
                'columns' => $documentColumns,
            ],
            'purchase_invoices' => [
                'label' => 'Purchase invoices',
                'columns' => $documentColumns,
            ],
            'cash_movements' => [
                'label' => 'Cash movements',
                'columns' => [
                    'number' => [
                        'label' => 'Movement number',
                        'type' => 'text',
                        'expression' => 'movement.number',
                    ],
                    'party' => [
                        'label' => 'Counterparty',
                        'type' => 'text',
                        'expression' => "COALESCE(party.company_name, party.name, '')",
                    ],
                    'movement_date' => [
                        'label' => 'Date',
                        'type' => 'date',
                        'expression' => 'movement.movement_date',
                    ],
                    'direction' => [
                        'label' => 'Direction',
                        'type' => 'text',
                        'expression' => 'movement.direction',
                    ],
                    'status' => [
                        'label' => 'Status',
                        'type' => 'text',
                        'expression' => 'movement.status',
                    ],
                    'category' => [
                        'label' => 'Category',
                        'type' => 'text',
                        'expression' => 'movement.category',
                    ],
                    'amount' => [
                        'label' => 'Amount',
                        'type' => 'number',
                        'expression' => 'movement.amount',
                    ],
                    'currency' => [
                        'label' => 'Currency',
                        'type' => 'text',
                        'expression' => 'movement.currency',
                    ],
                    'method' => [
                        'label' => 'Method',
                        'type' => 'text',
                        'expression' => 'movement.method',
                    ],
                    'reference' => [
                        'label' => 'Reference',
                        'type' => 'text',
                        'expression' => 'movement.reference',
                    ],
                ],
            ],
            'parties' => [
                'label' => 'Customers & suppliers',
                'columns' => [
                    'name' => [
                        'label' => 'Name',
                        'type' => 'text',
                        'expression' => "COALESCE(party.company_name, party.name, '')",
                    ],
                    'type' => [
                        'label' => 'Type',
                        'type' => 'text',
                        'expression' => 'party.type',
                    ],
                    'email' => [
                        'label' => 'Email',
                        'type' => 'text',
                        'expression' => 'party.email',
                    ],
                    'phone' => [
                        'label' => 'Phone',
                        'type' => 'text',
                        'expression' => 'party.phone',
                    ],
                    'city' => [
                        'label' => 'City',
                        'type' => 'text',
                        'expression' => 'party.city',
                    ],
                    'country_code' => [
                        'label' => 'Country',
                        'type' => 'text',
                        'expression' => 'party.country_code',
                    ],
                    'credit_limit' => [
                        'label' => 'Credit limit',
                        'type' => 'number',
                        'expression' => 'party.credit_limit',
                    ],
                    'created_at' => [
                        'label' => 'Created at',
                        'type' => 'date',
                        'expression' => 'party.created_at',
                    ],
                ],
            ],
            'products' => [
                'label' => 'Products',
                'columns' => [
                    'name' => [
                        'label' => 'Name',
                        'type' => 'text',
                        'expression' => 'product.name',
                    ],
                    'sku' => [
                        'label' => 'SKU',
                        'type' => 'text',
                        'expression' => 'product.sku',
                    ],
                    'type' => [
                        'label' => 'Type',
                        'type' => 'text',
                        'expression' => 'product.type',
                    ],
                    'unit' => [
                        'label' => 'Unit',
                        'type' => 'text',
                        'expression' => 'product.unit',
                    ],
                    'unit_price' => [
                        'label' => 'Selling price',
                        'type' => 'number',
                        'expression' => 'product.unit_price',
                    ],
                    'cost_price' => [
                        'label' => 'Cost price',
                        'type' => 'number',
                        'expression' => 'product.cost_price',
                    ],
                    'tax_rate' => [
                        'label' => 'Tax rate',
                        'type' => 'number',
                        'expression' => 'product.tax_rate',
                    ],
                    'track_inventory' => [
                        'label' => 'Tracks inventory',
                        'type' => 'text',
                        'expression' => 'product.track_inventory',
                    ],
                    'created_at' => [
                        'label' => 'Created at',
                        'type' => 'date',
                        'expression' => 'product.created_at',
                    ],
                ],
            ],
        ];
    }

    public function canUseDataset(
        Request $request,
        string $dataset,
    ): bool {
        return match ($dataset) {
            'sales_invoices' => FinanceAuthorization::allows(
                $request->user(),
                'finance.sales.view',
            ),
            'purchase_invoices' => FinanceAuthorization::allows(
                $request->user(),
                'finance.purchases.view',
            ),
            'cash_movements' => FinanceAuthorization::allows(
                $request->user(),
                'finance.cash.view',
            ),
            'parties' => Gate::forUser(
                $request->user(),
            )->allows(
                'viewAny',
                Party::class,
            ),
            'products' => Gate::forUser(
                $request->user(),
            )->allows(
                'viewAny',
                Product::class,
            ),
            default => false,
        };
    }

    public function assertDatasetAccess(
        Request $request,
        string $dataset,
    ): void {
        abort_unless(
            $this->canUseDataset(
                $request,
                $dataset,
            ),
            403,
        );
    }

    public function baseQuery(
        string $dataset,
        int $organizationId,
    ): Builder {
        if (
            in_array(
                $dataset,
                [
                    'sales_invoices',
                    'purchase_invoices',
                ],
                true,
            )
        ) {
            return DB::table(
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
                    $dataset
                    === 'sales_invoices'
                        ? 'sale_invoice'
                        : 'purchase_invoice',
                );
        }

        if (
            $dataset
            === 'cash_movements'
        ) {
            return DB::table(
                'cash_movements as movement',
            )
                ->leftJoin(
                    'parties as party',
                    'party.id',
                    '=',
                    'movement.party_id',
                )
                ->where(
                    'movement.organization_id',
                    $organizationId,
                );
        }

        if (
            $dataset === 'parties'
        ) {
            return DB::table(
                'parties as party',
            )
                ->where(
                    'party.organization_id',
                    $organizationId,
                )
                ->whereNull(
                    'party.deleted_at',
                );
        }

        return DB::table(
            'products as product',
        )
            ->where(
                'product.organization_id',
                $organizationId,
            )
            ->whereNull(
                'product.deleted_at',
            );
    }

    public function applyFilter(
        Builder $query,
        array $dataset,
        array $filter,
    ): void {
        $expression =
            $dataset[
                'columns'
            ][
                $filter[
                    'field'
                ]
            ][
                'expression'
            ];
        $value =
            $filter['value']
            ?? '';

        match (
            $filter[
                'operator'
            ]
        ) {
            'eq' => $query->whereRaw(
                $expression
                .' = ?',
                [$value],
            ),
            'neq' => $query->whereRaw(
                $expression
                .' != ?',
                [$value],
            ),
            'contains' => $query->whereRaw(
                'LOWER(CAST('
                .$expression
                .' AS CHAR)) LIKE ?',
                [
                    '%'
                    .mb_strtolower(
                        $value,
                    )
                    .'%',
                ],
            ),
            'gte' => $query->whereRaw(
                $expression
                .' >= ?',
                [$value],
            ),
            'lte' => $query->whereRaw(
                $expression
                .' <= ?',
                [$value],
            ),
        };
    }
}
