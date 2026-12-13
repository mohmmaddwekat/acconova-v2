<?php

namespace App\Services\Marketplace;

use App\Models\MarketplaceRelease;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * Lets an admin try a release before approving it. The tool runs in the same sandbox as for customers, but every data
 * request is answered with fixed demo records, never with data from a real workspace, and the plan is chosen by the
 * admin so each plan's features can be checked.
 */
final class MarketplacePreviewService
{
    private const TTL_SECONDS = 1800;

    public function issueToken(MarketplaceRelease $release): string
    {
        $payload = Crypt::encryptString(json_encode(['r' => $release->id, 'e' => now()->addSeconds(self::TTL_SECONDS)->timestamp]));

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
    }

    public function resolve(string $token): ?MarketplaceRelease
    {
        try {
            $data = json_decode(Crypt::decryptString(base64_decode(str_pad(strtr($token, '-_', '+/'), (int) (ceil(strlen($token) / 4) * 4), '='), true) ?: ''), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($data) || ! isset($data['r']) || (int) ($data['e'] ?? 0) < now()->timestamp) {
            return null;
        }

        $release = MarketplaceRelease::query()->find((int) $data['r']);

        return $release === null || $release->status === 'rolled_back' ? null : $release;
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function call(MarketplaceRelease $release, string $planKey, string $capability, array $params = []): array
    {
        $plan = $release->tool->plans()->where('key', $planKey)->first();

        if ($plan === null) {
            throw ValidationException::withMessages(['plan' => ['Unknown plan.']]);
        }

        if (! isset(MarketplaceGatewayService::CAPABILITIES[$capability])) {
            throw ValidationException::withMessages(['capability' => ['Unknown capability.']]);
        }

        $permission = MarketplaceGatewayService::CAPABILITIES[$capability][0];

        if ($permission !== null && ! in_array($permission, (array) ($release->manifest['permissions'] ?? []), true)) {
            abort(403, 'The tool did not declare the permission this needs.');
        }

        $features = array_values(array_map('strval', (array) $plan->feature_keys));
        $gate = MarketplaceGatewayService::CAPABILITIES[$capability][1] ?? ($release->manifest['feature_gates'][$capability] ?? null);

        if ($gate !== null && ! in_array($gate, $features, true)) {
            abort(403, 'Your plan does not include this feature.');
        }

        return match ($capability) {
            'workspace.context' => ['workspace' => ['id' => 0, 'name' => 'Demo Company'], 'locale' => app()->getLocale(), 'version' => $release->version, 'features' => $features],
            'features.list' => ['features' => $features],
            'invoices.list' => ['invoices' => array_slice($this->invoices(), 0, max(1, min(100, (int) ($params['limit'] ?? 50))))],
            'invoices.aging' => $this->aging(),
            'invoices.debtors' => $this->debtors(),
            'invoices.export' => $this->export(),
            'sales.summary' => $this->salesSummary(),
            'parties.list' => ['parties' => $this->parties()],
            'products.list' => ['products' => $this->products()],
            'currencies.rates' => ['base' => 'JOD', 'rates' => [
                ['code' => 'JOD', 'rate' => '1', 'updated_at' => null],
                ['code' => 'USD', 'rate' => '0.7100', 'updated_at' => now()->toDateString()],
                ['code' => 'EUR', 'rate' => '0.7700', 'updated_at' => now()->subDays(3)->toDateString()],
                ['code' => 'SAR', 'rate' => '0.1890', 'updated_at' => now()->subDays(9)->toDateString()],
            ]],
            'settings.bank_accounts' => ['bank_accounts' => [
                ['id' => 'a', 'bank_name' => 'Demo Bank', 'account_name' => 'Demo Company LLC', 'iban' => 'JO00DEMO0000000000000000000000', 'account_number' => '0123456789', 'is_primary' => true],
                ['id' => 'b', 'bank_name' => 'Sample Islamic Bank', 'account_name' => 'Demo Company LLC', 'iban' => 'JO11SAMP1111111111111111111111', 'account_number' => '9876543210', 'is_primary' => false],
            ]],
            'products.margins' => ['products' => [
                ['id' => 1, 'name' => 'Demo Widget', 'sku' => 'DW-1', 'unit' => 'pcs', 'unit_price' => '12.5000', 'cost_price' => '7.5000', 'margin_percent' => '40.00'],
                ['id' => 2, 'name' => 'Demo Gadget', 'sku' => 'DG-2', 'unit' => 'pcs', 'unit_price' => '30.0000', 'cost_price' => '21.0000', 'margin_percent' => '30.00'],
            ]],
        };
    }

    /** @return list<array<string, mixed>> */
    private function invoices(): array
    {
        $rows = [
            ['Al-Noor Trading', 'USD', 1200.0, -5], ['Al-Noor Trading', 'USD', 800.0, 12], ['Petra Supplies', 'USD', 4500.0, 45],
            ['Petra Supplies', 'USD', 300.0, 75], ['Amman Retail', 'USD', 9800.0, 110], ['Jordan Foods', 'JOD', 2100.0, 20], ['Jordan Foods', 'JOD', 650.0, 3],
        ];

        return array_map(fn (array $row, int $i): array => [
            'id' => $i + 1,
            'number' => 'DEMO-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
            'party' => $row[0],
            'status' => 'issued',
            'issue_date' => now()->subDays($row[3] + 30)->toDateString(),
            'due_date' => now()->subDays($row[3])->toDateString(),
            'currency' => $row[1],
            'total' => number_format($row[2], 4, '.', ''),
            'balance_due' => number_format($row[2], 4, '.', ''),
        ], $rows, array_keys($rows));
    }

    /** @return array<string, mixed> */
    private function aging(): array
    {
        $out = [];

        foreach ($this->invoices() as $d) {
            $days = (int) now()->startOfDay()->diffInDays($d['due_date'], false) * -1;
            $bucket = $days <= 0 ? 0 : ($days <= 30 ? 1 : ($days <= 60 ? 2 : ($days <= 90 ? 3 : 4)));
            $out[$d['currency']] ??= ['buckets' => [0.0, 0.0, 0.0, 0.0, 0.0], 'total' => 0.0];
            $out[$d['currency']]['buckets'][$bucket] += (float) $d['balance_due'];
            $out[$d['currency']]['total'] += (float) $d['balance_due'];
        }

        return ['currencies' => $out];
    }

    /** @return array<string, array<string, float>> */
    private function totals(): array
    {
        $totals = [];

        foreach ($this->invoices() as $d) {
            $totals[$d['currency']][$d['party']] = ($totals[$d['currency']][$d['party']] ?? 0) + (float) $d['balance_due'];
        }

        return $totals;
    }

    /** @return array<string, mixed> */
    private function debtors(): array
    {
        return ['currencies' => collect($this->totals())->map(function (array $byName): array {
            arsort($byName);

            return collect($byName)->map(fn (float $sum, string $name): array => ['name' => $name, 'outstanding' => $sum])->values()->all();
        })->all()];
    }

    /** @return array<string, mixed> */
    private function export(): array
    {
        $lines = ['currency,customer,outstanding'];

        foreach ($this->totals() as $currency => $byName) {
            foreach ($byName as $name => $sum) {
                $lines[] = $currency.',"'.str_replace('"', '""', (string) $name).'",'.number_format($sum, 2, '.', '');
            }
        }

        return ['csv' => implode("\n", $lines)];
    }

    /** @return array<string, mixed> */
    private function salesSummary(): array
    {
        $rows = collect($this->invoices());

        return ['days' => 30, 'count' => $rows->count(), 'by_currency' => $rows->groupBy('currency')->map(fn ($g): array => [
            'total' => number_format((float) $g->sum('total'), 4, '.', ''),
            'paid' => '0.0000',
            'outstanding' => number_format((float) $g->sum('balance_due'), 4, '.', ''),
        ])->all()];
    }

    /** @return list<array<string, mixed>> */
    private function parties(): array
    {
        return array_map(fn (string $name, int $i): array => ['id' => $i + 1, 'name' => $name, 'type' => 'customer', 'email' => 'demo'.($i + 1).'@example.com', 'phone' => null], ['Al-Noor Trading', 'Petra Supplies', 'Amman Retail', 'Jordan Foods'], [0, 1, 2, 3]);
    }

    /** @return list<array<string, mixed>> */
    private function products(): array
    {
        return [
            ['id' => 1, 'name' => 'Demo Widget', 'sku' => 'DW-1', 'unit' => 'pcs', 'unit_price' => '12.5000', 'on_hand' => '240.0000'],
            ['id' => 2, 'name' => 'Demo Gadget', 'sku' => 'DG-2', 'unit' => 'pcs', 'unit_price' => '30.0000', 'on_hand' => '18.0000'],
        ];
    }
}
