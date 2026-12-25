<?php

namespace App\Actions\Procurement;

use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Queries\Procurement\PurchaseRequisitionQuery;
use App\Services\Finance\FinanceDocumentService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class ConvertPurchaseRequisition
{
    public function __construct(
        private PurchaseRequisitionQuery $requisitions,
        private FinanceDocumentService $documents,
        private TenantContext $tenant,
    ) {}

    /**
     * Turn an approved requisition (with a product and preferred supplier, and not tied to a tender) into a draft purchase invoice.
     *
     * @return array{requisition_id: int, document_id: int, document_number: string}
     */
    public function execute(User $user, string $requisition): array
    {
        $row = $this->requisitions->find($requisition, true);

        abort_unless($row->status === 'approved', 422);
        abort_if(DB::table('procurement_tenders')->where('organization_id', $this->tenant->id())
            ->where('requisition_id', $row->id)->where('status', '!=', 'cancelled')->exists(), 422, 'This requisition is linked to a tender. Complete or cancel the tender instead.');
        abort_unless($row->preferred_supplier_id, 422);
        abort_unless($row->product_id, 422);

        $product = Product::query()->usableForNewBusiness()->findOrFail((int) $row->product_id);
        $supplier = Party::query()->usableForNewBusiness()->whereHas('roles', fn ($query) => $query->where('role', 'supplier'))->findOrFail((int) $row->preferred_supplier_id);
        $warehouse = Warehouse::query()->default()->first() ?? Warehouse::query()->orderBy('id')->first();
        $currency = strtoupper((string) (($this->tenant->organization()->preferences ?? [])['currency'] ?? 'ILS'));

        $document = $this->documents->createDraft([
            'kind' => 'purchase_invoice',
            'party_id' => $supplier->id,
            'warehouse_id' => $warehouse?->id,
            'department_id' => null,
            'external_number' => null,
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(30)->toDateString(),
            'activity_type' => 'trade',
            'market_type' => 'local',
            'branch_label' => null,
            'currency' => $currency,
            'exchange_rate' => '1',
            'shipping_total' => '0',
            'payment_terms' => null,
            'notes' => 'Created from purchase requisition '.$row->number,
            'internal_notes' => $row->note,
            'lines' => [[
                'product_id' => $product->id,
                'warehouse_id' => $product->track_inventory ? $warehouse?->id : null,
                'tax_rule_id' => null,
                'description' => $product->name,
                'unit' => $product->unit,
                'quantity' => (string) $row->quantity,
                'unit_price' => (string) ($row->expected_unit_cost ?? $product->cost_price ?? '0'),
                'price_status' => $row->expected_unit_cost ? 'estimated' : 'final',
                'discount_percent' => '0',
                'discount_type' => 'percent',
                'discount_value' => '0',
                'tax_rate' => (string) ($product->tax_rate ?? '0'),
                'affects_inventory' => (bool) $product->track_inventory,
            ]],
        ], $user->id);

        DB::table('purchase_requisitions')->where('id', $row->id)->update([
            'status' => 'converted',
            'converted_document_id' => $document->id,
            'updated_at' => now(),
        ]);

        return ['requisition_id' => (int) $row->id, 'document_id' => $document->id, 'document_number' => $document->number];
    }
}
