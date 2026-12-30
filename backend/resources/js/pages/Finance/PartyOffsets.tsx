import { OffsetHistory } from './OffsetHistory';
import { AppShell } from '@/layouts/AppShell';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { ArrowLeftRight, Check, Eye, Scale } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { FPanel, FinanceHeader, Money, SummaryCard, apiErrorText, financeButton, financePrimary } from './shared';

type DualParty = {
    party_id: number;
    currency: string;
    name: string;
    sales_open: number;
    purchases_open: number;
    available: number;
};

const partyKey = (party: DualParty) => party.party_id + '-' + party.currency;

type Pair = {
    sale_number: string;
    sale_date: string;
    purchase_number: string;
    purchase_date: string;
    amount: string;
};

type Plan = {
    preview_key: string;
    pairs: Pair[];
    total: number;
    available: number;
};

export default function PartyOffsets() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);

    const [revision, setRevision] = useState(0);
    const [parties, setParties] = useState<DualParty[]>([]);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [message, setMessage] = useState('');
    const [openId, setOpenId] = useState<string | null>(null);
    const [amount, setAmount] = useState('');
    const [plan, setPlan] = useState<Plan | null>(null);

    const load = useCallback(async (): Promise<void> => {
        try {
            const response = await apiRequest<{ data: DualParty[] }>('/api/parties/offsets');

            setParties(response.data);
        } catch (failure) {
            setError(apiErrorText(failure));
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        void load();
    }, [load]);

    const body = (currency: string, value: string, key?: string): string =>
        JSON.stringify({ currency, amount: value.trim() || null, preview_key: key });

    const preview = async (party: DualParty): Promise<void> => {
        setBusy(true);
        setError('');
        setMessage('');
        const value = partyKey(party) === openId ? amount : '';
        setAmount(value);
        setOpenId(partyKey(party));
        setPlan(null);

        try {
            const response = await apiRequest<{ data: Plan }>(`/api/parties/${party.party_id}/offsets/preview`, {
                method: 'POST',
                body: body(party.currency, value),
            });

            setPlan(response.data);
        } catch (failure) {
            setPlan(null);
            setError(apiErrorText(failure));
        } finally {
            setBusy(false);
        }
    };

    const apply = async (party: DualParty): Promise<void> => {
        if (!plan || partyKey(party) !== openId || busy) return;
        setBusy(true);
        setError('');

        try {
            await apiRequest(`/api/parties/${party.party_id}/offsets`, {
                method: 'POST',
                body: body(party.currency, amount, plan.preview_key),
            });
            setMessage(text('تمت المقاصة مع ' + party.name + '.', 'Offset completed with ' + party.name + '.'));
            setOpenId(null);
            setPlan(null);
            setAmount('');
            setRevision((v) => v + 1);
            await load();
        } catch (failure) {
            setPlan(null);
            setError(apiErrorText(failure));
        } finally {
            setBusy(false);
        }
    };

    const totals = new Map<string, number>();
    for (const party of parties) {
        totals.set(party.currency, (totals.get(party.currency) ?? 0) + party.available);
    }

    return (
        <AppShell>
            <Head title={text('مقاصة العملاء الموردين', 'Customer-supplier offsets')} />
            <main className="mx-auto w-full max-w-[1100px] space-y-5 px-4 py-6 sm:px-6 lg:px-8">
                <FinanceHeader
                    actions={
                        <a className={financeButton + ' whitespace-nowrap'} href="#offset-history">
                            {text('سجل المقاصات', 'Offset history')}
                        </a>
                    }
                    title={text('مقاصة العميل والمورد', 'Customer-supplier offsets')}
                    subtitle={text(
                        'تُسوّى فواتير البيع والشراء لنفس الطرف وبنفس العملة، بدءاً بالأقدم، دون حركة نقدية.',
                        'Offset sales against purchases for the same party and currency, oldest first. No cash moves.',
                    )}
                />

                <section className="grid gap-3 sm:grid-cols-2">
                    <SummaryCard
                        label={text('أطراف قابلة للمقاصة', 'Parties to offset')}
                        value={new Set(parties.map((party) => party.party_id)).size}
                        icon={ArrowLeftRight}
                        tone="blue"
                    />
                    <SummaryCard
                        label={text('إجمالي المتاح للمقاصة', 'Total available')}
                        value={
                            totals.size
                                ? Array.from(totals, ([currency, value]) => (
                                      <span key={currency} className="block">
                                          <Money value={value} currency={currency} />
                                      </span>
                                  ))
                                : 0
                        }
                        icon={Scale}
                        tone="green"
                    />
                </section>

                {error && (
                    <div className="rounded-[14px] border border-red-200 bg-red-50 p-4 text-sm text-red-700">{error}</div>
                )}
                {message && (
                    <div className="rounded-[14px] border border-emerald-500/25 bg-emerald-500/10 p-4 text-sm text-emerald-500">
                        {message}
                    </div>
                )}

                <FPanel title={text('الأطراف', 'Parties')} icon={ArrowLeftRight}>
                    {loading ? (
                        <p className="p-10 text-center text-sm text-[var(--ac-text-muted)]">
                            {text('جارٍ التحميل…', 'Loading…')}
                        </p>
                    ) : !parties.length ? (
                        <p className="p-10 text-center text-sm text-[var(--ac-text-muted)]">
                            {text(
                                'لا توجد فواتير بيع وشراء مفتوحة لنفس الطرف بنفس العملة.',
                                'No party has open sales and purchases in the same currency.',
                            )}
                        </p>
                    ) : (
                        <div className="divide-y divide-[var(--ac-line)]">
                            {parties.map((party) => {
                                const isOpen = openId === partyKey(party);

                                return (
                                    <div key={partyKey(party)} className="p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <div>
                                                <p className="text-sm font-bold text-[var(--ac-text)]">{party.name}</p>
                                                <p className="mt-1 text-xs text-[var(--ac-text-muted)]">
                                                    {text('له علينا (شراء): ', 'We owe (purchases): ')}
                                                    <Money value={party.purchases_open} currency={party.currency} />
                                                    {' · '}
                                                    {text('لنا عليه (بيع): ', 'Owed to us (sales): ')}
                                                    <Money value={party.sales_open} currency={party.currency} />
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="text-xs text-[var(--ac-text-muted)]">
                                                    {text('المتاح', 'Available')}
                                                </span>
                                                <strong className="text-sm">
                                                    <Money value={party.available} currency={party.currency} />
                                                </strong>
                                                <button
                                                    type="button"
                                                    className={financeButton}
                                                    disabled={busy}
                                                    onClick={() => void preview(party)}
                                                >
                                                    <Eye className="size-4" />
                                                    {text('معاينة', 'Preview')}
                                                </button>
                                            </div>
                                        </div>

                                        {isOpen && (
                                            <div className="mt-4 space-y-3 rounded-[14px] border border-[var(--ac-line)] p-4">
                                                <label className="flex flex-wrap items-center gap-2 text-xs text-[var(--ac-text-muted)]">
                                                    {text('مبلغ جزئي (اتركه فارغاً للكل)', 'Partial amount (blank for all)')}
                                                    <input
                                                        value={amount}
                                                        inputMode="decimal"
                                                        disabled={busy}
                                                        onChange={(event) => {
                                                            setAmount(event.target.value);
                                                            setPlan(null);
                                                        }}
                                                        className="w-32 rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-bg)] px-2 py-1.5 text-xs text-[var(--ac-text)]"
                                                    />
                                                    <button
                                                        type="button"
                                                        className={financeButton}
                                                        disabled={busy}
                                                        onClick={() => void preview(party)}
                                                    >
                                                        {text('تحديث المعاينة', 'Refresh')}
                                                    </button>
                                                </label>

                                                {!plan && !busy && (
                                                    <p className="text-xs">
                                                        {text(
                                                            'حدّث المعاينة لمراجعة المبلغ والفواتير قبل التنفيذ.',
                                                            'Refresh the preview to check invoices and amount before posting.',
                                                        )}
                                                    </p>
                                                )}
                                                {plan && (
                                                    <>
                                                        <div className="overflow-x-auto">
                                                            <table className="w-full text-start text-xs">
                                                                <thead>
                                                                    <tr className="text-[10px] font-bold uppercase text-[var(--ac-text-muted)]">
                                                                        <th className="py-2 text-start">
                                                                            {text('فاتورة البيع', 'Sale')}
                                                                        </th>
                                                                        <th className="py-2 text-start">
                                                                            {text('فاتورة الشراء', 'Purchase')}
                                                                        </th>
                                                                        <th className="py-2 text-start">
                                                                            {text('المبلغ', 'Amount')}
                                                                        </th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    {plan.pairs.map((pair, index) => (
                                                                        <tr
                                                                            key={index}
                                                                            className="border-t border-[var(--ac-line)]"
                                                                        >
                                                                            <td className="py-2">
                                                                                {pair.sale_number} · {pair.sale_date}
                                                                            </td>
                                                                            <td className="py-2">
                                                                                {pair.purchase_number} · {pair.purchase_date}
                                                                            </td>
                                                                            <td className="py-2">
                                                                                <Money
                                                                                    value={pair.amount}
                                                                                    currency={party.currency}
                                                                                />
                                                                            </td>
                                                                        </tr>
                                                                    ))}
                                                                </tbody>
                                                            </table>
                                                        </div>

                                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                                            <strong className="text-sm">
                                                                {text('إجمالي المقاصة: ', 'Offset total: ')}
                                                                <Money value={plan.total} currency={party.currency} />
                                                            </strong>
                                                            <button
                                                                type="button"
                                                                className={financePrimary}
                                                                disabled={busy || plan.pairs.length === 0}
                                                                onClick={() => void apply(party)}
                                                            >
                                                                <Check className="size-4" />
                                                                {text('تنفيذ المقاصة', 'Run offset')}
                                                            </button>
                                                        </div>
                                                    </>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </FPanel>
                <section id="offset-history" className="scroll-mt-24">
                    <OffsetHistory revision={revision} />
                </section>
            </main>
        </AppShell>
    );
}
