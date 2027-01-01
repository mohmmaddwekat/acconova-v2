import { formatAmount } from '@/pages/Reports/periods';
import type { ReactNode } from 'react';
import { ArrowRight, Blocks, Building2, ChevronRight, ClipboardList, Landmark, Scale, Wallet } from 'lucide-react';

type Named = { id: number; name: string; amount: number };
type Account = { code: string; name: string; amount: number };
export type Position = {
    as_of: string; cash: number | null; stock_value: number;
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
    const accounts = [
        { label: text('إجمالي الأصول', 'Total assets'), value: position.assets_total, icon: Building2, color: 'text-[var(--ac-accent)]' },
        { label: text('إجمالي الالتزامات', 'Total liabilities'), value: position.liabilities_total, icon: Landmark, color: 'text-[var(--ac-warning)]' },
        { label: text('حقوق الملكية', 'Equity'), value: position.equity_total, icon: Scale, color: 'text-[var(--ac-success)]' },
    ];
    const groups: { title: string; icon: typeof Wallet; rows: Balance[] }[] = [
        {
            title: text('النقد والمخزون والذمم', 'Cash, inventory and balances'), icon: Wallet,
            rows: [
                { label: text('رصيد التسويات المسجّلة', 'Recorded settlement balance'), value: position.cash },
                position.stock_source === 'ledger'
                    ? { label: text('المخزون حسب الأستاذ', 'Ledger inventory'), value: position.stock_value, tab: 'accounts' }
                    : { label: text('المخزون بالتكلفة', 'Inventory at cost'), value: position.stock_value, tab: 'stock' },
                { label: text('لنا عند العملاء', 'Customers owe us'), value: position.customers.total, count: position.customers.count, tab: 'customers' },
                { label: text('علينا للموردين', 'We owe suppliers'), value: position.suppliers.total, count: position.suppliers.count, tab: 'suppliers' },
            ],
        },
        {
            title: text('الموظفون والالتزامات الحكومية', 'Staff, taxes and fees'), icon: Blocks,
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
                <h2 className="text-base font-bold">{text('المركز المالي', 'Financial position')} <span className="text-xs font-normal text-[var(--ac-text-muted)]">{text('حتى', 'as of')} <bdi dir="ltr">{position.as_of}</bdi></span></h2>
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
                    <h3 className="flex items-center gap-2 text-sm font-bold"><ClipboardList size={18} className="text-[var(--ac-accent)]" />{text('جرد المخزون', 'Stock count')} <span className="text-xs font-normal text-[var(--ac-text-muted)]">{warehouse}</span></h3>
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
