<?php

namespace App\Http\Requests\Finance\Cash;

use App\Models\CashMovement;
use App\Services\Finance\FinanceAuthorization;

/**
 * Editing keeps the movement's direction; the permission of that direction
 * is checked before the input is validated.
 */
class UpdateCashMovementRequest extends CashMovementInputRequest
{
    private ?CashMovement $movement = null;

    public function authorize(): bool
    {
        $this->movement = CashMovement::query()->findOrFail($this->route('movement'));

        FinanceAuthorization::authorize(
            $this->user(),
            $this->movement->direction === 'incoming' ? 'finance.cash.receive' : 'finance.cash.pay',
        );

        return true;
    }

    public function movement(): CashMovement
    {
        return $this->movement ?? throw new \LogicException('The movement has not been authorized yet.');
    }

    protected function directionIsFixed(): bool
    {
        return true;
    }
}
