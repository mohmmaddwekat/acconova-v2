<?php

namespace App\Services\Finance;

use App\Models\CashMovement;
use App\Models\FinancePartnerEntry;
use App\Models\FinanceSavingsEntry;
use App\Models\FinancialDocument;
use App\Models\LedgerEntry;
use App\Models\PartyAdjustment;
use App\Models\PartyOpeningBalance;
use App\Models\PartySettlement;
use App\Services\Parties\PartyBalanceSummary;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Turns business documents into balanced journal entries without touching the
 * documents themselves.
 *
 * Posting is declarative: for a source we work out the entry it should have
 * today (or none, when it is a draft, voided, or superseded) and compare it with
 * what is already posted. The same call therefore posts a new document, reverses
 * a voided one and re-posts an edited one, and running it twice changes nothing.
 * An entry is never edited or deleted: a change is a reversing entry plus a new one.
 *
 * The rules deliberately mirror {@see PartyBalanceSummary}
 * so the ledger agrees with the balances the workspace already shows.
 */
class LedgerPostingService
{
    public const TYPE_DOCUMENT = 'document';

    public const TYPE_CASH = 'cash';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_SETTLEMENT = 'settlement';

    public const TYPE_OPENING = 'opening';

    public const TYPE_PARTNER = 'partner';

    public const TYPE_SAVINGS = 'savings_group';

    /** The cost of goods sold by an invoice, posted apart from the invoice itself. */
    public const TYPE_COGS = 'cogs';

    /** A balance entered for one account, such as cash or stock, when the books start. */
    public const TYPE_ACCOUNT_OPENING = 'account_opening';

    /** Whole currency units are scaled by 10,000 so all arithmetic is exact integers. */
    private const SCALE = 10000;

    /** @var array<string, string|null> */
    private array $cutoffs = [];

    /**
     * Source model classes the ledger listens to, keyed by the type stored on the entry.
     *
     * @return array<string, class-string<Model>>
     */
    public static function sources(): array
    {
        return [
            self::TYPE_DOCUMENT => FinancialDocument::class,
            self::TYPE_CASH => CashMovement::class,
            self::TYPE_ADJUSTMENT => PartyAdjustment::class,
            self::TYPE_SETTLEMENT => PartySettlement::class,
            self::TYPE_OPENING => PartyOpeningBalance::class,
            self::TYPE_PARTNER => FinancePartnerEntry::class,
            self::TYPE_SAVINGS => FinanceSavingsEntry::class,
        ];
    }

    public static function typeOf(Model $source): string
    {
        $type = array_search($source::class, self::sources(), true);

        if ($type === false) {
            throw new InvalidArgumentException('The ledger does not post '.$source::class.'.');
        }

        return $type;
    }

    /**
     * Bring the ledger in line with one source. Safe to call any number of times.
     */
    public function sync(Model $source): ?string
    {
        $this->cutoffs = [];

        try {
            return DB::transaction(fn (): ?string => $this->apply($source), 3);
        } catch (UniqueConstraintViolationException) {
            // A parallel request posted the same event first; the ledger already has it.
            return null;
        }
    }

    /**
     * What a sync would do, without writing anything: post, reverse, repost or null.
     */
    public function plan(Model $source): ?string
    {
        $this->cutoffs = [];

        foreach ($this->streams($source) as [$type, $id, $desired]) {
            $action = $this->decide($type, $id, $desired)['action'];

            if ($action !== null) {
                return $action;
            }
        }

        return null;
    }

    /**
     * Re-sync everything that belongs to a party. Used when the carried-balance
     * cutoff changes, because that decides which of its documents count.
     */
    public function syncParty(int $partyId): void
    {
        foreach ($this->partySources($partyId) as $source) {
            $this->sync($source);
        }
    }

    /**
     * Read-only reconciliation of source balances on one party account at a cutoff.
     * A cost-of-goods posting or a change on the other side of a dual-role party
     * is not a receivable/payable difference.
     *
     * @return list<array{source_type: string, source_id: int, number: string, action: string, amount: float, date: string}>
     */
    public function pendingForAccount(int $partyId, string $account, string $asOf, string $currency, int $sign): array
    {
        $this->cutoffs = [];
        $posted = DB::table('ledger_entries as e')
            ->join('ledger_lines as l', 'l.entry_id', '=', 'e.id')
            ->where('e.organization_id', app(TenantContext::class)->id())
            ->where('e.currency', $currency)
            ->where('e.entry_date', '<=', $asOf)
            ->where('l.party_id', $partyId)
            ->where('l.account_code', $account)
            ->selectRaw('e.source_type, e.source_id, max(e.entry_date) as last_date, sum(l.debit - l.credit) as balance')
            ->groupBy('e.source_type', 'e.source_id')
            ->get()->keyBy(fn ($row): string => $row->source_type.':'.$row->source_id);
        $pending = [];

        foreach ($this->partySources($partyId) as $source) {
            $type = self::typeOf($source);
            $id = (int) $source->getKey();
            $actual = $posted->get($type.':'.$id);
            $desired = $this->desired($source);
            $expected = 0;
            if ($desired && $desired['date'] <= $asOf && $desired['currency'] === $currency) {
                foreach ($desired['lines'] as $line) {
                    if ($line['account'] === $account && $line['party'] === $partyId) {
                        $expected += ($line['debit'] - $line['credit']) * $sign;
                    }
                }
            }

            $current = $this->units($actual->balance ?? 0) * $sign;
            $delta = $expected - $current;

            if ($delta === 0) {
                continue;
            }

            $pending[] = [
                'source_type' => $type,
                'source_id' => $id,
                'number' => (string) ($source->number ?? '#'.$id),
                'action' => $current === 0 ? 'post' : ($expected === 0 ? 'reverse' : 'repost'),
                'amount' => $delta / self::SCALE,
                'date' => $expected !== 0 ? $desired['date'] : substr($actual->last_date, 0, 10),
            ];
        }

        usort($pending, fn (array $a, array $b): int => abs($b['amount']) <=> abs($a['amount']));

        return $pending;
    }

    /**
     * @return Collection<int, Model>
     */
    public function partySources(int $partyId): Collection
    {
        return collect([
            ...FinancialDocument::query()->where('party_id', $partyId)->whereIn('kind', ['sale_invoice', 'purchase_invoice'])->with('lines')->get()->all(),
            ...CashMovement::query()->where('party_id', $partyId)->get()->all(),
            ...PartyAdjustment::query()->where('party_id', $partyId)->get()->all(),
            ...PartySettlement::query()->where('party_id', $partyId)->get()->all(),
            ...PartyOpeningBalance::query()->where('party_id', $partyId)->get()->all(),
        ]);
    }

    private function apply(Model $source): ?string
    {
        $result = null;

        foreach ($this->streams($source) as [$type, $id, $desired]) {
            $action = $this->applyStream($type, $id, $desired);
            $result ??= $action;
        }

        return $result;
    }

    /**
     * One document can feed more than one stream: an invoice posts what is owed, and apart from that what its goods cost.
     *
     * @return list<array{0: string, 1: int, 2: array<string, mixed>|null}>
     */
    private function streams(Model $source): array
    {
        $streams = [[self::typeOf($source), (int) $source->getKey(), $this->desired($source)]];

        if ($source instanceof FinancialDocument) {
            $streams[] = [self::TYPE_COGS, (int) $source->getKey(), $this->forCostOfGoods($source)];
        }

        return $streams;
    }

    /**
     * Set the opening balance of one account (an amount in its natural direction: debit for assets, credit for
     * liabilities), balanced against equity. Zero removes it.
     */
    public function syncAccountOpening(string $account, string $date, string $currency, float|string $amount): ?string
    {
        $units = $this->units($amount);
        $isDebit = (LedgerAccounts::ALL[$account]['type'] ?? null) === 'asset';
        $size = abs($units);

        $desired = $units === 0 ? null : $this->entry($date, $currency, 'Opening balance '.$account, ($isDebit xor $units < 0)
            ? [$this->line($account, $size, 0), $this->line('3000', 0, $size)]
            : [$this->line('3000', $size, 0), $this->line($account, 0, $size)]);

        return DB::transaction(fn (): ?string => $this->applyStream(self::TYPE_ACCOUNT_OPENING, (int) $account, $desired), 3);
    }

    /**
     * @param  array<string, mixed>|null  $desired
     */
    private function applyStream(string $type, int $sourceId, ?array $desired): ?string
    {
        $decision = $this->decide($type, $sourceId, $desired);
        $events = $decision['events'];

        if ($decision['live'] && in_array($decision['action'], ['reverse', 'repost'], true)) {
            $live = $decision['live'];

            $this->write($type, $sourceId, $this->nextEvent($events, 'reversed'), $live->entry_date->toDateString(), $live->currency, 'Reversal of '.$live->reference, $live->lines->map(fn ($line): array => [
                'account' => $line->account_code,
                'party' => $line->party_id,
                'category' => $line->category,
                'debit' => $this->units($line->credit),
                'credit' => $this->units($line->debit),
            ])->all());
            $events[] = $this->nextEvent($events, 'reversed');
        }

        if ($desired && in_array($decision['action'], ['post', 'repost'], true)) {
            $this->write($type, $sourceId, $this->nextEvent($events, 'posted'), $desired['date'], $desired['currency'], $desired['reference'], $desired['lines']);
        }

        return $decision['action'];
    }

    /**
     * @param  array{date: string, currency: string, reference: string, lines: list<array{account: string, party: int|null, debit: int, credit: int}>}|null  $desired
     * @return array{action: string|null, live: LedgerEntry|null, events: list<string>}
     */
    private function decide(string $type, int $sourceId, ?array $desired): array
    {
        $entries = LedgerEntry::query()
            ->with('lines')
            ->where('source_type', $type)
            ->where('source_id', $sourceId)
            ->orderBy('id')
            ->get();

        $posted = $entries->filter(fn (LedgerEntry $entry): bool => str_starts_with($entry->event, 'posted'));
        $reversed = $entries->filter(fn (LedgerEntry $entry): bool => str_starts_with($entry->event, 'reversed'));
        $live = $posted->count() > $reversed->count() ? $posted->last() : null;
        $events = $entries->pluck('event')->all();

        if ($live === null) {
            return ['action' => $desired ? 'post' : null, 'live' => null, 'events' => $events];
        }

        if ($desired === null) {
            return ['action' => 'reverse', 'live' => $live, 'events' => $events];
        }

        $same = $live->entry_date->toDateString() === $desired['date']
            && $live->currency === $desired['currency']
            && $this->signature($live->lines->map(fn ($line): array => [
                'account' => $line->account_code,
                'party' => $line->party_id,
                'category' => $line->category,
                'debit' => $this->units($line->debit),
                'credit' => $this->units($line->credit),
            ])->all()) === $this->signature($desired['lines']);

        return ['action' => $same ? null : 'repost', 'live' => $live, 'events' => $events];
    }

    /**
     * @param  list<string>  $events
     */
    private function nextEvent(array $events, string $base): string
    {
        $count = count(array_filter($events, fn (string $event): bool => str_starts_with($event, $base)));

        return $count === 0 ? $base : $base.':'.$count;
    }

    /**
     * @param  list<array{account: string, party: int|null, debit: int, credit: int}>  $lines
     */
    private function write(string $type, int $sourceId, string $event, string $date, string $currency, string $reference, array $lines): void
    {
        $debit = array_sum(array_column($lines, 'debit'));
        $credit = array_sum(array_column($lines, 'credit'));

        if ($debit !== $credit) {
            throw new InvalidArgumentException("Unbalanced ledger entry for {$type} #{$sourceId}: debit {$debit} credit {$credit}.");
        }

        app(AccountingPeriodService::class)->assertOpen($date);

        $entry = LedgerEntry::query()->create([
            'source_type' => $type,
            'source_id' => $sourceId,
            'event' => $event,
            'entry_date' => $date,
            'currency' => $currency,
            'reference' => mb_substr($reference, 0, 255),
        ]);

        $entry->lines()->createMany(array_map(fn (array $line): array => [
            'account_code' => $line['account'],
            'party_id' => $line['party'],
            'category' => $line['category'] ?? null,
            'debit' => $this->decimal($line['debit']),
            'credit' => $this->decimal($line['credit']),
        ], $lines));
    }

    /**
     * @return array{date: string, currency: string, reference: string, lines: list<array{account: string, party: int|null, debit: int, credit: int}>}|null
     */
    private function desired(Model $source): ?array
    {
        return match (true) {
            $source instanceof FinancialDocument => $this->forDocument($source),
            $source instanceof CashMovement => $this->forCash($source),
            $source instanceof PartyAdjustment => $this->forAdjustment($source),
            $source instanceof PartySettlement => $this->forSettlement($source),
            $source instanceof PartyOpeningBalance => $this->forOpening($source),
            $source instanceof FinancePartnerEntry => $this->forPartner($source),
            $source instanceof FinanceSavingsEntry => $this->forSavings($source),
            default => throw new InvalidArgumentException('The ledger does not post '.$source::class.'.'),
        };
    }

    private function forDocument(FinancialDocument $document): ?array
    {
        $isSale = $document->kind === 'sale_invoice';

        if (! $isSale && $document->kind !== 'purchase_invoice') {
            return null;
        }

        if (! in_array($document->status, ['issued', 'partially_paid', 'paid', 'overpaid'], true)) {
            return null;
        }

        $date = $document->issue_date->toDateString();

        if (! $this->afterCutoff($document->party_id, $isSale ? 'customer' : 'supplier', $date)) {
            return null;
        }

        $total = $this->units($document->total);
        $tax = $this->units($document->tax_total);
        $net = $total - $tax;

        if ($total <= 0 || $net < 0) {
            return null;
        }

        $party = $document->party_id ? (int) $document->party_id : null;

        if ($isSale) {
            $lines = [
                $this->line('1100', $total, 0, $party),
                $this->line('4000', 0, $net),
                $this->line('2100', 0, $tax),
            ];
        } else {
            $inventory = min($net, max(0, $document->lines
                ->where('affects_inventory', true)
                ->sum(fn ($line): int => $this->units($line->line_total) - $this->units($line->line_tax))));

            $lines = [
                $this->line('1200', $inventory, 0),
                $this->line('5100', $net - $inventory, 0),
                $this->line('1300', $tax, 0),
                $this->line('2000', 0, $total, $party),
            ];
        }

        return $this->entry($date, $document->currency, (string) $document->number, $lines);
    }

    private function forCash(CashMovement $movement): ?array
    {
        if ($movement->status !== 'posted' || $movement->reversal_of_id !== null) {
            return null;
        }

        if ($movement->method === 'check' && in_array($movement->check_status, ['bounced', 'cancelled'], true)) {
            return null;
        }

        $amount = $this->units($movement->amount);

        if ($amount <= 0) {
            return null;
        }

        $date = $movement->movement_date->toDateString();
        $incoming = $movement->direction === 'incoming';
        $party = $movement->party_id ? (int) $movement->party_id : null;
        $partySide = $this->cashPartySide($movement);

        if ($partySide !== null && ! $this->afterCutoff($movement->party_id, $partySide, $date)) {
            return null;
        }

        /*
         * Which account the other half of the cash line goes to, and whether the
         * party's balance goes down (a receipt or payment) or up (a refund).
         */
        $lines = match ($partySide) {
            'customer' => $incoming && $movement->category === 'customer_receipt'
                ? [$this->line('1000', $amount, 0), $this->line('1100', 0, $amount, $party)]
                : [$this->line('1100', $amount, 0, $party), $this->line('1000', 0, $amount)],
            'supplier' => $incoming
                ? [$this->line('1000', $amount, 0), $this->line('2000', 0, $amount, $party)]
                : [$this->line('2000', $amount, 0, $party), $this->line('1000', 0, $amount)],
            default => $this->operatingLines($movement, $amount, $incoming),
        };

        return $this->entry($date, $movement->currency, (string) $movement->number, $lines);
    }

    /**
     * Cash with no customer or supplier behind it, put where it belongs by its category: stock bought for cash
     * goes to inventory, capital and loans to equity and borrowings, running costs to expenses (kept by category so
     * a figure can be traced back), and so on. Anything unknown is an expense when it goes out, other income when it comes in.
     *
     * @return list<array{account: string, party: int|null, category: string|null, debit: int, credit: int}>
     */
    private function operatingLines(CashMovement $movement, int $amount, bool $incoming): array
    {
        $category = (string) $movement->category;

        if ($incoming) {
            $account = match ($category) {
                'capital' => '3000',
                'loan' => '2200',
                'asset_sale' => '1500',
                default => '4100',
            };

            return [$this->line('1000', $amount, 0), $this->line($account, 0, $amount, null, $account === '4100' ? $category : null)];
        }

        $account = match ($category) {
            'raw_material', 'goods_for_resale', 'packaging' => '1200',
            'tax_payment' => '2100',
            'asset_purchase' => '1500',
            default => '5100',
        };

        return [$this->line($account, $amount, 0, null, $account === '5100' ? $category : null), $this->line('1000', 0, $amount)];
    }

    /**
     * What the goods on a sales invoice cost, taken from the cost saved on each line when it was sold. It comes out
     * of inventory, so stock and profit both move. Lines with no saved cost are posted at zero.
     *
     * @return array{date: string, currency: string, reference: string, lines: list<array{account: string, party: int|null, category: string|null, debit: int, credit: int}>}|null
     */
    private function forCostOfGoods(FinancialDocument $document): ?array
    {
        if ($document->kind !== 'sale_invoice' || $this->forDocument($document) === null) {
            return null;
        }

        $cost = (int) $document->lines
            ->where('affects_inventory', true)
            ->sum(fn ($line): int => (int) round((float) $line->quantity * (float) $line->cost_price_snapshot * self::SCALE));

        return $this->entry($document->issue_date->toDateString(), $document->currency, 'COGS '.$document->number, [
            $this->line('5000', $cost, 0),
            $this->line('1200', 0, $cost),
        ]);
    }

    /**
     * Same side rules as the party statement: a customer receipt and an outgoing
     * refund sit on the customer account, a supplier payment and an incoming
     * refund on the supplier account. Everything else is an operating movement.
     */
    private function cashPartySide(CashMovement $movement): ?string
    {
        if ($movement->category === 'customer_receipt' || ($movement->category === 'refund' && $movement->direction === 'outgoing')) {
            return 'customer';
        }

        if ($movement->category === 'supplier_payment' || ($movement->category === 'refund' && $movement->direction === 'incoming')) {
            return 'supplier';
        }

        return null;
    }

    private function forAdjustment(PartyAdjustment $adjustment): ?array
    {
        if ($adjustment->status !== PartyAdjustment::STATUS_POSTED) {
            return null;
        }

        $amount = $this->units($adjustment->amount);
        $date = $adjustment->adjustment_date->toDateString();

        if ($amount <= 0 || ! $this->afterCutoff($adjustment->party_id, $adjustment->side, $date)) {
            return null;
        }

        $party = (int) $adjustment->party_id;
        if ($breakdown = $adjustment->return_breakdown) {
            $tax = $breakdown['tax'];
            $net = $amount - $tax;
            $stock = $breakdown['inventory'];
            $cost = $breakdown['cost'];
            $lines = $adjustment->side === 'customer' ? [
                $this->line('4200', $net, 0), $this->line('2100', $tax, 0), $this->line('1100', 0, $amount, $party),
                $this->line('1200', $cost, 0), $this->line('5000', 0, $cost),
            ] : [
                $this->line('2000', $amount, 0, $party), $this->line('1200', 0, $stock),
                $this->line('5100', 0, $net - $stock), $this->line('1300', 0, $tax),
            ];

            return $this->entry($date, $adjustment->currency, $adjustment->number, $lines);
        }
        $raises = $adjustment->side === 'customer'
            ? $adjustment->direction === PartyAdjustment::DIRECTION_OWED_TO_US
            : $adjustment->direction === PartyAdjustment::DIRECTION_WE_OWE;

        $lines = $adjustment->side === 'customer'
            ? ($raises
                ? [$this->line('1100', $amount, 0, $party), $this->line('2900', 0, $amount)]
                : [$this->line($adjustment->offset_group === null ? '4200' : '2900', $amount, 0), $this->line('1100', 0, $amount, $party)])
            : ($raises
                ? [$this->line('2900', $amount, 0), $this->line('2000', 0, $amount, $party)]
                : [$this->line('2000', $amount, 0, $party), $this->line('2900', 0, $amount)]);

        return $this->entry($date, $adjustment->currency, (string) $adjustment->number, $lines);
    }

    private function forSettlement(PartySettlement $settlement): ?array
    {
        if ($settlement->status !== PartySettlement::STATUS_POSTED) {
            return null;
        }

        $amount = $this->units($settlement->amount);

        if ($amount <= 0) {
            return null;
        }

        $party = (int) $settlement->party_id;

        return $this->entry($settlement->settlement_date->toDateString(), $settlement->currency, (string) ($settlement->number ?? 'SET-'.$settlement->id), [
            $this->line('2000', $amount, 0, $party),
            $this->line('1100', 0, $amount, $party),
        ]);
    }

    private function forPartner(FinancePartnerEntry $source): ?array
    {
        $amount = $this->units($source->amount);
        if ($source->voided_at !== null || $amount <= 0) {
            return null;
        }

        $partner = 'partner:'.$source->partner_id;
        $lines = match ($source->kind) {
            'capital_deposit' => [$this->line('1000', $amount, 0), $this->line('3010', 0, $amount, null, $partner)],
            'capital_return' => [$this->line('3010', $amount, 0, null, $partner), $this->line('1000', 0, $amount)],
            'profit_allocation' => [$this->line('3100', $amount, 0, null, $partner), $this->line('2300', 0, $amount, null, $partner)],
            'profit_payment', 'draw' => [$this->line('2300', $amount, 0, null, $partner), $this->line('1000', 0, $amount)],
            'draw_return' => [$this->line('1000', $amount, 0), $this->line('2300', 0, $amount, null, $partner)],
            default => throw new InvalidArgumentException('Unknown partner movement '.$source->kind.'.'),
        };

        return $this->entry($source->occurred_on->toDateString(), $source->currency, 'Partner #'.$source->partner_id.' / '.$source->kind.' #'.$source->id, $lines);
    }

    private function forSavings(FinanceSavingsEntry $source): ?array
    {
        $amount = $this->units($source->amount);
        if ($source->voided_at !== null || $amount <= 0) {
            return null;
        }

        $category = 'savings:'.$source->group_id;
        $lines = match ($source->kind) {
            'contribution' => [$this->line('1250', $amount, 0, null, $category), $this->line('1000', 0, $amount)],
            'payout' => [$this->line('1000', $amount, 0), $this->line('1250', 0, $amount, null, $category)],
            default => throw new InvalidArgumentException('Unknown savings movement '.$source->kind.'.'),
        };

        return $this->entry($source->occurred_on->toDateString(), $source->currency, 'Savings group #'.$source->group_id.' / '.$source->kind.' #'.$source->id, $lines);
    }

    private function forOpening(PartyOpeningBalance $opening): ?array
    {
        $amount = $this->units($opening->amount);

        if ($amount === 0) {
            return null;
        }

        $party = (int) $opening->party_id;
        $size = abs($amount);
        $currency = (string) (app(TenantContext::class)->organization()->preferences['currency'] ?? 'ILS');

        $lines = $opening->side === 'customer'
            ? ($amount > 0
                ? [$this->line('1100', $size, 0, $party), $this->line('3000', 0, $size)]
                : [$this->line('3000', $size, 0), $this->line('1100', 0, $size, $party)])
            : ($amount > 0
                ? [$this->line('3000', $size, 0), $this->line('2000', 0, $size, $party)]
                : [$this->line('2000', $size, 0, $party), $this->line('3000', 0, $size)]);

        return $this->entry($opening->as_of_date->toDateString(), $currency, 'Opening balance', $lines);
    }

    /**
     * Whether activity on this date counts, given the party's carried-balance
     * cutoff: anything on or before the opening balance date is already inside it.
     */
    private function afterCutoff(?int $partyId, string $side, string $date): bool
    {
        if ($partyId === null) {
            return true;
        }

        $key = $partyId.'|'.$side;

        if (! array_key_exists($key, $this->cutoffs)) {
            $this->cutoffs[$key] = PartyOpeningBalance::query()
                ->where('party_id', $partyId)
                ->where('side', $side)
                ->first()?->as_of_date?->toDateString();
        }

        return $this->cutoffs[$key] === null || $date > $this->cutoffs[$key];
    }

    /**
     * @param  list<array{account: string, party: int|null, debit: int, credit: int}>  $lines
     * @return array{date: string, currency: string, reference: string, lines: list<array{account: string, party: int|null, debit: int, credit: int}>}|null
     */
    private function entry(string $date, string $currency, string $reference, array $lines): ?array
    {
        $lines = array_values(array_filter($lines, fn (array $line): bool => $line['debit'] > 0 || $line['credit'] > 0));

        return $lines === [] ? null : [
            'date' => $date,
            'currency' => $currency,
            'reference' => $reference,
            'lines' => $lines,
        ];
    }

    /**
     * @return array{account: string, party: int|null, debit: int, credit: int}
     */
    private function line(string $account, int $debit, int $credit, ?int $party = null, ?string $category = null): array
    {
        return ['account' => $account, 'party' => $party, 'category' => $category, 'debit' => $debit, 'credit' => $credit];
    }

    /**
     * @param  list<array{account: string, party: int|null, debit: int, credit: int}>  $lines
     */
    private function signature(array $lines): string
    {
        $rows = array_map(fn (array $line): string => implode('|', [$line['account'], (int) $line['party'], (string) ($line['category'] ?? ''), $line['debit'], $line['credit']]), $lines);
        sort($rows);

        return implode(';', $rows);
    }

    private function units(mixed $value): int
    {
        return (int) round(((float) $value) * self::SCALE);
    }

    private function decimal(int $units): string
    {
        return number_format($units / self::SCALE, 4, '.', '');
    }
}
