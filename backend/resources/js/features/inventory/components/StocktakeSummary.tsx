import { formatAmount } from '@/pages/Reports/periods';
import { stocktakeBalances } from '@/lib/stocktake-position';
import type { ReactNode } from 'react';
import { ArrowRight, Blocks, Building2, ChevronRight, ClipboardList, Landmark, Scale, Wallet } from 'lucide-react';

type Named = { id: number; name: string; amount: number };
type Account = { code: string; name: string; amount: number };
export type Position = {
    as_of: string; cash: number | null; cash_without_other?: number | null; stock_value: number;
    stock_source: 'inventory' | 'ledger'; current_balances_date: string;
    customers: { total: number; count: number; top: Named[] }; suppliers: { total: number; count: number; top: Named[] };
    staff: { due_total: number; debt_total: number; count: number; rows: Array<{ id: number; name: string; job_title: string | null; due: number; debt: number }> };
    obligations: { total: number; count: number; rows: Array<{ id: number; name: string; authority: string; due_date: string | null; amount: number }> };
    assets: Account[]; assets_total: number; liabilities: Account[]; liabilities_total: number; equity: Account[]; equity_total: number;
};

type Destination = 'stock' | 'accounts' | 'customers' | 'suppliers' | 'staff' | 'obligations';
type Balance = { label: string; value: number | null; tab?: Destination; count?: number };

type Props = {
    position: Position;
    review: ReactNode;
    currency: string;
    warehouse: string;
    counted: number;
    total: number;
    withDifference: number;
    differenceValue: number;
    text: (arabic: string, english: string) => string;
    onOpen: (tab: Destination) => void;
};

const panel = 'min-w-0 break-inside-avoid rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-sm print:shadow-none';
const interactive = 'cursor-pointer transition-colors hover:bg-[var(--ac-accent-soft)] focus-visible:outline-2 focus-visible:outline-[var(--ac-accent)]';

export function StocktakeSummary({ position, review, currency, warehouse, counted, total, withDifference, differenceValue, text, onOpen }: Props) {
    const progress = total ? Math.floor(counted * 100 / total) : 0;
    const balances = stocktakeBalances(position);
    const accounts = [
        { label: text('إجمالي الأصول', 'Total assets'), value: position.assets_total, icon: Building2, color: 'text-[var(--ac-accent)]' },
        { label: text('إجمالي الالتزامات', 'Total liabilities'), value: position.liabilities_total, icon: Landmark, color: 'text-[var(--ac-warning)]' },
        { label: text('حقوق الملكية', 'Equity'), value: position.equity_total, icon: Scale, color: 'text-[var(--ac-success)]' },
    ];
    const groups: { title: string; icon: typeof Wallet; rows: Balance[] }[] = [
        {
            title: text('التسويات والمخزون', 'Settlements and stock') + ' · ' + position.as_of, icon: Wallet,
            rows: [
                { label: text('رصيد التسويات المسجّلة (ليس النقد)', 'Recorded settlements (not cash)'), value: position.cash },
                ...(position.cash_without_other != null ? [{ label: text('التسويات بدون أخرى (مقارنة فقط)', 'Settlements excluding Other (comparison only)'), value: position.cash_without_other }] : []),
                position.stock_source === 'ledger'
                    ? { label: text('المخزون حسب الأستاذ', 'Ledger inventory'), value: position.stock_value, tab: 'accounts' }
                    : { label: text('المخزون بالتكلفة', 'Inventory at cost'), value: position.stock_value, tab: 'stock' },
            ],
        },
        {
            title: text('الموظفون والالتزامات الحكومية', 'Staff, taxes and fees') + ' · ' + position.current_balances_date, icon: Blocks,
            rows: [
                { label: text('مستحقات الموظفين', 'Unpaid wages'), value: position.staff.due_total, tab: 'staff' },
                { label: text('سلف على الموظفين', 'Staff advances'), value: position.staff.debt_total, tab: 'staff' },
                { label: text('ضرائب ورسوم مستحقة', 'Taxes and fees due'), value: position.obligations.total, count: position.obligations.count, tab: 'obligations' },
            ],
        },
    ];

    const money = (value: number | null) => (
        <span dir="ltr" className={'min-w-0 font-bold tabular-nums [overflow-wrap:anywhere] ' + (value !== null && value < 0 ? 'text-red-700 dark:text-red-300' : '')}>
            {value === null ? '—' : <>{formatAmount(value)} <span className="text-xs font-medium text-[var(--ac-text-muted)]">{currency}</span></>}
        </span>
    );
    const chevron = <ChevronRight size={15} className="shrink-0 text-[var(--ac-text-muted)] rtl:rotate-180 print:hidden" aria-hidden />;

    return (
        <section className="space-y-4 text-[var(--ac-text)]">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-bold">{text('المركز المالي حسب دفتر الأستاذ', 'Ledger financial position')} <span className="text-xs font-normal text-[var(--ac-text-muted)]">{text('حتى', 'as of')} <bdi dir="ltr">{position.as_of}</bdi></span></h2>
                <button type="button" onClick={() => onOpen('accounts')} className="flex items-center gap-2 text-xs font-semibold text-[var(--ac-accent)] hover:underline print:hidden">
                    {text('تفاصيل الحسابات', 'Account details')} <ArrowRight size={15} className="rtl:rotate-180" />
                </button>
            </div>
            <div className="grid gap-3 sm:grid-cols-3 print:grid-cols-3">
                {accounts.map(({ label, value, icon: Icon, color }) => (
                    <button type="button" key={label} onClick={() => onOpen('accounts')} className={panel + ' ' + interactive + ' flex flex-wrap items-center gap-3 p-4 text-start sm:flex-col sm:items-start xl:flex-row xl:items-center'}>
                        <span className={'grid size-10 place-items-center rounded-xl bg-current/10 ' + (value < 0 ? 'text-[var(--ac-danger)]' : color)}><Icon size={21} /></span>
                        <span className="min-w-0 flex-1">
                            <span className="block text-sm font-medium text-[var(--ac-text-muted)]">{label}</span>
                            <span className="mt-1 block text-xl lg:text-2xl">{money(value)}</span>
                        </span>
                    </button>
                ))}
            </div>
            <p className="text-sm text-[var(--ac-text-muted)]">
                {text('حقوق الملكية هي رصيد أصحاب المصنع في الدفاتر حتى هذا التاريخ. ربح الفترة يظهر في قائمة الدخل.', 'Equity shows the owners’ book balance to date. Period profit appears on the income statement.')}
            </p>
            <section className={panel + ' p-4 text-sm'}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h3 className="font-bold">{text('الفرق بين ذمم العملاء والموردين فقط', 'Trade balances only')} · <bdi>{position.as_of}</bdi></h3>
                    <span>{balances.netTrade < 0 ? text('علينا أكثر بمقدار', 'We owe more by') : balances.netTrade > 0 ? text('لنا أكثر بمقدار', 'We are owed more by') : text('الذمم متساوية', 'Equal balances')} {money(Math.abs(balances.netTrade))}</span>
                </div>
                <div className="mt-3 overflow-x-auto">
                    <table className="w-full whitespace-nowrap text-start text-sm [&_td]:p-2 [&_th]:p-2 [&_th]:text-start">
                        <thead className="bg-[var(--ac-surface-soft)] text-xs">
                            <tr><th>{text('البند', 'Balance')}</th><th>{text('سجل الأطراف', 'Party records')}</th><th>{text('دفتر الأستاذ', 'Ledger')}</th><th>{text('الأستاذ ناقص السجل', 'Ledger less records')}</th></tr>
                        </thead>
                        <tbody>
                            {([
                                ['customers', text('لنا عند العملاء', 'Receivables'), position.customers.total, balances.ledgerCustomers, balances.customerDifference],
                                ['suppliers', text('علينا للموردين', 'Payables'), position.suppliers.total, balances.ledgerSuppliers, balances.supplierDifference],
                            ] as const).map(([tab, title, amount, ledger, difference]) => <tr key={tab} className="border-b border-[var(--ac-line)]">
                                <th><button type="button" onClick={() => onOpen(tab)} className="text-[var(--ac-accent)] hover:underline">{title}</button></th>
                                <td>{money(amount)}</td><td>{money(ledger)}</td><td className={difference ? 'bg-amber-500/10' : ''}>{money(difference)}</td>
                            </tr>)}
                        </tbody>
                    </table>
                </div>
                {(balances.customerDifference !== 0 || balances.supplierDifference !== 0) && <p className="mt-3 text-xs leading-6">
                    {text('يوجد فرق بين السجلين. راجع مطابقة الذمم قبل اعتماد الأرصدة. لا تجمع العمودين.', 'The records differ. Review reconciliation before relying on balances. Do not add the columns.')}
                </p>}
                {balances.ledgerStock < 0 && <button type="button" onClick={() => onOpen('accounts')} className="mt-3 block w-full rounded-xl bg-amber-500/10 p-3 text-start leading-6">
                    <strong>{text('رصيد حساب المخزون 1200 سالب', 'Negative inventory account 1200')} · {money(balances.ledgerStock)}</strong>
                    <span className="block">{text('راجع الرصيد الافتتاحي وقيود الشراء والإنتاج والبيع. هذا رصيد دفتري ولا يحدّد الكمية الموجودة فعليًا.', 'Check opening stock, purchases, production and sales entries. This balance does not measure physical quantities.')}</span>
                </button>}
            </section>
            {review}
            <div className="grid gap-3 lg:grid-cols-2 print:grid-cols-2">
                {groups.map(({ title, icon: Icon, rows }) => (
                    <section key={title} className={panel + ' overflow-hidden'}>
                        <h3 className="flex items-center gap-2 bg-[var(--ac-surface-soft)] px-4 py-3 text-sm font-bold">
                            <Icon size={17} className="text-[var(--ac-accent)]" />{title}
                        </h3>
                        {rows.map(({ label, value, tab, count }) => {
                            const style = 'flex w-full flex-wrap items-center justify-between gap-2 border-t border-[var(--ac-line)] px-4 py-3 text-start text-sm';
                            const content = <>
                                <span>{label}{count !== undefined && <span className="ms-2 rounded-full bg-[var(--ac-accent-soft)] px-2 py-0.5 text-xs">{count}</span>}</span>
                                <span className="flex min-w-0 items-center gap-2">{money(value)}{tab && chevron}</span>
                            </>;
                            return tab
                                ? <button key={label} type="button" onClick={() => onOpen(tab)} className={style + ' ' + interactive}>{content}</button>
                                : <div key={label} className={style + ' pe-[39px] print:pe-4'}>{content}</div>;
                        })}
                    </section>
                ))}
            </div>
            <section className={panel + ' grid items-center gap-5 p-5 lg:grid-cols-[1.5fr_1fr_auto]'}>
                <div>
                    <h3 className="flex flex-wrap items-center gap-2 text-sm font-bold"><ClipboardList size={18} className="text-[var(--ac-accent)]" />{text('عدّ المخزون الحالي', 'Current stock count')} <bdi>{position.current_balances_date}</bdi> <span className="text-xs font-normal text-[var(--ac-text-muted)]">{warehouse}</span></h3>
                    <div className="mb-2 mt-3 flex justify-between text-xs font-semibold">
                        <span>{counted} {text('من', 'of')} {total} {text('بند', 'items counted')}</span>
                        <bdi dir="ltr">{progress}%</bdi>
                    </div>
                    <div role="progressbar" aria-label={text('نسبة الجرد', 'Count progress')} aria-valuenow={progress} className="h-2 overflow-hidden rounded-full bg-[var(--ac-line)]">
                        <div className="h-full rounded-full bg-[var(--ac-accent)]" style={{ width: progress + '%' }} />
                    </div>
                </div>
                <div className="text-sm">
                    <div className="flex flex-wrap justify-between gap-2">{text('صافي فرق الجرد', 'Net difference')} {money(counted ? differenceValue : null)}</div>
                    <p className="mt-2 text-xs text-[var(--ac-text-muted)]">{!total ? text('لا توجد بنود للجرد', 'No stock items') : counted ? text('بنود فيها فروقات', 'Items with differences') + ' · ' + withDifference : text('يظهر الفرق بعد إدخال أول كمية.', 'Enter a quantity to see the difference.')}</p>
                </div>
                <button type="button" onClick={() => onOpen('stock')} className="flex items-center justify-center gap-2 rounded-xl bg-[var(--ac-accent)] px-5 py-3 text-sm font-bold text-white hover:brightness-90 print:hidden">
                    {!total || counted === total ? text('عرض المخزون', 'View stock') : counted ? text('متابعة الجرد', 'Continue count') : text('بدء الجرد', 'Start count')}
                    <ArrowRight size={16} className="rtl:rotate-180" />
                </button>
            </section>
            <p className="text-xs leading-5 text-[var(--ac-text-muted)]">{text('الأرصدة للقراءة فقط. اعتماد الجرد يعدّل كميات المخزون للبنود المعدودة فقط.', 'Balances are read-only. Approval adjusts stock quantities only for counted items.')}</p>
        </section>
    );
}
