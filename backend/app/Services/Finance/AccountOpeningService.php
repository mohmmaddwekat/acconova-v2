<?php

namespace App\Services\Finance;

use App\Models\LedgerEntry;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * The balances the books start with for accounts that are not customers or suppliers (cash, stock, fixed assets,
 * tax and loans). Customer and supplier openings already come from the party balances. The difference to equity
 * is posted automatically, so the opening entry always balances.
 */
class AccountOpeningService
{
    /** Accounts that can be given an opening balance. */
    public const ACCOUNTS = ['1000', '1200', '1300', '1500', '2100', '2200'];

    public function __construct(private readonly LedgerPostingService $posting) {}

    /**
     * @return array{date: string|null, balances: array<string, float>}
     */
    public function current(): array
    {
        $entries = LedgerEntry::query()->with('lines')->where('source_type', LedgerPostingService::TYPE_ACCOUNT_OPENING)->get();
        $balances = array_fill_keys(self::ACCOUNTS, 0.0);
        $date = null;

        foreach ($entries->groupBy('source_id') as $sourceId => $group) {
            $live = $group->filter(fn (LedgerEntry $entry): bool => str_starts_with($entry->event, 'posted'))->count()
                > $group->filter(fn (LedgerEntry $entry): bool => str_starts_with($entry->event, 'reversed'))->count();

            if (! $live) {
                continue;
            }

            $entry = $group->filter(fn (LedgerEntry $entry): bool => str_starts_with($entry->event, 'posted'))->last();
            $account = (string) $sourceId;
            $line = $entry->lines->firstWhere('account_code', $account);
            $isAsset = (LedgerAccounts::ALL[$account]['type'] ?? null) === 'asset';

            $balances[$account] = round((float) ($isAsset ? $line->debit - $line->credit : $line->credit - $line->debit), 4);
            $date = $entry->entry_date->toDateString();
        }

        return ['date' => $date, 'balances' => $balances];
    }

    /**
     * @param  array<string, float|int|string>  $balances
     */
    public function set(string $date, array $balances): void
    {
        $currency = (string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS');

        DB::transaction(function () use ($date, $balances, $currency): void {
            foreach (self::ACCOUNTS as $account) {
                $this->posting->syncAccountOpening($account, $date, $currency, $balances[$account] ?? 0);
            }
        });
    }
}
