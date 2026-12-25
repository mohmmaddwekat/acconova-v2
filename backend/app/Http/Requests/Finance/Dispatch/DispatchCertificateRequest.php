<?php

namespace App\Http\Requests\Finance\Dispatch;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Fields of a dispatch certificate, shared by issuing and editing.
 */
class DispatchCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_name' => ['nullable', 'string', 'max:255'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'operator_number' => ['nullable', 'string', 'max:60'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'issued_time' => ['nullable', 'date_format:H:i'],
            'vehicle_number' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*.product_name' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit' => ['nullable', 'string', 'max:40'],
            'lines.*.sold' => ['nullable', 'numeric', 'gte:0', 'max:999999999'],
            'lines.*.returned' => ['nullable', 'numeric', 'gte:0', 'max:999999999'],
        ];
    }
}
