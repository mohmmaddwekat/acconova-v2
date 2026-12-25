<?php

namespace App\Queries\Procurement;

use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Finance\FinanceAuthorization;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PurchaseRequisitionQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * The latest 250 requisitions. Users without purchases view only see their own.
     *
     * @return Collection<int, object>
     */
    public function list(User $user, string $status): Collection
    {
        $query = DB::table('purchase_requisitions as requisitions')
            ->leftJoin('products as products', 'products.id', '=', 'requisitions.product_id')
            ->leftJoin('parties as suppliers', 'suppliers.id', '=', 'requisitions.preferred_supplier_id')
            ->leftJoin('users as requester', 'requester.id', '=', 'requisitions.requested_by')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'requisitions.reviewed_by')
            ->leftJoin('financial_documents as documents', 'documents.id', '=', 'requisitions.converted_document_id')
            ->where('requisitions.organization_id', $this->tenant->id());

        if ($status !== 'all') {
            $query->where('requisitions.status', $status);
        }

        if (! FinanceAuthorization::allows($user, 'finance.purchases.view')) {
            $query->where('requisitions.requested_by', $user->id);
        }

        return $query->latest('requisitions.id')->limit(250)->get([
            'requisitions.id', 'requisitions.number', 'requisitions.product_id', 'products.name as product_name', 'products.sku',
            'requisitions.description', 'requisitions.quantity', 'requisitions.expected_unit_cost', 'requisitions.preferred_supplier_id',
            DB::raw('COALESCE(suppliers.company_name, suppliers.name) as supplier_name'),
            'requisitions.needed_by', 'requisitions.status', 'requisitions.note', 'requisitions.requested_by',
            'requester.name as requested_by_name', 'requisitions.reviewed_by', 'reviewer.name as reviewed_by_name', 'requisitions.reviewed_at',
            'requisitions.converted_document_id', 'documents.number as converted_document_number',
            DB::raw("(SELECT t.id FROM procurement_tenders t WHERE t.requisition_id = requisitions.id AND t.organization_id = requisitions.organization_id AND t.status != 'cancelled' ORDER BY t.id DESC LIMIT 1) as tender_id"),
            DB::raw("(SELECT t.purchase_order_id FROM procurement_tenders t WHERE t.requisition_id = requisitions.id AND t.organization_id = requisitions.organization_id AND t.status = 'converted' ORDER BY t.id DESC LIMIT 1) as tender_purchase_order_id"),
            'requisitions.created_at',
        ]);
    }

    /**
     * The products and suppliers a requisition can be raised for.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return [
            'products' => Product::query()->usableForNewBusiness()->orderBy('name')->limit(1000)
                ->get(['id', 'name', 'sku', 'unit', 'cost_price', 'track_inventory']),
            'suppliers' => Party::query()->usableForNewBusiness()
                ->whereHas('roles', fn ($query) => $query->where('role', 'supplier'))
                ->orderByRaw('COALESCE(company_name, name)')->limit(500)->get(['id', 'name', 'company_name'])
                ->map(fn (Party $party): array => ['id' => $party->id, 'name' => $party->company_name ?: $party->name])->values(),
        ];
    }

    public function find(string $id, bool $lock = false): object
    {
        $query = DB::table('purchase_requisitions')->where('organization_id', $this->tenant->id())->where('id', (int) $id);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();

        abort_unless($row, 404);

        return $row;
    }
}
