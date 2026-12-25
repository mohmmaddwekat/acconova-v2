<?php

namespace App\Actions\Finance;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class ImportBankStatementLines
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Insert statement lines, skipping ones already imported (same date,
     * amount, reference and description).
     *
     * @param  list<array<string, mixed>>  $lines  validated lines
     * @return array{inserted: int, skipped_duplicates: int}
     */
    public function execute(User $user, array $lines): array
    {
        $organizationId = $this->tenant->id();
        $inserted = 0;
        $skipped = 0;

        foreach ($lines as $line) {
            $description = trim((string) $line['description']);

            $exists = DB::table('bank_statement_lines')
                ->where('organization_id', $organizationId)
                ->whereDate('transaction_date', $line['transaction_date'])
                ->where('amount', $line['amount'])
                ->where('reference', $line['reference'] ?? null)
                ->where('description', $description)
                ->exists();

            if ($exists) {
                $skipped++;

                continue;
            }

            DB::table('bank_statement_lines')->insert([
                'organization_id' => $organizationId,
                'bank_account_label' => isset($line['bank_account_label']) ? trim((string) $line['bank_account_label']) ?: null : null,
                'transaction_date' => $line['transaction_date'],
                'description' => $description,
                'reference' => isset($line['reference']) ? trim((string) $line['reference']) ?: null : null,
                'amount' => $line['amount'],
                'currency' => strtoupper((string) $line['currency']),
                'status' => 'unmatched',
                'matched_cash_movement_id' => null,
                'imported_by' => $user->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $inserted++;
        }

        return ['inserted' => $inserted, 'skipped_duplicates' => $skipped];
    }
}
