<?php

namespace App\Http\Requests\Finance\Cash;

use App\Models\CashMovement;
use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Loads an existing movement and checks the receive / pay permission of its
 * direction before any input is validated.
 */
class CashMovementRecordRequest extends FormRequest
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

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function movement(): CashMovement
    {
        return $this->movement ?? throw new \LogicException('The movement has not been authorized yet.');
    }
}
