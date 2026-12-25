<?php

namespace App\Actions\Procurement;

use App\Models\User;
use App\Queries\Procurement\PurchaseRequisitionQuery;
use Illuminate\Support\Facades\DB;

class ReviewPurchaseRequisition
{
    public function __construct(private PurchaseRequisitionQuery $requisitions) {}

    /**
     * Approve or reject a pending requisition.
     */
    public function execute(User $user, string $requisition, string $decision): object
    {
        $row = $this->requisitions->find($requisition);

        abort_unless($row->status === 'pending', 422);

        DB::table('purchase_requisitions')->where('id', $row->id)->update([
            'status' => $decision,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('purchase_requisitions')->where('id', $row->id)->first();
    }
}
