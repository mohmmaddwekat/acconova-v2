<?php

namespace App\Actions\Operations;

use App\Enums\ProductType;
use App\Models\Party;
use App\Models\Product;
use App\Models\ServiceOperation;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordServiceOperation
{
    /**
     * Record customer or supplier quantities and prices for a service. Stock is not changed.
     *
     * @param  array<string, mixed>  $data  validated operation input
     *
     * @throws ValidationException when the party is not a customer, supplier or contact
     */
    public function execute(User $user, string $productId, array $data): ServiceOperation
    {
        return DB::transaction(function () use ($user, $productId, $data): ServiceOperation {
            $service = Product::query()->where('type', ProductType::Service)->lockForUpdate()->findOrFail($productId);
            $party = Party::query()->whereHas('roles', fn ($query) => $query->whereIn('role', ['customer', 'supplier', 'contact']))
                ->lockForUpdate()->find($data['party_id']);

            if ($party === null) {
                throw ValidationException::withMessages(['party_id' => [__('validation.exists', ['attribute' => 'party_id'])]]);
            }

            $subtotal = BigDecimal::of((string) $data['quantity'])->multipliedBy((string) $data['unit_price'])->toScale(4, RoundingMode::HalfUp);

            return ServiceOperation::create([
                'product_id' => $service->id,
                'party_id' => $party->id,
                'created_by' => $user->id,
                'service_name' => $service->name,
                'customer_name' => $party->company_name ?: $party->name,
                'unit' => $service->unit,
                'performed_on' => $data['performed_on'],
                'quantity' => $data['quantity'],
                'unit_price' => $data['unit_price'],
                'subtotal' => (string) $subtotal,
                'notes' => $data['notes'] ?? null,
            ]);
        }, 3);
    }
}
