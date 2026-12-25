<?php

namespace App\Actions\Procurement;

use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Finance\FinanceNumberService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class CreatePurchaseRequisition
{
    public function __construct(private FinanceNumberService $numbers, private TenantContext $tenant) {}

    /**
     * Raise a pending requisition for a product (optional) and preferred supplier (optional).
     *
     * @param  array<string, mixed>  $data  validated input
     * @return array{id: int, number: string, status: string}
     */
    public function execute(User $user, array $data): array
    {
        if (! empty($data['product_id'])) {
            Product::query()->usableForNewBusiness()->findOrFail((int) $data['product_id']);
        }

        if (! empty($data['preferred_supplier_id'])) {
            Party::query()->usableForNewBusiness()->whereHas('roles', fn ($query) => $query->where('role', 'supplier'))->findOrFail((int) $data['preferred_supplier_id']);
        }

        $number = $this->numbers->next('purchase_requisition', 'REQ');

        $id = DB::table('purchase_requisitions')->insertGetId([
            'organization_id' => $this->tenant->id(),
            'number' => $number,
            'product_id' => $data['product_id'] ?? null,
            'description' => trim((string) $data['description']),
            'quantity' => $data['quantity'],
            'expected_unit_cost' => $data['expected_unit_cost'] ?? null,
            'preferred_supplier_id' => $data['preferred_supplier_id'] ?? null,
            'needed_by' => $data['needed_by'] ?? null,
            'status' => 'pending',
            'note' => isset($data['note']) ? trim((string) $data['note']) ?: null : null,
            'requested_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['id' => (int) $id, 'number' => $number, 'status' => 'pending'];
    }
}
