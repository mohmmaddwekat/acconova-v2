<?php

namespace App\Services\Operations;

use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates sales pipeline opportunities.
 */
class SalesOpportunityWriter
{
    public function __construct(private readonly CommercialRecordGuards $guards) {}

    public function create(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'party_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:180'],
            'stage' => [
                'nullable',
                Rule::in([
                    'prospect',
                    'contacted',
                    'quoted',
                    'negotiating',
                    'won',
                    'lost',
                ]),
            ],
            'expected_value' => ['nullable', 'numeric', 'min:0'],
            'probability' => ['nullable', 'integer', 'between:0,100'],
            'expected_close_on' => ['nullable', 'date_format:Y-m-d'],
            'next_action_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'request_kind' => ['nullable', Rule::in(['rfi', 'rfq', 'rfp'])],
            'external_reference' => ['nullable', 'string', 'max:180'],
            'received_on' => ['required_with:request_kind', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'response_due_on' => ['required_with:request_kind', 'nullable', 'date_format:Y-m-d', 'after_or_equal:received_on'],
            'submitted_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:received_on'],
            'currency' => ['nullable', 'regex:/^[A-Z]{3}$/D'],
            'lost_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! empty($data['party_id'])) {
            $this->guards->assertTenantRecord(
                'parties',
                (int) $data['party_id'],
                $organizationId,
            );
        }

        $requestKind = $data['request_kind'] ?? null;
        $submitted = $data['submitted_on'] ?? null;
        $stage = $data['stage'] ?? ($requestKind !== null && $submitted !== null ? 'quoted' : 'prospect');
        if ($requestKind !== null && in_array($stage, ['quoted', 'negotiating', 'won'], true) && $submitted === null) {
            throw ValidationException::withMessages(['submitted_on' => 'Record the actual response date before advancing this request.']);
        }
        if ($requestKind !== null && $stage === 'lost' && trim((string) ($data['lost_reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['lost_reason' => 'Record why the request was lost or declined.']);
        }
        $currency = $data['currency'] ?? strtoupper((string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS'));

        $id = DB::table('sales_opportunities')->insertGetId([
            'organization_id' => $organizationId,
            'party_id' => $data['party_id'] ?? null,
            'title' => $data['title'],
            'stage' => $stage,
            'expected_value' => $data['expected_value'] ?? 0,
            'probability' => $data['probability']
                ?? $this->stageProbability($stage),
            'expected_close_on' => $data['expected_close_on'] ?? null,
            'next_action_on' => $data['next_action_on'] ?? null,
            'notes' => $data['notes'] ?? null,
            'lost_reason' => $stage === 'lost' ? ($data['lost_reason'] ?? null) : null,
            'currency' => $currency,
            'request_kind' => $requestKind,
            'external_reference' => $requestKind !== null ? ($data['external_reference'] ?? null) : null,
            'received_on' => $requestKind !== null ? $data['received_on'] : null,
            'response_due_on' => $requestKind !== null ? $data['response_due_on'] : null,
            'submitted_on' => $requestKind !== null ? $submitted : null,
            'outcome_on' => in_array($stage, ['won', 'lost'], true) ? today()->toDateString() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('sales_opportunities')
            ->where('organization_id', $organizationId)
            ->where('id', $id)
            ->first();
    }

    public function update(
        Request $request,
        int $organizationId,
        int $record,
    ): object {
        $data = $request->validate([
            'stage' => ['required', Rule::in(['prospect', 'contacted', 'quoted', 'negotiating', 'won', 'lost'])],
            'lost_reason' => ['nullable', 'string', 'max:2000'],
            'submitted_on' => ['sometimes', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'response_due_on' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'external_reference' => ['sometimes', 'nullable', 'string', 'max:180'],
            'next_action_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        return DB::transaction(function () use ($data, $organizationId, $record): object {
            $query = DB::table('sales_opportunities')->where('organization_id', $organizationId)->where('id', $record);
            $row = (clone $query)->lockForUpdate()->first();
            abort_unless($row, 404);
            $stage = $data['stage'];
            $changes = [
                'stage' => $stage,
                'probability' => $this->stageProbability($stage),
                'lost_reason' => $stage === 'lost' ? ($data['lost_reason'] ?? $row->lost_reason) : null,
                'outcome_on' => in_array($stage, ['won', 'lost'], true)
                    ? ($stage === $row->stage ? $row->outcome_on : today()->toDateString())
                    : null,
                'updated_at' => now(),
            ];

            if ($row->request_kind !== null) {
                $submitted = $data['submitted_on'] ?? $row->submitted_on;
                $deadline = $data['response_due_on'] ?? $row->response_due_on;
                if ($deadline < $row->received_on) {
                    throw ValidationException::withMessages(['response_due_on' => 'The response deadline cannot precede receipt.']);
                }
                if ($submitted !== null && $submitted < $row->received_on) {
                    throw ValidationException::withMessages(['submitted_on' => 'The response date cannot precede receipt.']);
                }
                if (in_array($stage, ['quoted', 'negotiating', 'won'], true) && $submitted === null) {
                    throw ValidationException::withMessages(['submitted_on' => 'Record the actual response date before advancing this request.']);
                }
                if ($stage === 'lost' && trim((string) $changes['lost_reason']) === '') {
                    throw ValidationException::withMessages(['lost_reason' => 'Record why the request was lost or declined.']);
                }
                // Preserve the recorded submission date instead of silently
                // replacing evidence after it has been recorded.
                if ($row->submitted_on !== null && isset($data['submitted_on']) && $submitted !== $row->submitted_on) {
                    throw ValidationException::withMessages(['submitted_on' => 'A recorded response date cannot be changed here.']);
                }
                if ($row->submitted_on !== null && isset($data['response_due_on']) && $deadline !== $row->response_due_on) {
                    throw ValidationException::withMessages(['response_due_on' => 'The original deadline is retained after submission.']);
                }
                $changes['submitted_on'] = $submitted;
                $changes['response_due_on'] = $deadline;
                if (array_key_exists('external_reference', $data)) {
                    $changes['external_reference'] = $data['external_reference'];
                }
            } elseif (isset($data['submitted_on']) || isset($data['response_due_on']) || array_key_exists('external_reference', $data)) {
                throw ValidationException::withMessages(['request_kind' => 'This record is not an inbound request.']);
            }

            if (array_key_exists('next_action_on', $data)) {
                $changes['next_action_on'] = $data['next_action_on'];
            }
            (clone $query)->update($changes);

            return $query->first();
        });
    }

    public function stageProbability(string $stage): int
    {
        return match ($stage) {
            'prospect' => 10,
            'contacted' => 25,
            'quoted' => 50,
            'negotiating' => 75,
            'won' => 100,
            'lost' => 0,
            default => 10,
        };
    }
}
