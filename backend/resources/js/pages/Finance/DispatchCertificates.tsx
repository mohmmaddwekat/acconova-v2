import { AppShell } from '@/layouts/AppShell';
import { apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head, usePage } from '@inertiajs/react';
import { Pencil, Plus, Printer, Save, Trash2, X } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { AppPageProps } from '@/types/app';
import { FPanel, FinanceHeader, apiErrorText, financeButton, financeInput, financePrimary } from './shared';
import { InvoicePicker } from './InvoicePicker';
import { PrintSheet, formatQuantity, sheetCell } from './printDocuments';

type Line = { product_name: string; quantity: string; unit: string; sold: string; returned: string };

type Certificate = {
    id: number;
    number: string;
    financial_document_id: number | null;
    customer_name: string;
    owner_name: string | null;
    operator_number: string | null;
    issued_on: string;
    issued_time: string | null;
    vehicle_number: string | null;
    lines: Array<{ product_name: string; quantity: number; unit: string; sold: number | null; returned: number | null }>;
    notes: string | null;
};

type InvoiceDetail = { party: { name: string } | null; lines: Array<{ description: string; quantity: string | number; unit: string | null }> };

type Form = {
    id: number | null;
    financialDocumentId: number | null;
    customer: string;
    owner: string;
    operator: string;
    date: string;
    time: string;
    vehicle: string;
    notes: string;
    lines: Line[];
};

const emptyLine = (): Line => ({ product_name: '', quantity: '', unit: '', sold: '', returned: '' });

const nowTime = (): string => new Date().toTimeString().slice(0, 5);

const units = ['كيس', 'جالون', 'علبة', 'قطعة', 'كيلو', 'عدد', 'كرتونة', 'شوال'];

export default function DispatchCertificates() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const organization = usePage<AppPageProps>().props.workspace.activeOrganization;
    const companyName = organization?.name ?? '';

    const [certificates, setCertificates] = useState<Certificate[]>([]);
    const [invoiceId, setInvoiceId] = useState(() => new URLSearchParams(window.location.search).get('invoice') ?? '');
    const [form, setForm] = useState<Form | null>(null);
    const operatorSetting = useRef('');
    const [printing, setPrinting] = useState<Certificate | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const load = useCallback(async (): Promise<Certificate[]> => {
        const response = await apiRequest<{ data: Certificate[]; meta?: { operator_number: string | null } }>('/api/finance/dispatch-certificates');

        operatorSetting.current = response.meta?.operator_number ?? '';
        setCertificates(response.data);

        return response.data;
    }, []);

    /** A new form remembers the owner and licence number used last time, so they are typed once. */
    const blankForm = useCallback((list: Certificate[]): Form => ({
        id: null,
        financialDocumentId: null,
        customer: '',
        owner: list[0]?.owner_name ?? '',
        operator: operatorSetting.current || (list[0]?.operator_number ?? ''),
        date: new Date().toISOString().slice(0, 10),
        time: nowTime(),
        vehicle: '',
        notes: '',
        lines: [emptyLine()],
    }), []);

    useEffect(() => {
        void load()
            .then((list) => setForm(blankForm(list)))
            .catch(() => setError(text('تعذّر تحميل الشهادات.', 'The certificates could not be loaded.')));
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [load]);

    useEffect(() => {
        if (invoiceId !== '' && form && form.id === null && form.financialDocumentId === null && form.customer === '') {
            void fillFromInvoice(invoiceId);
        }
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [invoiceId, form === null]);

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
                    lines: detail.lines.map((line) => ({ product_name: line.description, quantity: String(Number(line.quantity)), unit: line.unit ?? '', sold: '', returned: '' })),
                }
                : current));
        } catch (failure) {
            setError(apiErrorText(failure));
        }
    }

    function edit(certificate: Certificate): void {
        setForm({
            id: certificate.id,
            financialDocumentId: certificate.financial_document_id,
            customer: certificate.customer_name,
            owner: certificate.owner_name ?? '',
            operator: certificate.operator_number ?? '',
            date: certificate.issued_on,
            time: certificate.issued_time ?? '',
            vehicle: certificate.vehicle_number ?? '',
            notes: certificate.notes ?? '',
            lines: certificate.lines.map((line) => ({
                product_name: line.product_name,
                quantity: String(line.quantity),
                unit: line.unit,
                sold: line.sold === null ? '' : String(line.sold),
                returned: line.returned === null ? '' : String(line.returned),
            })),
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function printCertificate(certificate: Certificate): void {
        setPrinting(certificate);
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
            issued_time: form.time || null,
            vehicle_number: form.vehicle || null,
            notes: form.notes || null,
            lines: form.lines
                .filter((line) => line.product_name.trim() !== '')
                .map((line) => ({
                    product_name: line.product_name,
                    quantity: Number(line.quantity),
                    unit: line.unit,
                    sold: line.sold === '' ? null : Number(line.sold),
                    returned: line.returned === '' ? null : Number(line.returned),
                })),
        };

        try {
            const response = await apiRequest<{ data: Certificate }>(
                form.id === null ? '/api/finance/dispatch-certificates' : '/api/finance/dispatch-certificates/' + String(form.id),
                {
                    method: form.id === null ? 'POST' : 'PATCH',
                    body: JSON.stringify(form.id === null && form.financialDocumentId ? { ...body, financial_document_id: form.financialDocumentId } : body),
                },
            );

            const list = await load();

            setForm(blankForm(list));
            setInvoiceId('');

            if (printAfter) {
                printCertificate(response.data);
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
            <Head title={text('شهادات الإرسال', 'Dispatch certificates')} />

            <main dir={ar ? 'rtl' : 'ltr'} className="mx-auto w-full max-w-[1100px] space-y-5 px-3 py-5 sm:px-5 print:hidden">
                <FinanceHeader
                    title={text('شهادات الإرسال', 'Dispatch certificates')}
                    subtitle={text('اختر فاتورة بيع لتعبئة البيانات تلقائياً أو اكتبها من الصفر، عدّل ما تريد، ثم احفظ واطبع. تبقى محفوظة وتقدر تعدّلها وتطبعها بأي وقت. لا تؤثر على المخزون ولا الحسابات.', 'Pick a sales invoice to fill in the data or write one from scratch, edit anything, then save and print. Saved certificates can be edited and reprinted at any time. They do not touch stock or the books.')}
                />

                {error && <div role="alert" className="rounded-[12px] border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}

                {form && (
                    <FPanel title={form.id === null ? text('شهادة جديدة', 'New certificate') : text('تعديل الشهادة', 'Edit certificate')}>
                        <div className="space-y-4 p-4">
                            {form.id === null && (
                                <div className="block text-xs font-semibold">
                                    {text('تعبئة من فاتورة بيع (اختياري)', 'Fill from a sales invoice (optional)')}
                                    <div className="mt-1">
                                        <InvoicePicker
                                            ar={ar}
                                            selectedId={invoiceId}
                                            onPick={(id) => {
                                                setInvoiceId(id);
                                                void fillFromInvoice(id);
                                            }}
                                            onClear={() => {
                                                setInvoiceId('');
                                                setForm(blankForm(certificates));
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
                                        {text('رقم المشغل المرخص', 'Licensed operator number')}
                                        <input className={financeInput + ' mt-1'} dir="ltr" value={form.operator} onChange={(event) => patch({ operator: event.target.value })} />
                                    </label>
                                )}
                                <label className="text-xs font-semibold">
                                    {text('التاريخ', 'Date')}
                                    <input type="date" className={financeInput + ' mt-1'} value={form.date} onChange={(event) => patch({ date: event.target.value })} />
                                </label>
                                <label className="text-xs font-semibold">
                                    {text('الساعة', 'Time')}
                                    <input type="time" className={financeInput + ' mt-1'} value={form.time} onChange={(event) => patch({ time: event.target.value })} />
                                </label>
                                <label className="text-xs font-semibold">
                                    {text('المرسل إليه', 'Sent to')}
                                    <input className={financeInput + ' mt-1'} value={form.customer} onChange={(event) => patch({ customer: event.target.value })} />
                                </label>
                                <label className="text-xs font-semibold">
                                    {text('رقم السيارة (اختياري)', 'Vehicle number (optional)')}
                                    <input className={financeInput + ' mt-1'} dir="ltr" value={form.vehicle} onChange={(event) => patch({ vehicle: event.target.value })} />
                                </label>
                            </div>

                            <div className="space-y-2">
                                <div className="hidden grid-cols-[110px_1fr_120px_100px_100px_auto] gap-2 px-1 text-[11px] font-semibold text-[var(--ac-text-muted)] sm:grid">
                                    <span>{text('العدد', 'Quantity')}</span>
                                    <span>{text('اسم المنتج', 'Product')}</span>
                                    <span>{text('الوحدة', 'Unit')}</span>
                                    <span>{text('المباع', 'Sold')}</span>
                                    <span>{text('المرتجع', 'Returned')}</span>
                                    <span />
                                </div>
                                {form.lines.map((line, index) => (
                                    <div key={index} className="grid grid-cols-2 gap-2 sm:grid-cols-[110px_1fr_120px_100px_100px_auto]">
                                        <input className={financeInput} type="number" min="0" step="any" aria-label={text('العدد', 'Quantity')} placeholder={text('العدد', 'Quantity')} value={line.quantity} onChange={(event) => setLine(index, { quantity: event.target.value })} />
                                        <input className={financeInput + ' col-span-2 sm:col-span-1'} aria-label={text('اسم المنتج', 'Product')} placeholder={text('اسم المنتج', 'Product')} value={line.product_name} onChange={(event) => setLine(index, { product_name: event.target.value })} />
                                        <input className={financeInput} list="dispatch-units" aria-label={text('الوحدة', 'Unit')} placeholder={text('الوحدة', 'Unit')} value={line.unit} onChange={(event) => setLine(index, { unit: event.target.value })} />
                                        <input className={financeInput} type="number" min="0" step="any" aria-label={text('المباع', 'Sold')} placeholder={text('المباع', 'Sold')} value={line.sold} onChange={(event) => setLine(index, { sold: event.target.value })} />
                                        <input className={financeInput} type="number" min="0" step="any" aria-label={text('المرتجع', 'Returned')} placeholder={text('المرتجع', 'Returned')} value={line.returned} onChange={(event) => setLine(index, { returned: event.target.value })} />
                                        <button type="button" aria-label={text('حذف السطر', 'Remove line')} className={financeButton} disabled={form.lines.length === 1} onClick={() => patch({ lines: form.lines.filter((_, position) => position !== index) })}>
                                            <Trash2 size={14} />
                                        </button>
                                    </div>
                                ))}
                                <datalist id="dispatch-units">{units.map((unit) => <option key={unit} value={unit} />)}</datalist>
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
                                    <button type="button" className={financeButton} onClick={() => { setForm(blankForm(certificates)); setInvoiceId(''); }}>
                                        <X size={14} />{text('جديد / إلغاء', 'New / cancel')}
                                    </button>
                                )}
                            </div>
                        </div>
                    </FPanel>
                )}

                <FPanel title={text('الشهادات المحفوظة', 'Saved certificates')}>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[620px] text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[var(--ac-text-muted)]">
                                <tr>
                                    <th className="px-3 py-2.5 text-start font-semibold">{text('الرقم', 'Number')}</th>
                                    <th className="px-3 py-2.5 text-start font-semibold">{text('المرسل إليه', 'Sent to')}</th>
                                    <th className="px-3 py-2.5 text-start font-semibold">{text('التاريخ', 'Date')}</th>
                                    <th className="px-3 py-2.5 text-start font-semibold">{text('البنود', 'Lines')}</th>
                                    <th className="px-3 py-2.5" />
                                </tr>
                            </thead>
                            <tbody>
                                {certificates.map((certificate) => (
                                    <tr key={certificate.id} className="border-t border-[var(--ac-line)]">
                                        <td className="px-3 py-2.5 text-start font-semibold" dir="ltr">{certificate.number}</td>
                                        <td className="px-3 py-2.5 text-start">{certificate.customer_name}</td>
                                        <td className="px-3 py-2.5 text-start" dir="ltr">{certificate.issued_on}</td>
                                        <td className="px-3 py-2.5 text-start">{certificate.lines.length}</td>
                                        <td className="px-3 py-2.5 text-end">
                                            <div className="flex justify-end gap-2">
                                                <button type="button" className={financeButton} onClick={() => edit(certificate)}>
                                                    <Pencil size={14} />{text('تعديل', 'Edit')}
                                                </button>
                                                <button type="button" className={financeButton} onClick={() => printCertificate(certificate)}>
                                                    <Printer size={14} />{text('طباعة', 'Print')}
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                                {certificates.length === 0 && (
                                    <tr><td colSpan={5} className="p-8 text-center text-[var(--ac-text-muted)]">{text('لا شهادات بعد.', 'No certificates yet.')}</td></tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </FPanel>
            </main>

            {printing && (
                <PrintSheet className="ac-dispatch-print">
                    <header className="text-center">
                        <div className="text-2xl font-bold">{companyName}</div>
                        {printing.owner_name && <div className="mt-1 text-base">{'لصاحبه: ' + printing.owner_name}</div>}
                    </header>

                    <div className="mt-5 flex items-stretch justify-between gap-4 border-2 border-slate-700 px-4 py-3 text-base font-bold">
                        <span>{'شهادة إرسال - مشغل مرخص رقم: '}<span dir="ltr">{printing.operator_number || operatorSetting.current}</span></span>
                        <span>{'رقم: '}<span dir="ltr">{printing.number}</span></span>
                    </div>

                    <div className="mt-4 grid grid-cols-2 gap-x-8 gap-y-3 text-sm">
                        <div><strong>{'التاريخ: '}</strong><span dir="ltr">{printing.issued_on}</span></div>
                        <div><strong>{'الساعة: '}</strong><span dir="ltr">{printing.issued_time ?? ''}</span></div>
                        <div><strong>{'المرسل إليه: '}</strong>{printing.customer_name}</div>
                        <div><strong>{'رقم السيارة: '}</strong><span dir="ltr">{printing.vehicle_number ?? ''}</span></div>
                    </div>

                    <table className="mt-5 w-full border-collapse text-sm">
                        <thead>
                            <tr className="bg-slate-100">
                                <th className={sheetCell}>{'العدد'}</th>
                                <th className={sheetCell}>{'اسم المنتج'}</th>
                                <th className={sheetCell}>{'الوحدة'}</th>
                                <th className={sheetCell}>{'المباع'}</th>
                                <th className={sheetCell}>{'المرتجع'}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {printing.lines.map((line, index) => (
                                <tr key={index}>
                                    <td className={sheetCell} dir="ltr">{formatQuantity(line.quantity)}</td>
                                    <td className={sheetCell + ' text-start'}>{line.product_name}</td>
                                    <td className={sheetCell}>{line.unit}</td>
                                    <td className={sheetCell} dir="ltr">{formatQuantity(line.sold)}</td>
                                    <td className={sheetCell} dir="ltr">{formatQuantity(line.returned)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>

                    {printing.notes && <p className="mt-4 text-sm"><strong>{'ملاحظات: '}</strong>{printing.notes}</p>}

                    <div className="mt-16 flex justify-between text-sm">
                        <span>{'المُسلِّم: ____________'}</span>
                        <span>{'المُستلِم: ____________'}</span>
                    </div>
                </PrintSheet>
            )}
        </AppShell>
    );
}
