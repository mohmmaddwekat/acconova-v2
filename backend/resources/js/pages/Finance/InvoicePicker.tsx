import { ModalPortal } from '@/components/feedback/ModalPortal';
import { apiRequest } from '@/lib/http';
import { Check, ChevronLeft, ChevronRight, FileSearch, Search, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { financeButton, financeInput } from './shared';

type Option = { id: number; number: string; party: { name: string } | null; issue_date: string; total: string | number; status: string };

type Meta = { current_page: number; last_page: number; total?: number };

const statusLabels: Record<string, [string, string]> = {
    draft: ['مسودة', 'Draft'],
    issued: ['صادرة', 'Issued'],
    partially_paid: ['مدفوعة جزئياً', 'Partly paid'],
    paid: ['مدفوعة', 'Paid'],
    overpaid: ['مدفوعة بزيادة', 'Overpaid'],
    void: ['ملغاة', 'Void'],
    voided: ['ملغاة', 'Void'],
};

/**
 * Sales-invoice picker: a button that opens a pop-up table with a search box and a date range, so the right
 * invoice is found by number, customer or date instead of scrolling a long drop-down.
 */
export function InvoicePicker({
    ar,
    selectedId,
    onPick,
    onClear,
}: {
    ar: boolean;
    selectedId: string;
    onPick: (id: string) => void;
    onClear: () => void;
}) {
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');
    const [page, setPage] = useState(1);
    const [options, setOptions] = useState<Option[]>([]);
    const [meta, setMeta] = useState<Meta>({ current_page: 1, last_page: 1 });
    const [loading, setLoading] = useState(false);
    const [label, setLabel] = useState('');

    useEffect(() => {
        setPage(1);
    }, [query, dateFrom, dateTo]);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const handle = window.setTimeout(() => {
            setLoading(true);

            const params = new URLSearchParams({ kind: 'sale_invoice', per_page: '10', page: String(page), sort: 'issue_date', sort_direction: 'desc' });

            if (query.trim() !== '') {
                params.set('search', query.trim());
            }

            if (dateFrom !== '') {
                params.set('date_from', dateFrom);
            }

            if (dateTo !== '') {
                params.set('date_to', dateTo);
            }

            apiRequest<{ data: Option[]; meta: Meta }>('/api/finance/documents?' + params.toString())
                .then((response) => {
                    setOptions(response.data);
                    setMeta(response.meta);
                })
                .catch(() => setOptions([]))
                .finally(() => setLoading(false));
        }, 250);

        return () => window.clearTimeout(handle);
    }, [open, query, dateFrom, dateTo, page]);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const onKey = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('keydown', onKey);

        return () => document.removeEventListener('keydown', onKey);
    }, [open]);

    const statusText = (status: string): string => {
        const pair = statusLabels[status];

        return pair ? (ar ? pair[0] : pair[1]) : status;
    };

    return (
        <>
            {selectedId !== '' ? (
                <div className="flex items-center justify-between gap-3 rounded-[10px] border border-[var(--ac-accent)] bg-[var(--ac-accent-soft)] px-3 py-2.5 text-sm">
                    <span className="flex min-w-0 items-center gap-2 font-semibold text-[var(--ac-text)]">
                        <Check size={15} className="shrink-0 text-[var(--ac-accent)]" />
                        <span className="truncate">{label !== '' ? label : text('فاتورة محددة', 'Selected invoice') + ' #' + selectedId}</span>
                    </span>
                    <span className="flex shrink-0 items-center gap-1">
                        <button type="button" className="rounded-[8px] px-2 py-1 text-xs font-semibold text-[var(--ac-accent)] hover:bg-white/60" onClick={() => setOpen(true)}>
                            {text('تغيير', 'Change')}
                        </button>
                        <button
                            type="button"
                            aria-label={text('إلغاء اختيار الفاتورة', 'Clear the invoice')}
                            className="rounded-full p-1 text-[var(--ac-text-muted)] hover:bg-white/60"
                            onClick={() => {
                                setLabel('');
                                onClear();
                            }}
                        >
                            <X size={15} />
                        </button>
                    </span>
                </div>
            ) : (
                <button type="button" className={financeButton + ' w-full sm:w-auto'} onClick={() => setOpen(true)}>
                    <FileSearch size={15} />
                    {text('اختيار فاتورة', 'Choose an invoice')}
                </button>
            )}

            {open && (
                <ModalPortal><div
                    className="fixed inset-0 z-[80] flex items-center justify-center bg-black/40 p-3 print:hidden"
                    onMouseDown={(event) => {
                        if (event.target === event.currentTarget) {
                            setOpen(false);
                        }
                    }}
                >
                    <div role="dialog" aria-modal="true" dir={ar ? 'rtl' : 'ltr'} className="flex max-h-[90vh] w-full max-w-[860px] flex-col rounded-[18px] border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-xl">
                        <header className="flex items-center justify-between gap-3 border-b border-[var(--ac-line)] px-4 py-3.5">
                            <h2 className="text-sm font-bold text-[var(--ac-text)]">{text('اختيار فاتورة بيع', 'Choose a sales invoice')}</h2>
                            <button type="button" aria-label={text('إغلاق', 'Close')} className="rounded-full p-1.5 text-[var(--ac-text-muted)] hover:bg-[var(--ac-surface-soft)]" onClick={() => setOpen(false)}>
                                <X size={17} />
                            </button>
                        </header>

                        <div className="grid gap-3 border-b border-[var(--ac-line)] p-4 sm:grid-cols-[1fr_150px_150px]">
                            <div className="relative">
                                <Search size={15} className="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 text-[var(--ac-text-faint)]" />
                                <input
                                    autoFocus
                                    className={financeInput + ' ps-9'}
                                    placeholder={text('بحث برقم الفاتورة أو اسم الزبون…', 'Search by invoice number or customer…')}
                                    value={query}
                                    onChange={(event) => setQuery(event.target.value)}
                                />
                            </div>
                            <label className="text-[11px] font-semibold text-[var(--ac-text-muted)]">
                                {text('من تاريخ', 'From date')}
                                <input type="date" className={financeInput + ' mt-1'} value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} />
                            </label>
                            <label className="text-[11px] font-semibold text-[var(--ac-text-muted)]">
                                {text('إلى تاريخ', 'To date')}
                                <input type="date" className={financeInput + ' mt-1'} value={dateTo} min={dateFrom || undefined} onChange={(event) => setDateTo(event.target.value)} />
                            </label>
                        </div>

                        <div className="min-h-0 flex-1 overflow-auto">
                            <table className="w-full min-w-[560px] text-xs">
                                <thead className="sticky top-0 bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                    <tr>
                                        <th className="px-3 py-2.5 text-start font-semibold">{text('رقم الفاتورة', 'Number')}</th>
                                        <th className="px-3 py-2.5 text-start font-semibold">{text('الزبون', 'Customer')}</th>
                                        <th className="px-3 py-2.5 text-start font-semibold">{text('التاريخ', 'Date')}</th>
                                        <th className="px-3 py-2.5 text-start font-semibold">{text('المبلغ', 'Total')}</th>
                                        <th className="px-3 py-2.5 text-start font-semibold">{text('الحالة', 'Status')}</th>
                                    </tr>
                                </thead>
                                <tbody className={loading ? 'opacity-50' : ''}>
                                    {options.map((option) => (
                                        <tr
                                            key={option.id}
                                            tabIndex={0}
                                            className="cursor-pointer border-t border-[var(--ac-line)] hover:bg-[var(--ac-accent-soft)] focus:bg-[var(--ac-accent-soft)] focus:outline-none"
                                            onClick={() => {
                                                setLabel(option.number + ' · ' + (option.party?.name ?? '—') + ' · ' + option.issue_date);
                                                setOpen(false);
                                                onPick(String(option.id));
                                            }}
                                            onKeyDown={(event) => {
                                                if (event.key === 'Enter') {
                                                    event.currentTarget.click();
                                                }
                                            }}
                                        >
                                            <td className="px-3 py-2.5 text-start font-semibold" dir="ltr">{option.number}</td>
                                            <td className="px-3 py-2.5 text-start">{option.party?.name ?? '—'}</td>
                                            <td className="px-3 py-2.5 text-start" dir="ltr">{option.issue_date}</td>
                                            <td className="px-3 py-2.5 text-start font-semibold" dir="ltr">
                                                {Number(option.total).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                            </td>
                                            <td className="px-3 py-2.5 text-start text-[var(--ac-text-muted)]">{statusText(option.status)}</td>
                                        </tr>
                                    ))}
                                    {!loading && options.length === 0 && (
                                        <tr><td colSpan={5} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا توجد فواتير مطابقة.', 'No matching invoices.')}</td></tr>
                                    )}
                                    {loading && options.length === 0 && (
                                        <tr><td colSpan={5} className="p-8 text-center text-[var(--ac-text-muted)]">{text('جارٍ التحميل…', 'Loading…')}</td></tr>
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <footer className="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--ac-line)] px-4 py-3 text-xs text-[var(--ac-text-muted)]">
                            <span>
                                {text('صفحة', 'Page')} {meta.current_page} {text('من', 'of')} {meta.last_page}
                                {typeof meta.total === 'number' ? ' · ' + String(meta.total) + ' ' + text('فاتورة', 'invoices') : ''}
                            </span>
                            <span className="flex gap-2">
                                <button type="button" className={financeButton} disabled={page <= 1 || loading} onClick={() => setPage((current) => current - 1)}>
                                    {ar ? <ChevronRight size={14} /> : <ChevronLeft size={14} />}
                                    {text('السابق', 'Previous')}
                                </button>
                                <button type="button" className={financeButton} disabled={page >= meta.last_page || loading} onClick={() => setPage((current) => current + 1)}>
                                    {text('التالي', 'Next')}
                                    {ar ? <ChevronLeft size={14} /> : <ChevronRight size={14} />}
                                </button>
                            </span>
                        </footer>
                    </div>
                </div></ModalPortal>
            )}
        </>
    );
}
