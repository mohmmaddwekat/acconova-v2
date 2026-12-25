<?php

namespace App\Http\Requests\Inventory;

use App\Services\Workspace\WorkspaceFeaturePermissions;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The whole-business count needs report access.
 */
class BusinessPositionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return WorkspaceFeaturePermissions::allows($this->user(), 'reports.view');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['to' => ['nullable', 'date_format:Y-m-d']];
    }

    /**
     * The date to count as at, never in the future.
     */
    public function asOf(): CarbonImmutable
    {
        $asOf = CarbonImmutable::parse($this->validated('to') ?? 'today')->startOfDay();

        return $asOf->isFuture() ? CarbonImmutable::today() : $asOf;
    }
}
