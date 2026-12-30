import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { History } from 'lucide-react';
import { useEffect, useState } from 'react';
import { FPanel, Money, apiErrorText, financeButton, financeInput } from './shared';

type Entry = {
    reference: string;
    side: 'customer' | 'supplier';
    document: string | null;
    document_id: number | null;
    date: string;
    amount: string;
    currency: string;
    status: string;
};

type Offset = {
    group: string;
    reference: string;
    party: string | null;
    party_id: number;
    date: string;
    amount: string | null;
    currency: string;
    status: string;
    entries: Entry[];
};

type Result = { data: Offset[]; total: number; last_page: number };

export function OffsetHistory({ revision }: { revision: number }) {
    const ar = useLocale() === 'ar';
    const t = (a: string, e: string) => (ar ? a : e);
    const [query, setQuery] = useState('');
    const [status, setStatus] = useState('');
    const [page, setPage] = useState(1);
    const [error, setError] = useState('');
    const [result, setResult] = useState<Result | null>(null);
    const [retry, setRetry] = useState(0);

    useEffect(() => {
        const controller = new AbortController();
        setError('');
        setResult(null);
        const timer = window.setTimeout(async () => {
            try {
                const params = new URLSearchParams({ q: query.trim(), status, page: String(page) });
                const data = await apiRequest<Result>('/api/parties/offsets/history?' + params, { signal: controller.signal });
                if (!controller.signal.aborted) {
                    if (page > data.last_page) setPage(data.last_page);
                    else setResult(data);
                }
            } catch (failure) {
                if (!controller.signal.aborted) setError(apiErrorText(failure));
            }
        }, 220);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query, status, page, revision, retry]);

    const search = t('اسم الطرف أو رقم الفاتورة أو القيد', 'Party, invoice or entry number');
    const label = (value: string) =>
        value === 'posted'
            ? t('منفّذة', 'Posted')
            : value === 'voided'
              ? t('ملغاة', 'Voided')
              : t('بحاجة لمراجعة', 'Review needed');

    return (
        <FPanel icon={History} title={t('سجل المقاصات', 'Offset history')}>
            <div className="space-y-3 p-4">
                <p className="text-xs leading-5 text-[var(--ac-text-muted)]">
                    {t(
                        'المقاصة تسدّد من الجهتين دون حركة نقدية. المبلغ الظاهر محسوب مرة واحدة. افتح السطر لعرض الفواتير والقيود.',
                        'An offset settles both sides without moving cash. Each amount is counted once. Expand a row to see invoices and entries.',
                    )}
                </p>
                <div className="grid gap-2 sm:grid-cols-[1fr_11rem]">
                    <input
                        type="search"
                        className={financeInput}
                        maxLength={120}
                        placeholder={search}
                        aria-label={search}
                        value={query}
                        onChange={(e) => {
                            setQuery(e.target.value);
                            setPage(1);
                        }}
                    />
                    <select
                        className={financeInput}
                        aria-label={t('حالة المقاصة', 'Offset status')}
                        value={status}
                        onChange={(e) => {
                            setStatus(e.target.value);
                            setPage(1);
                        }}
                    >
                        <option value="">{t('كل الحالات', 'All statuses')}</option>
                        <option value="posted">{label('posted')}</option>
                        <option value="voided">{label('voided')}</option>
                    </select>
                </div>
                {error ? (
                    <div role="alert">
                        {error}{' '}
                        <button className={financeButton} onClick={() => setRetry((v) => v + 1)}>
                            {t('إعادة المحاولة', 'Retry')}
                        </button>
                    </div>
                ) : !result ? (
                    <p role="status">{t('جارٍ التحميل…', 'Loading…')}</p>
                ) : !result.total ? (
                    <p role="status">{t('لا توجد مقاصات مطابقة.', 'No matching offsets.')}</p>
                ) : (
                    <p className="text-xs" role="status">
                        {t('النتائج', 'Results')} · {result.total}
                    </p>
                )}
                {result?.data.map((row) => (
                    <details
                        key={row.group}
                        className="rounded-xl border border-[var(--ac-line)] text-sm text-[var(--ac-text)]"
                    >
                        <summary className="cursor-pointer p-3">
                            <b>{row.party || '—'}</b> · <bdi>{row.date}</bdi> · <bdi>{row.reference}</bdi>
                            <span className="mt-1 flex flex-wrap items-center justify-between gap-2">
                                <span
                                    className={
                                        row.status === 'posted' ? 'text-[var(--ac-accent)]' : 'text-[var(--ac-text-muted)]'
                                    }
                                >
                                    {label(row.status)}
                                </span>
                                {row.amount !== null && (
                                    <strong className={row.status === 'voided' ? 'line-through' : ''}>
                                        <Money value={row.amount} currency={row.currency} />
                                    </strong>
                                )}
                            </span>
                        </summary>
                        <div className="grid border-t border-[var(--ac-line)] sm:grid-cols-2">
                            {(['customer', 'supplier'] as const).map((side) => (
                                <div key={side} className="space-y-2 p-3">
                                    <b>
                                        {side === 'customer'
                                            ? t('فواتير البيع', 'Sales invoices')
                                            : t('فواتير الشراء', 'Purchase invoices')}
                                    </b>
                                    {row.entries
                                        .filter((e) => e.side === side)
                                        .map((e) => (
                                            <div key={e.reference} className="rounded-lg bg-[var(--ac-bg)] p-2 text-xs">
                                                <div className="flex flex-wrap justify-between gap-2">
                                                    {e.document_id ? (
                                                        <Link
                                                            className="font-bold text-[var(--ac-accent)] underline"
                                                            href={
                                                                '/app/invoices/' +
                                                                (side === 'customer' ? 'sales/' : 'purchases/') +
                                                                e.document_id
                                                            }
                                                        >
                                                            {e.document}
                                                        </Link>
                                                    ) : (
                                                        '—'
                                                    )}
                                                    <Money value={e.amount} currency={e.currency} />
                                                </div>
                                                <p className="mt-1 text-[var(--ac-text-muted)]">
                                                    <bdi>{e.reference}</bdi> · {e.date} · {label(e.status)}
                                                </p>
                                            </div>
                                        ))}
                                </div>
                            ))}
                        </div>
                        {row.party && (
                            <Link
                                className="block p-3 text-xs font-semibold text-[var(--ac-accent)]"
                                href={'/app/parties/' + row.party_id + '/statement'}
                            >
                                {t('كشف الحساب', 'Statement')}
                            </Link>
                        )}
                    </details>
                ))}
                {result && result.last_page > 1 && (
                    <div className="flex items-center justify-between gap-2">
                        <button type="button" className={financeButton} disabled={page === 1} onClick={() => setPage(page - 1)}>
                            {t('السابق', 'Previous')}
                        </button>
                        <bdi>
                            {page} / {result.last_page}
                        </bdi>
                        <button
                            type="button"
                            className={financeButton}
                            disabled={page >= result.last_page}
                            onClick={() => setPage(page + 1)}
                        >
                            {t('التالي', 'Next')}
                        </button>
                    </div>
                )}
            </div>
        </FPanel>
    );
}
