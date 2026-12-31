import { createPortal } from 'react-dom';
import { buildPayrollStatement, payrollRequestId } from '@/lib/payroll-statement';
import { DataPagination } from '@/components/data/DataPagination';
import { ModalPortal } from '@/components/feedback/ModalPortal';
import { ApiError, apiRequest } from '@/lib/http';
import type { AppPageProps } from '@/types/app';
import { usePage } from '@inertiajs/react';
import {
    Pencil,
    Plus,
    List,
    Printer,
    Trash2,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import './StaffPayrollTable.css';
import { Select } from '@/components/ui/Select';

export type StaffPayrollEmployee = {
    id: number;
    name: string;
    job_title: string | null;
    basis: 'hour' | 'day' | 'month' | 'piece';
    unit: string | null;
    rate: string;
    started_on: string;
};

export type StaffPayrollPayment = {
    id: number;
    occurred_on: string;
    amount: string;
    notes: string | null;
};

export type StaffPayrollRow = {
    period: string;
    basis: 'hour' | 'day' | 'month' | 'piece';
    unit: string | null;
    present: number;
    absent: number;
    attendance_quantity: string;
    attendance_overtime_hours: string;
    work: string;
    overtime: string;
    bonus: string;
    allowances: string;
    gross_earnings: string;
    deductions: string;
    advances: string;
    net_entitlement: string;
    payments: string;
    payment_entries?: StaffPayrollPayment[];
    remaining: string;
    status: 'empty' | 'due' | 'partial' | 'paid' | 'advance' | 'overpaid';
};

type Props = {
    employee?: StaffPayrollEmployee;
    rows: StaffPayrollRow[];
    currency: string;
    ar: boolean;
    loading?: boolean;
    canPay?: boolean;
    onChanged?: () => void;
};

type PaymentCorrection = {
    payment: StaffPayrollPayment;
    action: 'edit' | 'delete';
};

const selectClass =
    'h-10 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs text-[var(--ac-text)] outline-none transition focus:border-[var(--ac-accent)]';

const buttonClass =
    'inline-flex h-10 items-center justify-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3.5 text-xs font-semibold text-[var(--ac-text)] transition hover:border-[var(--ac-line-strong)] hover:bg-[var(--ac-surface-soft)] disabled:cursor-not-allowed disabled:opacity-40';

const inputClass =
    'mt-2 w-full rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] px-3 py-2.5 text-sm outline-none focus:border-[var(--ac-accent)]';

/**
 * Whole amounts show without decimals; an amount with a fraction shows it (up to two places), so a difference of a
 * few cents is never hidden behind a rounded number. Less than half a cent is shown as zero, never as "-0".
 */
function money(value: string | number, currency: string): string {
    const amount = Number(value);

    if (! Number.isFinite(amount)) {
        return `${value} ${currency}`;
    }

    const rounded = Math.round(amount * 100) / 100;

    return `${(rounded === 0 ? 0 : rounded).toLocaleString(undefined, { maximumFractionDigits: 2 })} ${currency}`;
}

function today(): string {
    const date = new Date();
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function periodLabel(period: string, ar: boolean): string {
    const [year, month] = period.split('-').map(Number);
    const date = new Date(year, Math.max(0, month - 1), 1);

    return new Intl.DateTimeFormat(ar ? 'ar' : 'en', {
        month: 'long',
        year: 'numeric',
    }).format(date);
}

function quantityLabel(row: StaffPayrollRow, ar: boolean): string {
    const quantity = Number(row.attendance_quantity || 0).toLocaleString(undefined, {
        maximumFractionDigits: 4,
    });

    if (row.basis === 'hour') return `${quantity} ${ar ? 'ساعة' : 'hours'}`;
    if (row.basis === 'day') return `${row.present} ${ar ? 'يوم' : 'days'}`;
    if (row.basis === 'piece') return `${quantity} ${row.unit || (ar ? 'وحدة' : 'units')}`;

    return `${row.present} ${ar ? 'يوم حضور' : 'present days'}`;
}

function hasAttendanceWithoutSalary(row: StaffPayrollRow): boolean {
    return row.basis === 'month' && row.present > 0 && Number(row.work) === 0;
}

function AttendanceSummary({ row, ar }: { row: StaffPayrollRow; ar: boolean }) {
    const recorded = row.present + row.absent > 0;

    return (
        <div className="mt-1 text-[11px] font-normal leading-4 text-[var(--ac-text-muted)]">
            {recorded
                ? (ar ? `حضور ${row.present} · غياب ${row.absent}` : `${row.present} present · ${row.absent} absent`)
                : (ar ? 'لا يوجد سجل دوام' : 'No attendance records')}
            {hasAttendanceWithoutSalary(row) && (
                <div className="mt-1 font-semibold text-amber-800 dark:text-amber-300">
                    {ar ? 'حضور مسجّل والراتب صفر' : 'Attendance recorded with zero base pay'}
                </div>
            )}
        </div>
    );
}

function basisLabel(basis: StaffPayrollEmployee['basis'], ar: boolean): string {
    const labels: Record<StaffPayrollEmployee['basis'], [string, string]> = {
        hour: ['بالساعة', 'Hourly'],
        day: ['باليوم', 'Daily'],
        month: ['شهري', 'Monthly'],
        piece: ['بالقطعة', 'Piece rate'],
    };

    return labels[basis][ar ? 0 : 1];
}

export function StaffPayrollTable({
    employee,
    rows,
    currency,
    ar,
    loading = false,
    canPay = false,
    onChanged,
}: Props) {
    const organizationName =
        usePage<AppPageProps>().props.workspace.activeOrganization?.name
        ?? 'AccoNova';
    const [liveRows, setLiveRows] = useState<StaffPayrollRow[]>(rows);
    const [year, setYear] = useState('all');
    const [showEmpty, setShowEmpty] = useState(false);
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(10);
    const [paymentRow, setPaymentRow] = useState<StaffPayrollRow | null>(null);
    const [paymentCorrection, setPaymentCorrection] = useState<PaymentCorrection | null>(null);
    const [paymentBusy, setPaymentBusy] = useState(false);
    const [paymentError, setPaymentError] = useState('');
    const [newPayment, setNewPayment] = useState<{ requestId: string } | null>(null);
    const [notice, setNotice] = useState('');
    const [sort, setSort] = useState<'desc' | 'asc'>('desc');

    function openNewPayment(): void {
        if (!canPay || !employee || paymentBusy) return;
        setPaymentError('');
        setNotice('');
        setNewPayment({ requestId: payrollRequestId() });
    }

    async function refreshPayroll(): Promise<void> {
        onChanged?.();
        try {
            const refreshed = await apiRequest<{ payroll?: { rows: StaffPayrollRow[] } }>(
                `/api/staff/${employee!.id}/workforce?page=1&per_page=10&sort=desc`,
            );
            if (refreshed.payroll?.rows) setLiveRows(refreshed.payroll.rows);
        } catch {
            setNotice(ar ? 'تم حفظ العملية. تعذر تحديث الكشف؛ أعد تحميل الصفحة لعرض الرصيد الجديد.' : 'Saved. Refresh the page to load the updated balance.');
        }
    }

    async function submitNewPayment(event: FormEvent<HTMLFormElement>): Promise<void> {
        event.preventDefault();
        if (!employee || !newPayment || !canPay || paymentBusy) return;
        const values = Object.fromEntries(new FormData(event.currentTarget));
        setPaymentBusy(true);
        setPaymentError('');
        try {
            await apiRequest(`/api/staff/${employee.id}/entries`, {
                method: 'POST',
                body: JSON.stringify({ ...values, kind: 'payment', request_id: newPayment.requestId }),
            });
            setNewPayment(null);
            setPaymentRow(null);
            setNotice(ar ? 'تمت إضافة الدفعة.' : 'Payment added.');
            await refreshPayroll();
        } catch (failure) {
            setPaymentError(failure instanceof Error ? failure.message : (ar ? 'تعذر إضافة الدفعة.' : 'Failed to add payment.'));
        } finally {
            setPaymentBusy(false);
        }
    }

    useEffect(() => {
        setLiveRows(rows);
    }, [rows]);

    const years = useMemo(
        () =>
            Array.from(new Set(liveRows.map((row) => row.period.slice(0, 4))))
                .sort((a, b) => Number(b) - Number(a)),
        [liveRows],
    );

    const statement = useMemo(() => buildPayrollStatement(liveRows, year, showEmpty), [liveRows, year, showEmpty]);
    const filteredRows = useMemo(() => sort === 'asc' ? statement.rows : [...statement.rows].reverse(), [statement, sort]);

    const pageCount = Math.max(1, Math.ceil(filteredRows.length / perPage));
    const visibleRows = filteredRows.slice((page - 1) * perPage, page * perPage);

    useEffect(() => {
        setPage(1);
    }, [year, showEmpty, liveRows, perPage, sort]);

    useEffect(() => {
        if (page > pageCount) setPage(pageCount);
    }, [page, pageCount]);

    const printPeriod = year === 'all'
        ? (ar ? 'كل السنوات' : 'All years')
        : year;

    async function submitPaymentCorrection(event: FormEvent<HTMLFormElement>): Promise<void> {
        event.preventDefault();

        if (!employee || !paymentCorrection || !canPay || paymentBusy) return;

        const values = Object.fromEntries(new FormData(event.currentTarget));
        const payload: Record<string, unknown> = {
            reason: values.reason,
        };

        if (paymentCorrection.action === 'edit') {
            payload.amount = values.amount;
            payload.notes = values.notes ?? '';
        }

        setPaymentBusy(true);
        setPaymentError('');

        try {
            await apiRequest(
                `/api/staff/${employee.id}/entries/${paymentCorrection.payment.id}`,
                {
                    method: paymentCorrection.action === 'delete' ? 'DELETE' : 'PATCH',
                    body: JSON.stringify(payload),
                },
            );

            setPaymentCorrection(null);
            setPaymentRow(null);
            setNotice(ar ? 'تم تحديث الدفعة وكشف الحساب.' : 'Payment and statement updated.');
            await refreshPayroll();
        } catch (failure) {
            const fieldLabels: Record<string, string> = {
                reason: ar ? 'سبب التصحيح' : 'Correction reason',
                amount: ar ? 'المبلغ' : 'Amount',
                notes: ar ? 'ملاحظة' : 'Note',
            };
            const fieldMessages = failure instanceof ApiError
                ? Object.entries(failure.errors).map(([field, messages]) => (fieldLabels[field] ?? field) + ': ' + (messages[0] ?? ''))
                : [];

            setPaymentError(
                fieldMessages.length > 0
                    ? fieldMessages.join(' — ')
                    : failure instanceof ApiError && failure.status === 422
                        ? (ar ? 'لا يمكن تعديل هذا النوع من الحركات من هنا (راتب حضور تلقائي أو بيانات الراتب). عدّله من الحضور أو من زيادة/تعديل الراتب.' : 'This kind of entry cannot be edited here (automatic attendance salary or salary terms).')
                        : failure instanceof Error
                            ? failure.message
                            : (ar ? 'تعذر تصحيح الدفعة.' : 'Failed to correct payment.'),
            );
        } finally {
            setPaymentBusy(false);
        }
    }

    return (
        <>
            <section className="ac-payroll-table overflow-hidden rounded-[22px] border border-[var(--ac-line)] bg-[var(--ac-surface)]">
                <div className="border-b border-[var(--ac-line)] p-4 sm:p-5">
                    <div className="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                        <div>
                            <h3 className="text-base font-semibold">
                                {ar ? 'كشف حساب الموظف' : 'Employee account statement'}
                            </h3>
                            <p className="mt-1.5 max-w-3xl text-xs leading-5 text-[var(--ac-text-muted)]">
                                {ar
                                    ? 'رصيد مُدوّر، مستحقات، ودفعات لكل شهر. افتح التفاصيل لعرض عناصر الراتب وإدارة كل دفعة.'
                                    : 'Opening balance, earnings and payments by month. Open details to view salary components and manage each payment.'}
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {canPay && <button type="button" className={`${buttonClass} !bg-[var(--ac-accent-solid)] !text-[var(--ac-accent-solid-text)]`} disabled={!employee || loading || paymentBusy} onClick={openNewPayment}>
                                <Plus size={14} />{ar ? 'إضافة دفعة' : 'Add payment'}
                            </button>}
                            <label className="flex items-center gap-2 text-xs font-semibold">
                                <span>{ar ? 'السنة' : 'Year'}</span>
                                <Select value={year} onChange={(event) => setYear(event.target.value)} className={selectClass}>
                                    <option value="all">{ar ? 'كل السنوات' : 'All years'}</option>
                                    {years.map((item) => <option key={item} value={item}>{item}</option>)}
                                </Select>
                            </label>

                            <Select value={sort} onChange={(event) => setSort(event.target.value as 'desc' | 'asc')} className={selectClass} aria-label={ar ? 'ترتيب الأشهر' : 'Month order'}>
                                <option value="desc">{ar ? 'الأحدث أولًا' : 'Newest first'}</option>
                                <option value="asc">{ar ? 'الأقدم أولًا' : 'Oldest first'}</option>
                            </Select>

                            <label className="flex h-10 cursor-pointer items-center gap-2 rounded-[12px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-xs font-semibold">
                                <input type="checkbox" checked={showEmpty} onChange={(event) => setShowEmpty(event.target.checked)} />
                                {ar ? 'إظهار الأشهر بدون حركة' : 'Show empty months'}
                            </label>

                            <button
                                type="button"
                                className={buttonClass}
                                disabled={!filteredRows.length || loading}
                                onClick={() => window.print()}
                            >
                                <Printer size={14} />
                                {ar ? 'طباعة كشف الحساب' : 'Print statement'}
                            </button>
                        </div>
                    </div>

                    <div className="mt-4 grid grid-cols-2 gap-2 lg:grid-cols-4">
                        <PayrollMetric label={ar ? 'الرصيد المُدوّر' : 'Opening balance'} value={money(statement.opening, currency)} />
                        <PayrollMetric label={ar ? 'صافي مستحقات الفترة' : 'Period net earnings'} value={money(statement.net, currency)} />
                        <PayrollMetric label={ar ? 'دفعات الفترة' : 'Period payments'} value={money(statement.paid, currency)} />
                        <PayrollMetric label={ar ? 'الرصيد الختامي' : 'Closing balance'} value={money(statement.closing, currency)} accent />
                    </div>
                    <p className="mt-3 text-xs leading-5 text-[var(--ac-text-muted)]">
                        {ar ? 'الرصيد الموجب مستحق للموظف، والسالب مبلغ مقدّم عليه. الرصيد المُدوّر يشمل الفترات السابقة. تُعرض الدفعات في شهر تاريخ دفعها.' : 'A positive balance is owed to the employee; a negative balance is an advance. Opening balances include earlier periods. Payments appear in the month they were paid.'}
                    </p>
                    {notice && <p role="status" className="mt-3 rounded-xl bg-[var(--ac-accent-soft)] p-3 text-xs">{notice}</p>}
                </div>

                {loading ? (
                    <div className="p-10 text-center text-xs text-[var(--ac-text-muted)]">
                        {ar ? 'جاري تحميل الرواتب…' : 'Loading payroll…'}
                    </div>
                ) : (
                    <>
                    <div className="divide-y divide-[var(--ac-line)] sm:hidden">
                        {visibleRows.map((row) => <article key={row.period} className="space-y-3 p-4">
                            <div className="flex items-center justify-between gap-2">
                                <div>
                                    <h4 className="text-sm font-semibold">{periodLabel(row.period, ar)}</h4>
                                    <AttendanceSummary row={row} ar={ar} />
                                </div>
                                <button type="button" className={buttonClass} onClick={() => { setPaymentError(''); setPaymentRow(row); }}><List size={14} />{ar ? 'التفاصيل' : 'Details'}</button>
                            </div>
                            <dl className="grid grid-cols-2 gap-3 text-xs">
                                {[
                                    [ar ? 'رصيد مُدوّر' : 'Opening', row.opening_balance],
                                    [ar ? 'صافي المستحق' : 'Net earnings', row.net_entitlement],
                                    [ar ? 'المدفوع' : 'Paid', row.payments],
                                    [ar ? 'الرصيد التراكمي' : 'Closing balance', row.closing_balance],
                                ].map(([label, value]) => <div key={label}>
                                    <dt className="text-[var(--ac-text-muted)]">{label}</dt>
                                    <dd className="mt-1 font-semibold tabular-nums">{money(value, currency)}</dd>
                                </div>)}
                            </dl>
                        </article>)}
                        {!visibleRows.length && <p className="p-8 text-center text-xs text-[var(--ac-text-muted)]">{ar ? 'لا توجد حركة خلال الفترة المختارة.' : 'No activity in the selected period.'}</p>}
                    </div>
                    <div className="hidden overflow-x-auto sm:block">
                        <table className="w-full min-w-[760px] text-start text-xs">
                            <thead className="bg-[var(--ac-surface-soft)] text-[10px] text-[var(--ac-text-muted)]">
                                <tr>
                                    {[ar ? 'الشهر / البيان' : 'Month / description', ar ? 'رصيد مُدوّر' : 'Opening', ar ? 'صافي المستحق' : 'Net earnings', ar ? 'المدفوع' : 'Paid', ar ? 'الرصيد التراكمي' : 'Closing balance', ar ? 'التفاصيل والدفعات' : 'Details & payments'].map((label) => <th key={label} className="px-4 py-3 text-start">{label}</th>)}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-[var(--ac-line)]">
                                {visibleRows.map((row) => (
                                    <tr key={row.period} className="transition hover:bg-[var(--ac-surface-soft)]">
                                        <td className="ac-payroll-period whitespace-nowrap px-4 py-3.5 font-semibold">
                                            <div>{periodLabel(row.period, ar)}</div>
                                            <AttendanceSummary row={row} ar={ar} />
                                        </td>
                                        <MoneyCell value={row.opening_balance} currency={currency} />
                                        <MoneyCell value={row.net_entitlement} currency={currency} strong />
                                        <MoneyCell value={row.payments} currency={currency} positive note={`${row.payment_entries?.length ?? 0} ${ar ? 'دفعة' : 'payments'}`} />
                                        <MoneyCell value={row.closing_balance} currency={currency} strong balance />
                                        <td className="px-4 py-3.5">
                                            <button type="button" className={buttonClass} onClick={() => { setPaymentError(''); setPaymentRow(row); }}>
                                                <List size={14} />{ar ? 'التفاصيل والدفعات' : 'Details & payments'}
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                                {!visibleRows.length && <tr><td colSpan={6} className="p-10 text-center text-[var(--ac-text-muted)]">{ar ? 'لا توجد حركة خلال الفترة المختارة.' : 'No activity in the selected period.'}</td></tr>}
                            </tbody>
                        </table>
                    </div>
                    </>
                )}

                <DataPagination page={page} lastPage={pageCount} perPage={perPage} total={filteredRows.length} loading={loading} onPageChange={setPage} onPerPageChange={(value) => { setPerPage(value); setPage(1); }} />
            </section>

            <PayrollPrintSheet
                organizationName={organizationName}
                employee={employee}
                rows={filteredRows}
                currency={currency}
                period={printPeriod}
                ar={ar}
                statement={statement}
            />

            {paymentRow && (
                <ModalPortal>
                <div className="fixed inset-0 z-[160] flex items-center justify-center bg-black/35 p-4 backdrop-blur-[2px]">
                    <section role="dialog" aria-modal="true" aria-labelledby="payroll-month-title" className="max-h-[88vh] w-full max-w-2xl overflow-y-auto rounded-[24px] bg-[var(--ac-surface)] p-5 shadow-2xl">
                        <div className="flex items-start justify-between gap-4">
                            <div>
                                <h3 id="payroll-month-title" className="text-base font-semibold">{ar ? 'تفاصيل الراتب والدفعات' : 'Salary details & payments'}</h3>
                                <p className="mt-1 text-xs text-[var(--ac-text-muted)]">
                                    {periodLabel(paymentRow.period, ar)} · {money(paymentRow.payments, currency)}
                                </p>
                            </div>
                            <button type="button" aria-label={ar ? 'إغلاق' : 'Close'} onClick={() => setPaymentRow(null)} className="flex size-9 items-center justify-center rounded-xl bg-[var(--ac-surface-soft)]">
                                <X size={16} />
                            </button>
                        </div>

                        <div className="mt-5 grid grid-cols-2 gap-2 sm:grid-cols-3">
                            <PayrollMetric label={ar ? 'الراتب / الشغل' : 'Salary / work'} value={money(paymentRow.work, currency)} />
                            <PayrollMetric label={ar ? 'الإضافي' : 'Overtime'} value={money(paymentRow.overtime, currency)} />
                            <PayrollMetric label={ar ? 'المكافآت' : 'Bonuses'} value={money(paymentRow.bonus, currency)} />
                            <PayrollMetric label={ar ? 'البدلات' : 'Allowances'} value={money(paymentRow.allowances, currency)} />
                            <PayrollMetric label={ar ? 'الخصومات' : 'Deductions'} value={money(paymentRow.deductions, currency)} />
                            <PayrollMetric label={ar ? 'السلف' : 'Advances'} value={money(paymentRow.advances, currency)} />
                            <PayrollMetric label={ar ? 'صافي المستحق' : 'Net earnings'} value={money(paymentRow.net_entitlement, currency)} accent />
                            <PayrollMetric label={ar ? 'المدفوع' : 'Paid'} value={money(paymentRow.payments, currency)} />
                            <PayrollMetric label={ar ? 'فرق الشهر فقط' : 'This month only'} value={money(paymentRow.remaining, currency)} />
                        </div>
                        <p className="mt-3 text-xs text-[var(--ac-text-muted)]">
                            {quantityLabel(paymentRow, ar)} · {ar ? 'غياب' : 'Absent'} {paymentRow.absent}
                            {employee?.started_on && <> · {ar ? 'تاريخ المباشرة' : 'Start date'} <bdi>{employee.started_on}</bdi></>}
                        </p>
                        {hasAttendanceWithoutSalary(paymentRow) && (
                            <p className="mt-2 rounded-xl bg-amber-500/10 p-3 text-xs text-amber-800 dark:text-amber-300">
                                {ar ? 'الحضور مسجّل ومبلغ الراتب صفر. راجع تاريخ المباشرة والأجر والخصومات قبل إضافة دفعة جديدة.' : 'Attendance is recorded but base pay is zero. Check the start date, rate and deductions before adding another payment.'}
                            </p>
                        )}
                        <div className="mt-5 flex items-center justify-between gap-2">
                            <h4 className="text-sm font-semibold">{ar ? 'الدفعات' : 'Payments'}</h4>
                            {canPay && <button type="button" className={buttonClass} disabled={paymentBusy} onClick={openNewPayment}><Plus size={14} />{ar ? 'إضافة دفعة' : 'Add payment'}</button>}
                        </div>

                        {paymentError && <p className="mt-4 rounded-xl bg-red-50 p-3 text-xs text-red-700">{paymentError}</p>}

                        <div className="mt-5 space-y-2">
                            {(paymentRow.payment_entries ?? []).map((payment) => (
                                <div key={payment.id} className="flex flex-col gap-3 rounded-[16px] border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] p-4 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <strong className="text-sm tabular-nums">{money(payment.amount, currency)}</strong>
                                        <p className="mt-1 text-[10px] text-[var(--ac-text-muted)]">{payment.occurred_on}</p>
                                        {payment.notes && <p className="mt-1 text-xs text-[var(--ac-text-soft)]">{payment.notes}</p>}
                                    </div>
                                    {canPay && <div className="flex gap-2">
                                        <button type="button" className={buttonClass} onClick={() => { setPaymentError(''); setPaymentCorrection({ payment, action: 'edit' }); }}>
                                            <Pencil size={13} />
                                            {ar ? 'تعديل' : 'Edit'}
                                        </button>
                                        <button
                                            type="button"
                                            className="inline-flex h-10 items-center justify-center gap-2 rounded-[12px] border border-red-200 px-3 text-xs font-semibold text-red-700 hover:bg-red-50"
                                            onClick={() => { setPaymentError(''); setPaymentCorrection({ payment, action: 'delete' }); }}
                                        >
                                            <Trash2 size={13} />
                                            {ar ? 'حذف' : 'Delete'}
                                        </button>
                                    </div>}
                                </div>
                            ))}

                            {!paymentRow.payment_entries?.length && (
                                <p className="rounded-xl border border-dashed border-[var(--ac-line)] p-6 text-center text-xs text-[var(--ac-text-muted)]">
                                    {ar ? 'لا توجد دفعات فردية لهذا الشهر.' : 'No individual payments for this month.'}
                                </p>
                            )}
                        </div>
                    </section>
                </div>
                </ModalPortal>
            )}

            {newPayment && canPay && (
                <ModalPortal>
                    <div className="fixed inset-0 z-[170] flex items-center justify-center bg-black/40 p-4 backdrop-blur-[2px]">
                        <form role="dialog" aria-modal="true" aria-labelledby="payroll-add-title" onSubmit={(event) => void submitNewPayment(event)} className="max-h-[88vh] w-full max-w-md overflow-y-auto rounded-[24px] bg-[var(--ac-surface)] p-6 shadow-2xl">
                            <fieldset disabled={paymentBusy} className="space-y-4">
                                <div className="flex items-center justify-between gap-3">
                                    <h3 id="payroll-add-title" className="text-base font-semibold">{ar ? 'إضافة دفعة' : 'Add payment'} · {employee?.name}</h3>
                                    <button type="button" aria-label={ar ? 'إغلاق' : 'Close'} onClick={() => setNewPayment(null)}><X size={16} /></button>
                                </div>
                                <p className="text-xs leading-5 text-[var(--ac-text-muted)]">{ar ? 'أدخل تاريخ الدفع الفعلي. تُخصم الدفعة من رصيد الموظف وتظهر ضمن شهر هذا التاريخ.' : 'Enter the actual payment date. The payment reduces the employee balance and appears in that month.'}</p>
                                <label className="block text-xs font-semibold">{ar ? 'تاريخ الدفع' : 'Payment date'}
                                    <input required type="date" name="occurred_on" defaultValue={today()} max={today()} className={inputClass} />
                                </label>
                                <label className="block text-xs font-semibold">{ar ? 'المبلغ' : 'Amount'} ({currency})
                                    <input required type="number" name="amount" min="0.0001" max="999999999" step="0.0001" className={inputClass} />
                                </label>
                                <label className="block text-xs font-semibold">{ar ? 'ملاحظة' : 'Note'}
                                    <textarea name="notes" maxLength={2000} rows={2} className={`${inputClass} resize-none`} />
                                </label>
                                {paymentError && <p role="alert" className="rounded-xl bg-red-50 p-3 text-xs text-red-700">{paymentError}</p>}
                                <div className="flex justify-end gap-2">
                                    <button type="button" className={buttonClass} onClick={() => setNewPayment(null)}>{ar ? 'إلغاء' : 'Cancel'}</button>
                                    <button className="rounded-[12px] bg-[var(--ac-accent-solid)] px-4 py-2.5 text-sm font-semibold text-[var(--ac-accent-solid-text)] disabled:opacity-50">{paymentBusy ? (ar ? 'جارٍ الحفظ…' : 'Saving…') : (ar ? 'حفظ الدفعة' : 'Save payment')}</button>
                                </div>
                            </fieldset>
                        </form>
                    </div>
                </ModalPortal>
            )}

            {paymentCorrection && canPay && (
                <ModalPortal>
                <div className="fixed inset-0 z-[170] flex items-center justify-center bg-black/40 p-4 backdrop-blur-[2px]">
                    <form role="dialog" aria-modal="true" aria-label={ar ? 'تصحيح دفعة' : 'Correct payment'} onSubmit={(event) => void submitPaymentCorrection(event)} className="max-h-[88vh] overflow-y-auto w-full max-w-md rounded-[24px] bg-[var(--ac-surface)] p-6 shadow-2xl">
                        <div className="flex items-center justify-between gap-4">
                            <div>
                                <h3 className="text-base font-semibold">
                                    {paymentCorrection.action === 'edit'
                                        ? (ar ? 'تعديل الدفعة' : 'Edit payment')
                                        : (ar ? 'حذف الدفعة' : 'Delete payment')}
                                </h3>
                                <p className="mt-1 text-xs text-[var(--ac-text-muted)]">
                                    {paymentCorrection.payment.occurred_on}
                                </p>
                            </div>
                            <button type="button" aria-label={ar ? 'إغلاق' : 'Close'} disabled={paymentBusy} onClick={() => setPaymentCorrection(null)}><X size={16} /></button>
                        </div>

                        {paymentCorrection.action === 'delete' && <p className="mt-4 text-sm leading-6">{ar ? `سيتم حذف دفعة ${money(paymentCorrection.payment.amount, currency)} وإعادة احتساب الرصيد. أدخل سبب الحذف للتأكيد.` : `Delete the payment of ${money(paymentCorrection.payment.amount, currency)} and recalculate the balance. Enter a reason to confirm.`}</p>}
                        {paymentCorrection.action === 'edit' && (
                            <div className="mt-5 space-y-3">
                                <label className="block text-xs font-semibold">
                                    {ar ? 'المبلغ' : 'Amount'} ({currency})
                                    <input
                                        required
                                        type="number"
                                        min="0.0001"
                                        max="999999999"
                                        step="0.0001"
                                        name="amount"
                                        defaultValue={paymentCorrection.payment.amount}
                                        className={inputClass}
                                    />
                                </label>
                                <label className="block text-xs font-semibold">
                                    {ar ? 'ملاحظة' : 'Note'}
                                    <textarea name="notes" maxLength={2000} rows={2} defaultValue={paymentCorrection.payment.notes ?? ''} className={`${inputClass} resize-none`} />
                                </label>
                            </div>
                        )}

                        <label className="mt-4 block text-xs font-semibold">
                            {ar ? 'سبب التصحيح' : 'Correction reason'}
                            <textarea required minLength={3} maxLength={1000} name="reason" rows={3} className={`${inputClass} resize-none`} />
                        </label>

                        {paymentError && <p className="mt-3 rounded-xl bg-red-50 p-3 text-xs text-red-700">{paymentError}</p>}

                        <div className="mt-5 flex justify-end gap-2">
                            <button type="button" className={buttonClass} disabled={paymentBusy} onClick={() => setPaymentCorrection(null)}>
                                {ar ? 'إلغاء' : 'Cancel'}
                            </button>
                            <button
                                disabled={paymentBusy}
                                className={paymentCorrection.action === 'delete'
                                    ? 'rounded-[12px] bg-red-700 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50'
                                    : 'rounded-[12px] bg-[var(--ac-accent-solid)] px-4 py-2.5 text-sm font-semibold text-[var(--ac-accent-solid-text)] disabled:opacity-50'}
                            >
                                {paymentCorrection.action === 'delete'
                                    ? (ar ? 'حذف الدفعة' : 'Delete payment')
                                    : (ar ? 'حفظ التعديل' : 'Save changes')}
                            </button>
                        </div>
                    </form>
                </div>
                </ModalPortal>
            )}
        </>
    );
}

function PayrollPrintSheet({
    organizationName,
    employee,
    rows,
    currency,
    period,
    ar,
    statement,
}: {
    organizationName: string;
    employee?: StaffPayrollEmployee;
    rows: (StaffPayrollRow & { opening_balance: number; closing_balance: number })[];
    currency: string;
    period: string;
    ar: boolean;
    statement: { opening: number; net: number; paid: number; closing: number };
}) {
    const generatedAt = new Intl.DateTimeFormat(ar ? 'ar' : 'en', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date());

    return (
        createPortal(
        <section className="ac-payroll-print-sheet" dir={ar ? 'rtl' : 'ltr'}>
            <header className="ac-print-header">
                <div>
                    <div className="ac-print-company">{organizationName}</div>
                    <h1>{ar ? 'كشف حساب الموظف' : 'Employee account statement'}</h1>
                    <p>{ar ? `الفترة: ${period}` : `Period: ${period}`}</p>
                </div>
                <div className="ac-print-meta">
                    <strong>AccoNova</strong>
                    <span>{ar ? 'تاريخ الطباعة' : 'Printed'}: {generatedAt}</span>
                    <span>{ar ? 'العملة' : 'Currency'}: {currency}</span>
                </div>
            </header>

            <div className="ac-print-employee">
                <div><span>{ar ? 'الموظف' : 'Employee'}</span><strong>{employee?.name ?? '—'}</strong></div>
                <div><span>{ar ? 'الوظيفة' : 'Job title'}</span><strong>{employee?.job_title ?? '—'}</strong></div>
                <div><span>{ar ? 'رقم الموظف' : 'Employee ID'}</span><strong>{employee?.id ?? '—'}</strong></div>
                <div><span>{ar ? 'أساس الأجر' : 'Pay basis'}</span><strong>{employee ? basisLabel(employee.basis, ar) : '—'}</strong></div>
                <div><span>{ar ? 'الأجر الحالي' : 'Current rate'}</span><strong>{employee ? money(employee.rate, currency) : '—'}</strong></div>
                <div><span>{ar ? 'تاريخ البدء' : 'Start date'}</span><strong>{employee?.started_on ?? '—'}</strong></div>
            </div>

            <div className="ac-print-totals">
                <div><span>{ar ? 'الرصيد المُدوّر' : 'Opening balance'}</span><strong>{money(statement.opening, currency)}</strong></div>
                <div><span>{ar ? 'صافي المستحق' : 'Net earnings'}</span><strong>{money(statement.net, currency)}</strong></div>
                <div><span>{ar ? 'المدفوع' : 'Paid'}</span><strong>{money(statement.paid, currency)}</strong></div>
                <div><span>{ar ? 'الرصيد الختامي' : 'Closing balance'}</span><strong>{money(statement.closing, currency)}</strong></div>
            </div>
            <p>{ar ? 'الرصيد الموجب مستحق للموظف، والسالب مبلغ مقدّم عليه. صافي المستحق بعد الخصومات والسلف.' : 'Positive balances are owed to the employee; negative balances are advances. Net earnings are after deductions and advances.'}</p>
            <table>
                <thead><tr>
                    {[ar ? 'الشهر / البيان' : 'Month / description', ar ? 'رصيد مُدوّر' : 'Opening', ar ? 'صافي المستحق' : 'Net earnings', ar ? 'المدفوع' : 'Paid', ar ? 'الرصيد التراكمي' : 'Closing'].map((label) => <th key={label}>{label}</th>)}
                </tr></thead>
                {rows.map((row) => (
                    <tbody key={row.period}>
                        <tr>
                            <td><strong>{periodLabel(row.period, ar)}</strong></td>
                            <td>{money(row.opening_balance, currency)}</td>
                            <td>{money(row.net_entitlement, currency)}</td>
                            <td>{money(row.payments, currency)}</td>
                            <td>{money(row.closing_balance, currency)}</td>
                        </tr>
                        {(row.payment_entries ?? []).map((payment) => <tr key={payment.id}>
                            <td colSpan={3} className="ac-print-payment-note">{ar ? 'دفعة' : 'Payment'} #{payment.id} · {payment.occurred_on}{payment.notes ? ` · ${payment.notes}` : ''}</td>
                            <td>{money(payment.amount, currency)}</td><td>—</td>
                        </tr>)}
                    </tbody>
                ))}
            </table>

            <footer className="ac-print-footer">
                <div>
                    <span>{ar ? 'توقيع المسؤول' : 'Authorized signature'}</span>
                    <strong>________________________</strong>
                </div>
                <div>
                    <span>{ar ? 'توقيع الموظف' : 'Employee signature'}</span>
                    <strong>________________________</strong>
                </div>
            </footer>
        </section>,
            document.body,
        )
    );
}

function PayrollMetric({
    label,
    value,
    accent = false,
    danger = false,
}: {
    label: string;
    value: string;
    accent?: boolean;
    danger?: boolean;
}) {
    return (
        <div
            className={[
                'rounded-[14px] border px-3.5 py-3',
                accent
                    ? 'border-transparent bg-[var(--ac-accent-soft)]'
                    : danger
                      ? 'border-red-100 bg-red-50/60'
                      : 'border-[var(--ac-line)] bg-[var(--ac-surface-soft)]',
            ].join(' ')}
        >
            <span className="block text-[9px] text-[var(--ac-text-muted)]">{label}</span>
            <strong className={`mt-1 block text-sm tabular-nums ${danger ? 'text-red-700' : ''}`}>{value}</strong>
        </div>
    );
}

function MoneyCell({
    value,
    currency,
    negative = false,
    positive = false,
    strong = false,
    balance = false,
    note,
}: {
    value: string | number;
    currency: string;
    negative?: boolean;
    positive?: boolean;
    strong?: boolean;
    balance?: boolean;
    note?: string;
}) {
    const numeric = Number(value || 0);
    const className = balance
        ? numeric > 0
            ? 'text-[var(--ac-warning)]'
            : numeric < 0
              ? 'text-[var(--ac-info)]'
              : 'text-[var(--ac-success)]'
        : negative && numeric > 0
          ? 'text-red-700'
          : positive && numeric > 0
            ? 'text-[var(--ac-success)]'
            : '';

    return (
        <td className={`whitespace-nowrap px-4 py-3.5 tabular-nums ${strong ? 'font-semibold' : ''} ${className}`}>
            <div>{money(value, currency)}</div>
            {note && <div className="mt-1 text-[9px] font-normal text-[var(--ac-text-muted)]">{note}</div>}
        </td>
    );
}
