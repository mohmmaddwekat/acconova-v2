<?php

namespace App\Actions\Inventory;

use App\Models\Product;
use App\Models\User;
use App\Queries\Inventory\InventoryTransferQuery;
use App\Services\Inventory\InventoryStockService;
use App\Services\Inventory\TransferShipmentReservation;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Support\Facades\DB;

class TransitionInventoryTransfer
{
    public function __construct(
        private InventoryTransferQuery $transfers,
        private TransferShipmentReservation $reservation,
        private InventoryStockService $inventory,
    ) {}

    /**
     * Approve, reject, cancel, ship or receive a transfer request.
     *
     * Approving, rejecting and cancelling need review permission. Shipping holds the stock
     * in transit; receiving releases that hold and moves the stock for real, in one transaction.
     *
     * @return object the request after the change
     */
    public function execute(User $user, int $transferId, string $action): object
    {
        return DB::transaction(function () use ($user, $transferId, $action): object {
            $row = $this->transfers->lockOwned($transferId);

            if (in_array($action, ['approve', 'reject', 'cancel'], true)) {
                WorkspaceFeaturePermissions::authorize($user, 'inventory.transfer_requests.review');

                abort_unless(in_array($row->status, $action === 'cancel' ? ['requested', 'approved', 'shipped'] : ['requested', 'approved'], true), 422);
            }

            match ($action) {
                'approve' => $this->update($row, ['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]),
                'reject' => $this->update($row, ['status' => 'rejected', 'approved_by' => $user->id, 'approved_at' => now()]),
                'cancel' => $this->cancel($row),
                'ship' => $this->ship($row, $user),
                'receive' => $this->receive($row, $user),
            };

            return DB::table('inventory_transfer_requests')->where('id', $row->id)->first();
        }, 3);
    }

    /**
     * A shipped transfer holds a transit reservation on the source stock; cancelling gives it back.
     */
    private function cancel(object $row): void
    {
        if ($row->status === 'shipped') {
            $this->reservation->release((int) $row->product_id, (int) $row->source_warehouse_id, (string) $row->quantity);
        }

        $this->update($row, ['status' => 'cancelled']);
    }

    /**
     * Shipping keeps the stock physically on hand until receipt but takes it out of available stock,
     * so nothing else can consume the same units in transit.
     */
    private function ship(object $row, User $user): void
    {
        abort_unless($row->status === 'approved', 422);

        $this->reservation->reserve((int) $row->product_id, (int) $row->source_warehouse_id, (string) $row->quantity);
        $this->update($row, ['status' => 'shipped', 'shipped_by' => $user->id, 'shipped_at' => now()]);
    }

    /**
     * Release only this workflow's reservation, then do the normal atomic warehouse transfer.
     * If that fails the outer transaction restores the reservation and the request stays shipped.
     */
    private function receive(object $row, User $user): void
    {
        abort_unless($row->status === 'shipped', 422);

        $product = Product::query()->findOrFail((int) $row->product_id);
        $this->reservation->release((int) $row->product_id, (int) $row->source_warehouse_id, (string) $row->quantity);

        $this->inventory->transferStock(
            $product,
            (int) $row->source_warehouse_id,
            (int) $row->destination_warehouse_id,
            (string) $row->quantity,
            'Transfer workflow #'.$row->id.($row->note ? ' · '.$row->note : ''),
            $user->id,
        );

        $this->update($row, ['status' => 'received', 'received_by' => $user->id, 'received_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function update(object $row, array $values): void
    {
        DB::table('inventory_transfer_requests')->where('id', $row->id)->update([...$values, 'updated_at' => now()]);
    }
}
