<?php

namespace App\Services\Reports;

use App\Services\Finance\AccountingPeriodService;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReportCostCorrections
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function history(CarbonImmutable $from, CarbonImmutable $to, string $currency): Collection
    {
        return DB::table('report_cost_corrections as c')->join('users as u', 'u.id', '=', 'c.created_by')
            ->where('c.organization_id', $this->tenant->id())->where('c.currency', $currency)
            ->whereBetween('c.document_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('c.id')->get(['c.id', 'c.reference', 'c.fingerprint', 'c.document_date', 'c.document_number', 'c.quantity', 'c.unit', 'c.unit_cost', 'c.reason', 'c.created_at', 'u.name as author']);
    }

    public static function fingerprint(array $line): string
    {
        return hash('sha256', json_encode([
            $line['reference'], $line['date'], $line['product_id'], $line['unit'],
            (float) $line['quantity'], (float) $line['revenue'],
        ], JSON_THROW_ON_ERROR));
    }

    public function apply(array $lines, CarbonImmutable $from, CarbonImmutable $to, string $currency): array
    {
        $latest = $this->history($from, $to, $currency)->keyBy('reference');
        foreach ($lines as &$line) {
            if ($line['missing_cost_count'] === 0 || empty($line['reference'])) {
                continue;
            }
            $row = $latest->get($line['reference']);
            if ($row && $row->unit_cost !== null && $row->fingerprint === self::fingerprint($line)) {
                $line['snapshot_cost'] = (float) $row->unit_cost * $line['quantity'];
                $line['missing_cost_count'] = 0;
                $line['corrected_cost'] = true;
            }
        }
        unset($line);

        return $lines;
    }

    public function save(array $data, int $user): void
    {
        DB::transaction(function () use ($data, $user): void {
            DB::table('organizations')->where('id', $this->tenant->id())->lockForUpdate()->first();
            $from = CarbonImmutable::parse($data['from']);
            $to = CarbonImmutable::parse($data['to']);
            $report = app(IncomeStatementService::class)->forRange($from, $to);
            if ($report['currency'] !== $data['currency']) {
                $this->stale();
            }
            $latest = $this->history($from, $to, $data['currency'])->where('reference', $data['reference'])->last();
            if ((int) ($latest->id ?? 0) !== (int) ($data['expected_id'] ?? 0)) {
                $this->stale();
            }
            if ($data['unit_cost'] === null) {
                if (! $latest || $latest->unit_cost === null || $latest->fingerprint !== $data['fingerprint']) {
                    $this->stale();
                }
                $date = $latest->document_date;
                $number = $latest->document_number;
                $quantity = $latest->quantity;
                $unit = $latest->unit;
            } else {
                $gap = collect($report['estimate']['items'] ?? [])->firstWhere('reference', $data['reference']);
                if (! $gap || $gap['fingerprint'] !== $data['fingerprint']) {
                    $this->stale();
                }
                $date = $gap['date'];
                $number = $gap['number'];
                $quantity = $gap['quantity'];
                $unit = $gap['unit'];
            }
            app(AccountingPeriodService::class)->assertOpen($date);
            DB::table('report_cost_corrections')->insert([
                'organization_id' => $this->tenant->id(), 'created_by' => $user,
                'reference' => $data['reference'], 'fingerprint' => $data['fingerprint'],
                'currency' => $data['currency'], 'document_date' => $date, 'document_number' => $number,
                'quantity' => $quantity, 'unit' => $unit,
                'unit_cost' => $data['unit_cost'], 'reason' => trim($data['reason']), 'created_at' => now(),
            ]);
        });
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['reference' => ['تغيرت بيانات البند. حدّث التقرير وأعد المراجعة. / The line changed. Reload and review.']]);
    }
}
