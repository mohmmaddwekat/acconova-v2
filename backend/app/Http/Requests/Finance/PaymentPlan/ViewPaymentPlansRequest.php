<?php

namespace App\Http\Requests\Finance\PaymentPlan;

use App\Models\PaymentPlan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Anyone the payment plan policy lets list plans may read them.
 */
class ViewPaymentPlansRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('viewAny', PaymentPlan::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
