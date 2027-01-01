<?php

namespace App\Services\Finance;

use App\Models\LedgerEntry;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssetRegister
{
    public function __construct(private TenantContext $tenant) {}

    public function register(array $data, int $user): void
    {
        DB::transaction(function () use ($data, $user): void {
            $this->lock();
            $data['starts_on'] .= '-01';
            $end = CarbonImmutable::parse($data['starts_on'])->addMonths($data['months']);
            if (DB::table('accounting_periods')->where('organization_id', $this->tenant->id())
                ->where('closed', true)->where('month', '>=', $data['starts_on'])->where('month', '<', $end->toDateString())->exists()) {
                throw ValidationException::withMessages(['starts_on' => ['The schedule overlaps a closed month.']]);
            }
            DB::table('fixed_assets')->insert([
                ...$data, 'organization_id' => $this->tenant->id(), 'created_by' => $user,
                'currency' => strtoupper($this->tenant->organization()->preferences['currency'] ?? 'ILS'),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function schedule(string $through): array
    {
        $end = CarbonImmutable::parse($through.'-01');
        $entries = LedgerEntry::query()->where('source_type', 'depreciation')->where('entry_date', '<', $end->addMonth()->toDateString())
            ->get(['source_id', 'event'])->groupBy('source_id');
        $assets = DB::table('fixed_assets')->where('organization_id', $this->tenant->id())
            ->where('starts_on', '<=', $end->toDateString())->orderBy('code')->get();

        return $assets->map(function ($asset) use ($entries, $end): array {
            $start = CarbonImmutable::parse($asset->starts_on);
            $months = min((int) $start->diffInMonths($end) + 1, $asset->months);
            $cost = (int) round($asset->cost * 100);
            $basis = $cost - (int) round($asset->residual * 100);
            $posted = $entries->get($asset->id, collect())->keyBy('event');
            $pending = [];
            $previous = $booked = 0;
            for ($i = 1; $i <= $months; $i++) {
                $month = $start->addMonths($i - 1)->format('Y-m');
                $cumulative = intdiv($basis * $i + intdiv($asset->months, 2), $asset->months);
                $charge = $cumulative - $previous;
                $previous = $cumulative;
                if ($posted->has($month)) {
                    $booked += $charge;
                } elseif ($charge > 0) {
                    $pending[$month] = $charge / 100;
                }
            }

            return [
                'id' => $asset->id, 'name' => $asset->name, 'code' => $asset->code, 'currency' => $asset->currency,
                'cost' => $cost / 100, 'residual' => (float) $asset->residual, 'months' => $asset->months,
                'starts_on' => $asset->starts_on, 'booked' => $booked / 100, 'book_value' => ($cost - $booked) / 100,
                'due' => ($previous - $booked) / 100, 'pending' => $pending,
            ];
        })->all();
    }

    public function post(string $through, int $user): void
    {
        DB::transaction(function () use ($through, $user): void {
            $this->lock();
            foreach ($this->schedule($through) as $asset) {
                foreach ($asset['pending'] as $month => $amount) {
                    $date = CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString();
                    app(AccountingPeriodService::class)->assertOpen($date);
                    $entry = LedgerEntry::query()->create([
                        'source_type' => 'depreciation', 'source_id' => $asset['id'], 'event' => $month,
                        'entry_date' => $date, 'currency' => $asset['currency'],
                        'reference' => 'Depreciation '.$asset['code'].' / '.$month.' / user #'.$user,
                    ]);
                    $entry->lines()->createMany([
                        ['account_code' => '5100', 'category' => 'depreciation', 'debit' => $amount, 'credit' => 0],
                        ['account_code' => '1590', 'category' => 'depreciation', 'debit' => 0, 'credit' => $amount],
                    ]);
                }
            }
        });
    }

    private function lock(): void
    {
        DB::table('organizations')->where('id', $this->tenant->id())->lockForUpdate()->first();
    }
}
