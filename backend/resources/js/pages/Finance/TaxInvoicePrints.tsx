import { AppShell } from '@/layouts/AppShell';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head, usePage } from '@inertiajs/react';
import { Pencil, Plus, Printer, Save, Trash2, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { AppPageProps } from '@/types/app';
import { FPanel, FinanceHeader, apiErrorText, financeButton, financeInput, financePrimary } from './shared';
import { InvoicePicker } from './InvoicePicker';
import { PrintSheet, amountInArabicWords, formatMoney, formatQuantity, sheetCell } from './printDocuments';

type Line = { product_name: string; quantity: string; unit: string; unit_price: string };

type TaxInvoice = {
    id: number;
    number: string;
    financial_document_id: number | null;
    customer_name: string;
    owner_name: string | null;
    operator_number: string | null;
    issued_on: string;
    lines: Array<{ product_name: string; quantity: number; unit: string; unit_price: number }>;
    total: string;
    notes: string | null;
};

type InvoiceDetail = { party: { name: string } | null; lines: Array<{ description: string; quantity: string | number; unit: string | null; unit_price: string | number }> };

type Form = {
    id: number | null;
    financialDocumentId: number | null;
    customer: string;
    owner: string;
    operator: string;
    date: string;
    notes: string;
    lines: Line[];
};

const emptyLine = (): Line => ({ product_name: '', quantity: '', unit: '', unit_price: '' });

const units = ['كيس', 'جالون', 'علبة', 'قطعة', 'كيلو', 'عدد', 'كرتونة', 'شوال'];

const formTotal = (lines: Line[]): number => lines.reduce((sum, line) => sum + Math.round(Number(line.quantity) * Number(line.unit_price) * 100) / 100, 0);

export default function TaxInvoicePrints() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const organization = usePage<AppPageProps>().props.workspace.activeOrganization;
    const companyName = organization?.name ?? '';

    const [invoices, setInvoices] = useState<TaxInvoice[]>([]);
    const [salesId, setSalesId] = useState(() => new URLSearchParams(window.location.search).get('invoice') ?? '');
    const [form, setForm] = useState<Form | null>(null);
    const operatorSetting = useRef('');
    const [printing, setPrinting] = useState<TaxInvoice | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const load = useCallback(async (): Promise<TaxInvoice[]> => {
        const response = await apiRequest<{ data: TaxInvoice[]; meta?: { operator_number: string | null } }>('/api/finance/tax-invoice-prints');

        operatorSetting.current = response.meta?.operator_number ?? '';
        setInvoices(response.data);

        return response.data;
    }, []);

    const blankForm = useCallback((list: TaxInvoice[]): Form => ({
        id: null,
        financialDocumentId: null,
        customer: '',
        owner: list[0]?.owner_name ?? '',
        operator: operatorSetting.current || (list[0]?.operator_number ?? ''),
        date: new Date().toISOString().slice(0, 10),
        notes: '',
        lines: [emptyLine()],
    }), []);

    useEffect(() => {
        void load()
            .then((list) => setForm(blankForm(list)))
            .catch(() => setError(text('تعذّر تحميل الفواتير.', 'The invoices could not be loaded.')));
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [load]);

    useEffect(() => {
        if (salesId !== '' && form && form.id === null && form.financialDocumentId === null && form.customer === '') {
            void fillFromInvoice(salesId);
        }
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [salesId, form === null]);

    async function fillFromInvoice(id: string): Promise<void> {
        setError('');

        try {
            const response = await apiRequest<{ data: InvoiceDetail }>('/api/finance/documents/' + id);
            const detail = response.data;

            setForm((current) => (current
                ? {
                    ...current,
                    id: null,
                    financialDocumentId: Number(id),
                    customer: detail.party?.name ?? '',
                    lines: detail.lines.map((line) => ({ product_name: line.description, quantity: String(Number(line.quantity)), unit: line.unit ?? '', unit_price: String(Number(line.unit_price)) })),
                }
                : current));
        } catch (failure) {
            setError(apiErrorText(failure));
        }
    }

    function edit(invoice: TaxInvoice): void {
        setForm({
            id: invoice.id,
            financialDocumentId: invoice.financial_document_id,
            customer: invoice.customer_name,
            owner: invoice.owner_name ?? '',
            operator: invoice.operator_number ?? '',
            date: invoice.issued_on,
            notes: invoice.notes ?? '',
            lines: invoice.lines.map((line) => ({ product_name: line.product_name, quantity: String(line.quantity), unit: line.unit, unit_price: String(line.unit_price) })),
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function printInvoice(invoice: TaxInvoice): void {
        setPrinting(invoice);
        window.setTimeout(() => window.print(), 80);
    }

    async function save(printAfter: boolean): Promise<void> {
        if (!form) {
            return;
        }

        setBusy(true);
        setError('');

        const body = {
            customer_name: form.customer,
            owner_name: form.owner || null,
            operator_number: form.operator || null,
            issued_on: form.date,
            notes: form.notes || null,
            lines: form.lines
                .filter((line) => line.product_name.trim() !== '')
                .map((line) => ({ product_name: line.product_name, quantity: Number(line.quantity), unit: line.unit, unit_price: Number(line.unit_price || 0) })),
        };

        try {
            const response = await apiRequest<{ data: TaxInvoice }>(
                form.id === null ? '/api/finance/tax-invoice-prints' : '/api/finance/tax-invoice-prints/' + String(form.id),
                {
                    method: form.id === null ? 'POST' : 'PATCH',
                    body: JSON.stringify(form.id === null && form.financialDocumentId ? { ...body, financial_document_id: form.financialDocumentId } : body),
                },
            );

            const list = await load();

            setForm(blankForm(list));
            setSalesId('');

            if (printAfter) {
                printInvoice(response.data);
            }
        } catch (failure) {
            setError(apiErrorText(failure));
        } finally {
            setBusy(false);
        }
    }

    const patch = (changes: Partial<Form>): void => setForm((current) => (current ? { ...current, ...changes } : current));
    const setLine = (index: number, changes: Partial<Line>): void => setForm((current) => (current ? { ...current, lines: current.lines.map((line, position) => (position === index ? { ...line, ...changes } : line)) } : current));
    const ready = form !== null && form.customer.trim() !== '' && form.lines.some((line) => line.product_name.trim() !== '' && Number(line.quantity) > 0);

    return (
        <AppShell>
            <Head title={text('فاتورة ضريبة', 'Tax invoice')} />

            <main dir={ar ? 'rtl' : 'ltr'} className="mx-auto w-full max-w-[1100px] space-y-5 px-3 py-5 sm:px-5 print:hidden">
                <FinanceHeader
                    title={text('فاتورة ضريبة', 'Tax invoice')}
                    subtitle={text('اختر فاتورة بيع لتعبئة البيانات تلقائياً أو اكتبها من الصفر، عدّل ما تريد، ثم احفظ واطبع. تبقى محفوظة وتقدر تعدّلها وتطبعها بأي وقت. هي نسخة للطباعة فقط ولا تؤثر على الحسابات ولا رصيد الزبون.', 'Pick a sales invoice to fill in the data or write one from scratch, edit anything, then save and print. Saved invoices can be edited and reprinted at any time. This is a print copy only: it does not touch the books or the customer balance.')}
                />

                {error && <div role="alert" className="rounded-[12px] border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}

                {form && (
                    <FPanel title={form.id === null ? text('فاتورة جديدة', 'New invoice') : text('تعديل الفاتورة', 'Edit invoice')}>
                        <div className="space-y-4 p-4">
                            {form.id === null && (
                                <div className="block text-xs font-semibold">
                                    {text('تعبئة من فاتورة بيع (اختياري)', 'Fill from a sales invoice (optional)')}
                                    <div className="mt-1">
                                        <InvoicePicker
                                            ar={ar}
                                            selectedId={salesId}
                                            onPick={(id) => {
                                                setSalesId(id);
                                                void fillFromInvoice(id);
                                            }}
                                            onClear={() => {
                                                setSalesId('');
                                                setForm(blankForm(invoices));
                                            }}
                                        />
                                    </div>
                                </div>
                            )}

                            <div className="grid gap-3 sm:grid-cols-2">
                                <label className="text-xs font-semibold">
                                    {text('صاحب المصنع', 'Factory owner')}
                                    <input className={financeInput + ' mt-1'} value={form.owner} onChange={(event) => patch({ owner: event.target.value })} />
                                </label>
                                {operatorSetting.current !== '' ? (
                                    <div className="text-xs font-semibold">
                                        {text('رقم المشغل المرخص', 'Licensed operator number')}
                                        <div className="mt-1 rounded-[10px] border border-dashed border-[var(--ac-line)] bg-[var(--ac-surface-soft)] px-3 py-2.5 text-sm" dir="ltr">{operatorSetting.current}</div>
                                        <span className="mt-1 block text-[10px] font-normal text-[var(--ac-text-muted)]">{text('ثابت من إعدادات المالية.', 'Set in the finance settings.')}</span>
                                    </div>
                                ) : (
                                <label className="text-xs font-semibold">
                                        {text('رقم المشغل', 'Operator number')}
                                        <input className={financeInput + ' mt-1'} dir="ltr" value={form.operator} onChange={(event) => patch({ operator: event.target.value })} />
                                    </label>
                                )}
                                <label className="text-xs font-semibold">
                                    {text('التاريخ', 'Date')}
                                    <input type="date" className={financeInput + ' mt-1'} value={form.date} onChange={(event) => patch({ date: event.target.value })} />
                                </label>
                                <label className="text-xs font-semibold">
                                    {text('الاسم (الزبون)', 'Name (customer)')}
                                    <input className={financeInput + ' mt-1'} value={form.customer} onChange={(event) => patch({ customer: event.target.value })} />
                                </label>
                            </div>

                            <div className="space-y-2">
                                <div className="hidden grid-cols-[110px_1fr_120px_120px_auto] gap-2 px-1 text-[11px] font-semibold text-[var(--ac-text-muted)] sm:grid">
                                    <span>{text('العدد', 'Quantity')}</span>
                                    <span>{text('اسم المنتج', 'Product')}</span>
                                    <span>{text('الوحدة', 'Unit')}</span>
                                    <span>{text('السعر', 'Price')}</span>
                                    <span />
                                </div>
                                {form.lines.map((line, index) => (
                                    <div key={index} className="grid grid-cols-2 gap-2 sm:grid-cols-[110px_1fr_120px_120px_auto]">
                                        <input className={financeInput} type="number" min="0" step="any" aria-label={text('العدد', 'Quantity')} placeholder={text('العدد', 'Quantity')} value={line.quantity} onChange={(event) => setLine(index, { quantity: event.target.value })} />
                                        <input className={financeInput + ' col-span-2 sm:col-span-1'} aria-label={text('اسم المنتج', 'Product')} placeholder={text('اسم المنتج', 'Product')} value={line.product_name} onChange={(event) => setLine(index, { product_name: event.target.value })} />
                                        <input className={financeInput} list="tax-units" aria-label={text('الوحدة', 'Unit')} placeholder={text('الوحدة', 'Unit')} value={line.unit} onChange={(event) => setLine(index, { unit: event.target.value })} />
                                        <input className={financeInput} type="number" min="0" step="any" aria-label={text('السعر', 'Price')} placeholder={text('السعر', 'Price')} value={line.unit_price} onChange={(event) => setLine(index, { unit_price: event.target.value })} />
                                        <button type="button" aria-label={text('حذف السطر', 'Remove line')} className={financeButton} disabled={form.lines.length === 1} onClick={() => patch({ lines: form.lines.filter((_, position) => position !== index) })}>
                                            <Trash2 size={14} />
                                        </button>
                                    </div>
                                ))}
                                <datalist id="tax-units">{units.map((unit) => <option key={unit} value={unit} />)}</datalist>
                            </div>

                            <div className="rounded-[12px] bg-[var(--ac-surface-soft)] px-4 py-3 text-sm">
                                <div><strong>{text('المجموع: ', 'Total: ')}</strong><span dir="ltr">{formatMoney(formTotal(form.lines))}</span></div>
                                <div className="mt-1 text-xs text-[var(--ac-text-muted)]">{amountInArabicWords(formTotal(form.lines))}</div>
                            </div>

                            <label className="block text-xs font-semibold">
                                {text('ملاحظات (اختياري)', 'Notes (optional)')}
                                <input className={financeInput + ' mt-1'} value={form.notes} onChange={(event) => patch({ notes: event.target.value })} />
                            </label>

                            <div className="flex flex-wrap gap-2">
                                <button type="button" className={financeButton} onClick={() => patch({ lines: [...form.lines, emptyLine()] })}>
                                    <Plus size={14} />{text('إضافة منتج', 'Add a product')}
                                </button>
                                <button type="button" className={financePrimary} disabled={busy || !ready} onClick={() => void save(true)}>
                                    <Printer size={15} />{text('حفظ وطباعة', 'Save and print')}
                                </button>
                                <button type="button" className={financeButton} disabled={busy || !ready} onClick={() => void save(false)}>
                                    <Save size={14} />{text('حفظ فقط', 'Save only')}
                                </button>
                                {(form.id !== null || form.customer !== '' || form.financialDocumentId !== null) && (
                                    <button type="button" className={financeButton} onClick={() => { setForm(blankForm(invoices)); setSalesId(''); }}>
                                        <X size={14} />{text('جديد / إلغاء', 'New / cancel')}
                                    </button>
                                )}
                            </div>
                        </div>
                    </FPanel>
                )}

                <FPanel title={text('الفواتير المحفوظة', 'Saved invoices')}>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[620px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-3 py-2.5 text-start font-semibold">{text('الرقم', 'Number')}</th>
                                    <th className="px-3 py-2.5 text-start font-semibold">{text('الزبون', 'Customer')}</th>
                                    <th className="px-3 py-2.5 text-start font-semibold">{text('التاريخ', 'Date')}</th>
                                    <th className="px-3 py-2.5 text-start font-semibold">{text('المجموع', 'Total')}</th>
                                    <th className="px-3 py-2.5" />
                                </tr>
                            </thead>
                            <tbody>
                                {invoices.map((invoice) => (
                                    <tr key={invoice.id} className="border-t border-[var(--ac-line)]">
                                        <td className="px-3 py-2.5 text-start font-semibold" dir="ltr">{invoice.number}</td>
                                        <td className="px-3 py-2.5 text-start">{invoice.customer_name}</td>
                                        <td className="px-3 py-2.5 text-start" dir="ltr">{invoice.issued_on}</td>
                                        <td className="px-3 py-2.5 text-start" dir="ltr">{formatMoney(invoice.total)}</td>
                                        <td className="px-3 py-2.5 text-end">
                                            <div className="flex justify-end gap-2">
                                                <button type="button" className={financeButton} onClick={() => edit(invoice)}>
                                                    <Pencil size={14} />{text('تعديل', 'Edit')}
                                                </button>
                                                <button type="button" className={financeButton} onClick={() => printInvoice(invoice)}>
                                                    <Printer size={14} />{text('طباعة', 'Print')}
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {invoices.length === 0 && (
                                    <tr><td colSpan={5} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا فواتير بعد.', 'No invoices yet.')}</td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </FPanel>
            </main>

            {printing && (
                <PrintSheet className="ac-tax-print">
                    <header className="text-center">
                        <div className="text-2xl font-bold">{companyName}</div>
                        {printing.owner_name && <div className="mt-1 text-base">{'لصاحبه: ' + printing.owner_name}</div>}
                        <h1 className="mt-3 text-xl font-bold">{'فاتورة ضريبة'}</h1>
                    </header>

                    <div className="mt-5 flex items-center justify-between text-sm font-bold">
                        <span>{'رقم المشغل: '}<span dir="ltr">{printing.operator_number || operatorSetting.current}</span></span>
                        <span>{'رقم الفاتورة: '}<span dir="ltr">{printing.number}</span></span>
                    </div>

                    <div className="mt-3 space-y-2 text-sm">
                        <div><strong>{'التاريخ: '}</strong><span dir="ltr">{printing.issued_on}</span></div>
                        <div><strong>{'الاسم: '}</strong>{printing.customer_name}</div>
                    </div>

                    <table className="mt-5 w-full border-collapse text-sm">
                        <thead>
                            <tr className="bg-slate-100">
                                <th className={sheetCell}>{'العدد'}</th>
                                <th className={sheetCell}>{'اسم المنتج'}</th>
                                <th className={sheetCell}>{'الوحدة'}</th>
                                <th className={sheetCell}>{'السعر'}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {printing.lines.map((line, index) => (
                                <tr key={index}>
                                    <td className={sheetCell} dir="ltr">{formatQuantity(line.quantity)}</td>
                                    <td className={sheetCell + ' text-start'}>{line.product_name}</td>
                                    <td className={sheetCell}>{line.unit}</td>
                                    <td className={sheetCell} dir="ltr">{formatMoney(line.unit_price)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    <div className="mt-4 border-2 border-slate-700 px-4 py-3 text-sm">
                        <div className="font-bold">{'المجموع: '}<span dir="ltr">{formatMoney(printing.total)}</span></div>
                        <div className="mt-1">{'المجموع بالحرف: ' + amountInArabicWords(Number(printing.total))}</div>
                    </div>

                    {printing.notes && <p className="mt-4 text-sm"><strong>{'ملاحظات: '}</strong>{printing.notes}</p>}
                </PrintSheet>
            )}
        </AppShell>
    );
}
