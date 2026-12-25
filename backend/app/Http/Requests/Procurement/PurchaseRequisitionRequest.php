<?php

namespace App\Http\Requests\Procurement;

use App\Services\Finance\FinanceAuthorization;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Purchase requisitions: any signed-in user may list and raise them; reviewing and converting needs purchases management.
 */
class PurchaseRequisitionRequest extends FormRequest
{
    protected bool $managerOnly = false;

    public function authorize(): bool
    {
        if ($this->managerOnly) {
            FinanceAuthorization::authorize($this->user(), 'finance.purchases.manage');

            return true;
        }

        return (bool) $this->user();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
