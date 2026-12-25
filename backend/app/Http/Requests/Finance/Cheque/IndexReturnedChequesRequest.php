<?php

namespace App\Http\Requests\Finance\Cheque;

use App\Services\Finance\FinanceAuthorization;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The cheque register. Plain listing needs cash view access; the report mode,
 * its filters and the CSV export also need the cheque register report permission.
 */
class IndexReturnedChequesRequest extends FormRequest
{
    public function authorize(): bool
    {
        FinanceAuthorization::authorize($this->user(), 'finance.cash.view');

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['available', 'returned', 'all', 'pending', 'cleared', 'cancelled', 'unknown', 'overdue'])],
            'report' => ['nullable', 'boolean'],
            'date_basis' => ['nullable', Rule::in(['due', 'movement', 'returned'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'currency' => ['nullable', 'string', 'size:3'],
            'branch' => ['nullable', 'string', 'max:120'],
            'format' => ['nullable', Rule::in(['csv'])],
            'lang' => ['nullable', Rule::in(['ar', 'en'])],
            'direction' => ['nullable', Rule::in(['incoming', 'outgoing'])],
        ];
    }

    public function canReport(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'reports.view')
            && WorkspaceFeaturePermissions::allows($this->user(), 'reports.cheque_register.view');
    }

    protected function passedValidation(): void
    {
        $filters = $this->validated();

        abort_if(filled($filters['from'] ?? null) && filled($filters['to'] ?? null) && $filters['from'] > $filters['to'], 422, 'Invalid date range.');
        abort_if(($this->boolean('report') || isset($filters['format'])) && ! $this->canReport(), 403);
        abort_if(! $this->boolean('report') && (
            filled($filters['from'] ?? null) || filled($filters['to'] ?? null) || filled($filters['currency'] ?? null)
            || filled($filters['branch'] ?? null) || isset($filters['format'])
            || in_array($filters['status'] ?? 'all', ['pending', 'cleared', 'cancelled', 'unknown', 'overdue'], true)
        ), 403);
    }
}
