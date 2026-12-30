import { Head, Link } from '@inertiajs/react';
import {
    ArrowDownLeft,
    ArrowUpRight,
    Banknote,
    CheckCircle2,
    ClipboardList,
    PackageCheck,
    RefreshCw,
    Search,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { AppShell } from '@/layouts/AppShell';
import { useLocale } from '@/lib/i18n';
import { apiRequest, ApiError } from '@/lib/http';
import { requestConfirmation } from '@/lib/confirmation';

type Source = {
    id: number;
    party_id: number;
    number: string;
    party: string;
    currency: string;
    date: string;
    kind: string;
    total: string;
    balance?: string;
    available?: number;
    invoice?: string;
    document_id?: number | null;
};
type Item = {
    id: number;
    name: string;
    unit: string;
    sku: string;
    quantity: string;
    available: string;
    total: string;
    warehouse?: string;
};
type Entry = {
    id: number;
    party_id: number;
    party: string;
    kind: string;
    financial_document_id: number;
    document_number: string;
    status: string;
    reason: string;
    posted_on?: string;
    created_at: string;
    total_quantity: string;
    amount?: string;
    currency: string;
    credit_number?: string;
    items: { name: string; quantity: string; line_id: number; amount: string }[];
};
type Refund = {
    id: number;
    status: string;
    number: string;
    party_id: number;
    reference: string;
    direction: string;
    amount: string;
    currency: string;
    movement_date: string;
    method: string;
    notes: string;
};
type Payments = { sources: Source[]; methods: string[]; history: Refund[] };
const path = '/api/operations/returns';
const panel =
    'rounded-2xl border border-[var(--ac-line)] bg-[var(--ac-surface)] p-4 sm:p-6 shadow-[var(--ac-shadow-soft)]';
const field =
    'mt-1.5 block w-full min-w-0 rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2.5 text-sm text-[var(--ac-text)] outline-none focus:border-[var(--ac-accent)]';
const btn =
    'inline-flex items-center justify-center gap-2 rounded-xl border border-[var(--ac-line)] px-3 py-2.5 text-sm font-semibold disabled:opacity-50 hover:bg-[var(--ac-accent-soft)]';
const primary =
    'inline-flex items-center justify-center gap-2 rounded-xl bg-[var(--ac-accent-solid)] px-4 py-3 text-sm font-bold text-[var(--ac-accent-solid-text)] hover:brightness-95 disabled:opacity-50';
const muted = 'text-xs leading-5 text-[var(--ac-text-muted)]';
const link = 'font-semibold text-[var(--ac-accent)] hover:underline';
const num = (v: number | string) => Number(v).toLocaleString('en-US', { maximumFractionDigits: 4 });
const keyOf = (s: Source) => s.id + '-' + (s.document_id ?? 0);
const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
function message(err: unknown) {
    if (err instanceof ApiError) return Object.values(err.errors).flat().join(' ') || err.message;
    return err instanceof Error ? err.message : 'تعذر تحميل البيانات';
}

export default function Returns() {
    const ar = useLocale() === 'ar';
    const t = (a: string, b: string) => (ar ? a : b);
    const title = t('المرتجعات وردّ الدفعات', 'Returns & refunds');
    const [cash, setCash] = useState(false);
    const [query, setQuery] = useState('');
    const [historyQuery, setHistoryQuery] = useState('');
    const [options, setOptions] = useState<Source[]>([]);
    const [methods, setMethods] = useState<string[]>([]);
    const [refunds, setRefunds] = useState<Refund[]>([]);
    const [history, setHistory] = useState<Entry[]>([]);
    const [legacy, setLegacy] = useState<Entry | null>(null);
    const [selected, setSelected] = useState<Source | null>(null);
    const [lines, setLines] = useState<Item[]>([]);
    const [full, setFull] = useState(false);
    const [linked, setLinked] = useState<Source[]>([]);
    const [refundChoice, setRefundChoice] = useState('');
    const [lookingUp, setLookingUp] = useState(false);
    const [unknown, setUnknown] = useState(0);
    const [qty, setQty] = useState<Record<number, string>>({});
    const [amount, setAmount] = useState('');
    const [method, setMethod] = useState('');
    const [account, setAccount] = useState('');
    const [reason, setReason] = useState('');
    const [notes, setNotes] = useState('');
    const [date, setDate] = useState(today);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState<{ text: string; party: number; invoice?: string } | null>(null);
    const [busy, setBusy] = useState(false);
    const [loading, setLoading] = useState(false);
    const [version, reload] = useState(0);
    const token = useRef('');
    const name = (kind: string) =>
        (
            ({
                sale_invoice: t('فاتورة بيع', 'Sale'),
                purchase_invoice: t('فاتورة شراء', 'Purchase'),
                customer_receipt: t('ردّ للعميل', 'Refund customer'),
                supplier_payment: t('استرداد من المورد', 'Supplier refund'),
                sale_return: t('مرتجع بيع', 'Sales return'),
                purchase_return: t('مرتجع شراء', 'Purchase return'),
                cash: t('نقداً', 'Cash'),
                bank_transfer: t('حوالة بنكية', 'Bank transfer'),
                card: t('بطاقة', 'Card'),
                electronic_wallet: t('محفظة إلكترونية', 'Wallet'),
                other: t('أخرى', 'Other'),
                requested: t('طلب جديد', 'Requested'),
                approved: t('بانتظار الاستلام', 'Approved'),
                received: t('بانتظار الترحيل', 'Received'),
                rejected: t('مرفوض', 'Rejected'),
                cancelled: t('ملغى', 'Cancelled'),
                completed: t('مكتمل', 'Completed'),
            }) as Record<string, string>
        )[kind] ?? kind;

    function choose(s: Source | null) {
        setSelected(s);
        setLines([]);
        setFull(false);
        setLinked([]);
        setRefundChoice('');
        setLookingUp(false);
        setMethod(cash ? (methods[0] ?? '') : '');
        setQty({});
        setUnknown(0);
        setAmount('');
        setError('');
        setReason(legacy?.reason ?? '');
        setDate(today());
        setNotes('');
        setAccount('');
        token.current = '';
    }
    function reset(mode: boolean, search = '') {
        setLegacy(null);
        choose(null);
        setReason('');
        setCash(mode);
        setQuery(search);
        setHistoryQuery('');
        setOptions([]);
        reload((v) => v + 1);
    }
    useEffect(() => {
        let active = true;
        setLoading(true);
        const timer = setTimeout(async () => {
            try {
                if (cash) {
                    const { data } = await apiRequest<{ data: Payments }>(
                        path + '?lookup=payments&q=' + encodeURIComponent(query),
                    );
                    if (active) {
                        setOptions(data.sources);
                        setRefunds(data.history);
                        setMethods(data.methods);
                        setMethod(data.methods[0] ?? '');
                    }
                } else {
                    const { data } = await apiRequest<{ data: Source[] }>(
                        path +
                            '?lookup=goods&q=' +
                            encodeURIComponent(query) +
                            (legacy ? '&id=' + legacy.financial_document_id : ''),
                    );
                    if (active) {
                        setOptions(data);
                        if (legacy && data[0]) choose(data[0]);
                    }
                }
            } catch (e) {
                if (active) setError(message(e));
            } finally {
                if (active) setLoading(false);
            }
        }, 200);
        return () => {
            active = false;
            clearTimeout(timer);
        };
    }, [cash, query, legacy, version]);
    useEffect(() => {
        let active = true;
        apiRequest<{ data: Entry[] }>(path)
            .then((r) => {
                if (active) setHistory(r.data);
            })
            .catch((e) => {
                if (active) setError(message(e));
            });
        return () => {
            active = false;
        };
    }, [version]);
    useEffect(() => {
        if (!selected || cash) return;
        let active = true;
        apiRequest<{ data: { lines: Item[]; unknown: string } }>(
            path + '?lookup=goods&invoice=' + selected.id + '&legacy=' + (legacy?.id ?? 0),
        )
            .then(({ data }) => {
                if (!active) return;
                setLines(data.lines);
                setUnknown(Number(data.unknown));
                if (legacy) {
                    if (legacy.items.length)
                        setQty(Object.fromEntries(legacy.items.map((i) => [i.line_id, i.quantity])));
                    else if (data.lines.length === 1)
                        setQty({ [data.lines[0].id]: String(legacy.total_quantity) });
                }
            })
            .catch((e) => {
                if (active) setError(message(e));
            });
        return () => {
            active = false;
        };
    }, [cash, selected, legacy]);

    const subtotal = (l: Item) =>
        Math.round(((Number(l.total) * Number(qty[l.id] || 0)) / Number(l.quantity)) * 10000) / 10000;
    const chosen = lines.filter((l) => Number(qty[l.id]) > 0);
    const total = cash ? Number(amount) : chosen.reduce((n, l) => n + subtotal(l), 0);
    const units = chosen.reduce((n, l) => n + Number(qty[l.id]), 0);
    const fullAvailable =
        !cash &&
        !legacy?.items.length &&
        !unknown &&
        lines.length > 0 &&
        lines.every((l) => Number(l.available) === Number(l.quantity) && Number(l.quantity) > 0);
    const withPayment = full && refundChoice === 'paid';
    const linkedPayment = linked.length === 1 ? linked[0] : undefined;

    useEffect(() => {
        if (!full || !selected || cash || total <= 0 || Number(selected.balance) > 0) {
            setLookingUp(false);
            return;
        }
        let active = true;
        setLookingUp(true);
        apiRequest<{ data: Payments }>(path + '?lookup=payments&invoice=' + selected.id)
            .then(({ data }) => {
                if (!active) return;
                setMethods(data.methods);
                setLinked(
                    data.sources.filter(
                        (s) =>
                            s.document_id === selected.id &&
                            s.party_id === selected.party_id &&
                            s.currency === selected.currency &&
                            Number(s.available) >= Math.round(total * 10000) / 10000,
                    ),
                );
            })
            .catch((e) => {
                if (active && (!(e instanceof ApiError) || e.status !== 403)) setError(message(e));
            })
            .finally(() => {
                if (active) setLookingUp(false);
            });
        return () => {
            active = false;
        };
    }, [full, selected, cash, total]);

    function toggleFull() {
        setFull(!full);
        setLinked([]);
        setMethod('');
        setAccount('');
        setRefundChoice('');
        setLookingUp(!full);
        setError('');
        setQty(full ? {} : Object.fromEntries(lines.map((l) => [l.id, l.quantity])));
    }

    const canPost =
        selected &&
        !busy &&
        !lookingUp &&
        (!full || !linkedPayment || !!refundChoice) &&
        (!withPayment || (!!linkedPayment && !!method && date >= linkedPayment.date)) &&
        (cash
            ? total > 0 && total <= Number(selected.available) && method
            : chosen.length > 0 &&
              (!unknown || legacy) &&
              (!legacy || full || Math.abs(Number(legacy.total_quantity) - units) < 0.00005));
    const statement = (party: number) => (
        <Link className={link} href={'/app/parties/' + party + '/statement'}>
            {t('كشف الحساب', 'Statement')}
        </Link>
    );
    const visible = history.filter((h) =>
        [h.document_number, h.party, h.reason, h.credit_number]
            .join(' ')
            .toLowerCase()
            .includes(historyQuery.trim().toLowerCase()),
    );
    async function transition(row: Entry, status: string) {
        if (busy || !(await requestConfirmation(row.document_number + ' · ' + name(status) + '؟'))) return;
        setBusy(true);
        setError('');
        try {
            await apiRequest(path + '/' + row.id, { method: 'PATCH', body: JSON.stringify({ status }) });
            reset(false);
        } catch (e) {
            setError(message(e));
        } finally {
            setBusy(false);
        }
    }
    async function submit(e: FormEvent) {
        e.preventDefault();
        if (!selected || !canPost) return;
        const label =
            withPayment && linkedPayment
                ? t('ترحيل كل الأصناف وتسجيل ردّ المبلغ مرة واحدة', 'Post all goods and record the refund once') +
                  ' · ' +
                  linkedPayment.number +
                  ' · ' +
                  name(method)
                : cash
                  ? name(selected.kind)
                  : t('ترحيل مرتجع البضاعة دون ردّ نقود', 'Post goods return without cash');
        if (
            !(await requestConfirmation(
                label + ' · ' + selected.party + ' · ' + num(total) + ' ' + selected.currency + '؟',
            ))
        )
            return;
        setBusy(true);
        setError('');
        setNotice(null);
        try {
            token.current ||= crypto.randomUUID();
            const common = { reason, date, posting_key: token.current };
            const body = cash
                ? {
                      ...common,
                      type: 'refund',
                      source_id: selected.id,
                      document_id: selected.document_id,
                      amount,
                      method,
                      account_label: account,
                  }
                : {
                      ...common,
                      post: true,
                      full_invoice: full,
                      ...(withPayment && linkedPayment
                          ? { refund: { source_id: linkedPayment.id, method, account_label: account } }
                          : {}),
                      financial_document_id: selected.id,
                      notes,
                      items: chosen.map((l) => ({ line_id: l.id, quantity: qty[l.id] })),
                      ...(legacy ? { status: 'completed' } : {}),
                  };
            const r = await apiRequest<{
                data: {
                    number?: string;
                    id: number;
                    status: string;
                    refund?: { number: string; status: string; amount: string };
                };
            }>(path + (legacy ? '/' + legacy.id : ''), {
                method: legacy ? 'PATCH' : 'POST',
                body: JSON.stringify(body),
            });
            setNotice({
                text:
                    (r.data.refund
                        ? (r.data.refund.status === 'draft'
                              ? t(
                                    'تم ترحيل البضاعة. سند الردّ بانتظار الموافقة والترحيل',
                                    'Goods posted. Refund pending approval and posting',
                                )
                              : t('تم ترحيل البضاعة وتسجيل ردّ المبلغ', 'Goods and refund posted')) +
                          ' · ' +
                          r.data.refund.number +
                          ' · ' +
                          num(r.data.refund.amount) +
                          ' ' +
                          selected.currency
                        : cash && r.data.status === 'draft'
                          ? t(
                                'مسودة بانتظار الموافقة، لم تتغير الأرصدة',
                                'Draft awaiting approval, balances unchanged',
                            )
                          : cash
                            ? t('تم تسجيل ردّ الدفعة', 'Refund recorded')
                            : t('تم ترحيل البضاعة على الحساب', 'Return posted to account')) +
                    ' · ' +
                    (r.data.number ?? 'RMA-' + r.data.id),
                party: selected.party_id,
                invoice: cash || r.data.refund ? undefined : selected.number,
            });
            reset(cash);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } catch (e) {
            setError(message(e));
        } finally {
            setBusy(false);
        }
    }
    return (
        <AppShell>
            <Head title={title} />
            <main
                dir={ar ? 'rtl' : 'ltr'}
                className="mx-auto w-full max-w-6xl space-y-5 px-3 py-5 text-sm text-[var(--ac-text)] sm:px-6"
            >
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-bold sm:text-2xl">{title}</h1>
                    <button disabled={busy} type="button" className={btn} onClick={() => reset(cash)}>
                        <RefreshCw size={16} />
                        {t('تحديث', 'Refresh')}
                    </button>
                </header>
                {notice && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center gap-3 rounded-xl bg-emerald-500/10 p-4"
                    >
                        <CheckCircle2 size={18} />
                        {notice.text}
                        {statement(notice.party)}
                        {notice.invoice && (
                            <button
                                disabled={busy}
                                className={link}
                                onClick={() => {
                                    reset(true, notice.invoice);
                                    setNotice(null);
                                }}
                            >
                                {t('ردّ مبلغ من دفعة الفاتورة', 'Refund an invoice payment')}
                            </button>
                        )}
                    </div>
                )}
                <section className={panel}>
                    <div className="grid grid-cols-2 gap-2 rounded-2xl bg-[var(--ac-surface-soft)] p-1">
                        {[false, true].map((mode) => (
                            <button
                                type="button"
                                disabled={busy}
                                key={String(mode)}
                                aria-pressed={cash === mode}
                                onClick={() => {
                                    reset(mode);
                                    setNotice(null);
                                }}
                                className={cash === mode ? primary : btn}
                            >
                                {mode ? <Banknote size={19} /> : <PackageCheck size={19} />}
                                {mode ? t('ردّ دفعة', 'Refund payment') : t('إرجاع بضاعة', 'Return goods')}
                            </button>
                        ))}
                    </div>
                    <form onSubmit={submit}>
                        <fieldset disabled={busy} className="mt-5 min-w-0 space-y-4">
                            {legacy ? (
                                <div className="rounded-xl bg-amber-500/10 p-4 leading-7">
                                    <b>
                                        {t('مراجعة طلب سابق', 'Review existing return')} #{legacy.id} ·{' '}
                                        {legacy.document_number} · {t('الكمية القديمة', 'Original quantity')}{' '}
                                        {num(legacy.total_quantity)}
                                    </b>
                                    <p>
                                        {t(
                                            'إذا رجعت كل البضاعة اختر «إرجاع كامل الفاتورة». تأكد أولاً أنك لم تسجّل المرتجع يدوياً.',
                                            'For all items, choose Return full invoice. Check for prior manual postings first.',
                                        )}
                                    </p>
                                    <button type="button" className={link} onClick={() => reset(false)}>
                                        {t('إلغاء المراجعة', 'Close review')}
                                    </button>
                                </div>
                            ) : (
                                <label className="block font-semibold">
                                    <span className="flex items-center gap-2">
                                        <Search size={16} />
                                        {cash
                                            ? t(
                                                  'ابحث باسم الطرف أو رقم السند أو الفاتورة',
                                                  'Search party, payment or invoice',
                                              )
                                            : t(
                                                  'ابحث برقم الفاتورة أو اسم العميل أو المورد',
                                                  'Find an invoice or party',
                                              )}
                                    </span>
                                    <input
                                        type="search"
                                        className={field}
                                        value={query}
                                        onChange={(e) => {
                                            choose(null);
                                            setQuery(e.target.value);
                                            setOptions([]);
                                        }}
                                        placeholder={
                                            cash
                                                ? t('رقم الدفعة أو الفاتورة', 'Receipt or invoice number')
                                                : t('رقم الفاتورة أو اسم الطرف', 'Invoice number or party')
                                        }
                                    />
                                </label>
                            )}
                            {loading ? (
                                <p className={muted}>{t('جارٍ البحث…', 'Searching…')}</p>
                            ) : !options.length ? (
                                <p className={muted}>
                                    {cash
                                        ? t(
                                              'لا توجد دفعات متاحة للرد ضمن النتائج. جرّب رقم السند.',
                                              'No refundable payments found. Search by payment number.',
                                          )
                                        : t('لا توجد فاتورة مطابقة متاحة.', 'No matching active invoices.')}
                                </p>
                            ) : (
                                !legacy && (
                                    <label className="block font-semibold">
                                        {cash
                                            ? t('الدفعة الأصلية والجزء المراد ردّه', 'Payment and allocation')
                                            : t('الفاتورة الأصلية', 'Original invoice')}
                                        <select
                                            required
                                            className={field}
                                            value={selected ? keyOf(selected) : ''}
                                            onChange={(e) =>
                                                choose(options.find((o) => keyOf(o) === e.target.value) ?? null)
                                            }
                                        >
                                            <option value="">{t('اختر من النتائج', 'Select a result')}</option>
                                            {options.map((s) => (
                                                <option key={keyOf(s)} value={keyOf(s)}>
                                                    {s.number} · {s.party} · {name(s.kind)} ·{' '}
                                                    {cash ? (s.invoice || t('دفعة مقدمة', 'Advance')) + ' · ' : ''}
                                                    {num(s.available ?? s.total)} {s.currency} · {s.date}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                )
                            )}
                            {selected && (
                                <>
                                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-[var(--ac-accent-soft)] p-4">
                                        <div>
                                            <b>
                                                {selected.party} · {name(selected.kind)}
                                            </b>
                                            <p className={muted}>
                                                {selected.number} · {selected.date} · {num(selected.total)}{' '}
                                                {selected.currency}
                                            </p>
                                        </div>
                                        <div>
                                            <span className={muted}>
                                                {cash
                                                    ? t('المتاح للرد', 'Refundable')
                                                    : t('المتبقي على الفاتورة', 'Balance due')}
                                            </span>
                                            <p className="font-bold" dir="ltr">
                                                {num(selected.available ?? selected.balance ?? 0)}{' '}
                                                {selected.currency}
                                            </p>
                                        </div>
                                        {statement(selected.party_id)}
                                    </div>
                                    {cash ? (
                                        <div className="grid gap-3 sm:grid-cols-2">
                                            <label>
                                                {t('المبلغ المسترد', 'Refund amount')}
                                                <input
                                                    className={field}
                                                    type="number"
                                                    inputMode="decimal"
                                                    step="0.0001"
                                                    min="0.0001"
                                                    max={selected.available}
                                                    value={amount}
                                                    onChange={(e) => setAmount(e.target.value)}
                                                    required
                                                />
                                            </label>
                                            <label>
                                                {t('طريقة ردّ المبلغ', 'Refund method')}
                                                <select
                                                    required
                                                    className={field}
                                                    value={method}
                                                    onChange={(e) => {
                                                        setMethod(e.target.value);
                                                        setAccount('');
                                                    }}
                                                >
                                                    {methods.map((m) => (
                                                        <option value={m} key={m}>
                                                            {name(m)}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                            <button
                                                type="button"
                                                className={link + ' text-start'}
                                                onClick={() => setAmount(String(selected.available))}
                                            >
                                                {t('ردّ كامل المتاح', 'Use full amount')}
                                            </button>
                                            {method === 'bank_transfer' && (
                                                <label>
                                                    {t('الحساب البنكي', 'Bank account')}
                                                    <input
                                                        required
                                                        className={field}
                                                        maxLength={160}
                                                        value={account}
                                                        onChange={(e) => setAccount(e.target.value)}
                                                    />
                                                </label>
                                            )}
                                            <p className={'sm:col-span-2 ' + muted}>
                                                {t(
                                                    'سجّل المبلغ بعد دفعه أو استلامه فعلياً. لا يُرسل النظام حوالة بنكية. ردّ دفعة مرتبطة بفاتورة قد يعيد فتح رصيدها.',
                                                    'Record money already exchanged. This does not send a transfer and may reopen the invoice balance.',
                                                )}
                                            </p>
                                        </div>
                                    ) : (
                                        <>
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <b>{t('الأصناف المرتجعة', 'Returned items')}</b>
                                                {fullAvailable ? (
                                                    <button
                                                        type="button"
                                                        aria-pressed={full}
                                                        className={full ? btn : primary}
                                                        onClick={toggleFull}
                                                    >
                                                        {full
                                                            ? t('تعديل الكميات', 'Edit quantities')
                                                            : t('إرجاع كامل الفاتورة', 'Return full invoice')}
                                                    </button>
                                                ) : (
                                                    !legacy && (
                                                        <button
                                                            className={link}
                                                            type="button"
                                                            onClick={() =>
                                                                setQty(
                                                                    Object.fromEntries(
                                                                        lines.map((l) => [l.id, l.available]),
                                                                    ),
                                                                )
                                                            }
                                                        >
                                                            {t('إرجاع كل المتاح', 'Return all available')}
                                                        </button>
                                                    )
                                                )}
                                            </div>
                                            {unknown > 0 && (
                                                <p className="rounded-xl bg-amber-500/10 p-3">
                                                    {t(
                                                        'راجع الطلبات القديمة أولاً. الكمية غير الموزّعة',
                                                        'Review older requests first. Unassigned quantity',
                                                    )}{' '}
                                                    · {num(unknown)}
                                                </p>
                                            )}
                                            {lines.map((l) => (
                                                <div
                                                    key={l.id}
                                                    className="grid grid-cols-2 items-center gap-3 border-b border-[var(--ac-line)] pb-4 sm:grid-cols-[1fr_9rem_8rem]"
                                                >
                                                    <div className="col-span-2 min-w-0 sm:col-span-1">
                                                        <b className="break-words">{l.name}</b> {l.sku}
                                                        <p className={muted}>
                                                            {l.warehouse
                                                                ? (selected.kind === 'sale_invoice'
                                                                      ? t('إلى مستودع ', 'Into ')
                                                                      : t('من مستودع ', 'From ')) + l.warehouse
                                                                : t('بدون حركة مخزون', 'No stock movement')}{' '}
                                                            · {t('المتاح', 'Available')} {num(l.available)} /{' '}
                                                            {num(l.quantity)} {l.unit}
                                                        </p>
                                                    </div>
                                                    <label className={muted}>
                                                        {t('كمية الإرجاع', 'Return quantity')}
                                                        <input
                                                            type="number"
                                                            className={field}
                                                            inputMode="decimal"
                                                            min="0"
                                                            step="0.0001"
                                                            max={l.available}
                                                            disabled={
                                                                full ||
                                                                !Number(l.available) ||
                                                                Boolean(legacy?.items.length)
                                                            }
                                                            value={qty[l.id] ?? ''}
                                                            onChange={(e) =>
                                                                setQty({ ...qty, [l.id]: e.target.value })
                                                            }
                                                            placeholder="0"
                                                        />
                                                    </label>
                                                    <b className="text-end tabular-nums">
                                                        <bdi>
                                                            {num(subtotal(l))} {selected.currency}
                                                        </bdi>
                                                    </b>
                                                </div>
                                            ))}
                                            {legacy &&
                                                !full &&
                                                !legacy.items.length &&
                                                Math.abs(units - Number(legacy.total_quantity)) >= 0.00005 && (
                                                    <p className={muted}>
                                                        {t(
                                                            'المحدّد من الكمية القديمة',
                                                            'Selected from original quantity',
                                                        )}{' '}
                                                        {num(units)} / {num(legacy.total_quantity)}
                                                    </p>
                                                )}
                                            <p className={muted}>
                                                {t(
                                                    'القيمة بعد الخصم والضريبة، دون الشحن.',
                                                    'Includes discounts and tax, excludes shipping.',
                                                )}
                                            </p>
                                            {full && (
                                                <div className="space-y-3 rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface-soft)] p-4">
                                                    <b>
                                                        {t('إرجاع كامل الفاتورة', 'Full invoice return')} ·{' '}
                                                        {chosen
                                                            .map((l) => num(qty[l.id]) + ' × ' + l.name)
                                                            .join(' + ')}
                                                    </b>
                                                    {lookingUp ? (
                                                        <p>{t('جارٍ التحقق من الدفعات…', 'Checking payments…')}</p>
                                                    ) : linkedPayment ? (
                                                        <>
                                                            <p>
                                                                {t(
                                                                    'هل تريد تسجيل ردّ المبلغ مع البضاعة؟',
                                                                    'Record the payment refund with the goods?',
                                                                )}{' '}
                                                                <bdi>
                                                                    {num(total)} {selected.currency}
                                                                </bdi>{' '}
                                                                · {linkedPayment.number}
                                                            </p>
                                                            <label className="flex items-center gap-2">
                                                                <input
                                                                    type="radio"
                                                                    name="refund"
                                                                    checked={withPayment}
                                                                    onChange={() => setRefundChoice('paid')}
                                                                />
                                                                {selected.kind === 'sale_invoice'
                                                                    ? t(
                                                                          'نعم، رجّعت المبلغ للعميل ولم أسجّله بعد',
                                                                          'Yes, I refunded the customer and have not recorded it yet',
                                                                      )
                                                                    : t(
                                                                          'نعم، استرددت المبلغ من المورد ولم أسجّله بعد',
                                                                          'Yes, I received the supplier refund and have not recorded it yet',
                                                                      )}
                                                            </label>
                                                            {withPayment && (
                                                                <>
                                                                    <label className="block">
                                                                        {t('طريقة ردّ المبلغ', 'Refund method')}
                                                                        <select
                                                                            required
                                                                            className={field}
                                                                            value={method}
                                                                            onChange={(e) => {
                                                                                setMethod(e.target.value);
                                                                                setAccount('');
                                                                            }}
                                                                        >
                                                                            <option value="">
                                                                                {t(
                                                                                    'اختر الطريقة الفعلية',
                                                                                    'Choose how you paid',
                                                                                )}
                                                                            </option>
                                                                            {methods.map((m) => (
                                                                                <option key={m} value={m}>
                                                                                    {name(m)}
                                                                                </option>
                                                                            ))}
                                                                        </select>
                                                                    </label>
                                                                    {method === 'bank_transfer' && (
                                                                        <label className="block">
                                                                            {t('الحساب البنكي', 'Bank account')}
                                                                            <input
                                                                                required
                                                                                className={field}
                                                                                value={account}
                                                                                maxLength={160}
                                                                                onChange={(e) =>
                                                                                    setAccount(e.target.value)
                                                                                }
                                                                            />
                                                                        </label>
                                                                    )}
                                                                    <p className={muted}>
                                                                        {t(
                                                                            'استخدم هذا الخيار إذا كان الردّ بنفس تاريخ الإرجاع. يُسجّل السند دون تحويل أموال فعلي.',
                                                                            'Use for same-day refunds. This records a payment without sending money.',
                                                                        )}
                                                                    </p>
                                                                    {date < linkedPayment.date && (
                                                                        <p role="alert">
                                                                            {t(
                                                                                'تاريخ الرد يسبق السند الأصلي',
                                                                                'Refund date precedes the payment',
                                                                            )}
                                                                        </p>
                                                                    )}
                                                                </>
                                                            )}
                                                            <label className="flex items-center gap-2">
                                                                <input
                                                                    type="radio"
                                                                    name="refund"
                                                                    checked={refundChoice === 'goods'}
                                                                    onChange={() => setRefundChoice('goods')}
                                                                />
                                                                {t(
                                                                    'البضاعة فقط، دون تسجيل دفعة جديدة',
                                                                    'Goods only, no new payment',
                                                                )}
                                                            </label>
                                                        </>
                                                    ) : (
                                                        <p>
                                                            {t(
                                                                'سيتم ترحيل البضاعة فقط. لا يوجد سند واحد متاح يغطي كامل المبلغ. راجع كشف الحساب قبل تسجيل ردّ منفصل.',
                                                                'Goods only. No single eligible payment covers the full amount. Check the statement before recording a separate refund.',
                                                            )}
                                                        </p>
                                                    )}
                                                </div>
                                            )}
                                        </>
                                    )}
                                    <div className="grid gap-3 sm:grid-cols-[1fr_12rem]">
                                        <label>
                                            {t('السبب', 'Reason')}
                                            <input
                                                className={field}
                                                required
                                                readOnly={!!legacy}
                                                maxLength={160}
                                                value={reason}
                                                onChange={(e) => setReason(e.target.value)}
                                            />
                                        </label>
                                        <label>
                                            {t('تاريخ العملية', 'Date')}
                                            <input
                                                className={field}
                                                type="date"
                                                required
                                                min={selected.date}
                                                max={today()}
                                                value={date}
                                                onChange={(e) => setDate(e.target.value)}
                                            />
                                        </label>
                                    </div>
                                    {!cash && !legacy && (
                                        <label className="block">
                                            {t('ملاحظات (اختياري)', 'Notes (optional)')}
                                            <input
                                                className={field}
                                                value={notes}
                                                maxLength={5000}
                                                onChange={(e) => setNotes(e.target.value)}
                                            />
                                        </label>
                                    )}
                                    <div className="flex flex-wrap items-center justify-between gap-4 border-t border-[var(--ac-line)] pt-4">
                                        <div>
                                            <p className={muted}>
                                                {cash
                                                    ? name(selected.kind)
                                                    : t('قيمة المرتجع التقديرية', 'Estimated return value')}
                                            </p>
                                            <b className="text-xl tabular-nums">
                                                <bdi>
                                                    {num(total)} {selected.currency}
                                                </bdi>
                                            </b>
                                        </div>
                                        <button type="submit" disabled={!canPost} className={primary}>
                                            {cash ? (
                                                selected.kind === 'customer_receipt' ? (
                                                    <ArrowUpRight size={18} />
                                                ) : (
                                                    <ArrowDownLeft size={18} />
                                                )
                                            ) : (
                                                <PackageCheck size={18} />
                                            )}
                                            {cash
                                                ? t('تسجيل ردّ الدفعة', 'Record refund')
                                                : withPayment
                                                  ? t('ترحيل البضاعة وردّ المبلغ', 'Post goods and refund')
                                                  : t('ترحيل المرتجع', 'Post return')}
                                        </button>
                                    </div>
                                </>
                            )}
                            {error && (
                                <p
                                    role="alert"
                                    className="rounded-xl bg-red-500/10 p-3 text-red-600 dark:text-red-300"
                                >
                                    {error}
                                </p>
                            )}
                        </fieldset>
                    </form>
                </section>
                <section className={panel}>
                    <h2 className="mb-3 flex items-center gap-2 text-lg font-bold">
                        <ClipboardList size={20} />
                        {cash
                            ? t('المبالغ المستردّة للدفعات المعروضة', 'Refunds for matching payments')
                            : t('سجل مرتجعات البضاعة', 'Goods return history')}
                    </h2>
                    {!cash && (
                        <input
                            type="search"
                            className={field}
                            placeholder={t('بحث في السجل بالاسم أو الفاتورة أو السبب', 'Search return history')}
                            value={historyQuery}
                            onChange={(e) => setHistoryQuery(e.target.value)}
                        />
                    )}
                    {cash
                        ? refunds.map((r) => (
                              <article
                                  className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--ac-line)] py-4"
                                  key={r.number}
                              >
                                  <div>
                                      <b>{r.reference}</b>
                                      <p className={muted}>
                                          {r.number} · {r.movement_date.slice(0, 10)} · {name(r.method)} ·{' '}
                                          {r.notes}
                                      </p>
                                  </div>
                                  <b>
                                      <bdi>
                                          {num(r.amount)} {r.currency}
                                      </bdi>
                                  </b>
                                  {r.status === 'draft' && (
                                      <>
                                          <Link className={link} href="/app/finance/approvals">
                                              {t('بانتظار الموافقة', 'Awaiting approval')}
                                          </Link>
                                          <Link className={link} href={'/app/payments/' + r.id}>
                                              {t('فتح السند للترحيل', 'Open draft to post')}
                                          </Link>
                                      </>
                                  )}
                                  {statement(r.party_id)}
                              </article>
                          ))
                        : visible.map((h) => (
                              <article
                                  className="space-y-2 border-b border-[var(--ac-line)] py-4 last:border-0"
                                  key={h.id}
                              >
                                  <div className="flex flex-wrap items-center justify-between gap-2">
                                      <b>
                                          {h.party} · {h.document_number}
                                      </b>
                                      <span
                                          className={
                                              'rounded-lg px-2 py-1 text-xs font-bold ' +
                                              (h.posted_on
                                                  ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                  : 'bg-amber-500/10')
                                          }
                                      >
                                          {h.posted_on
                                              ? t('مرحّل', 'Posted')
                                              : h.status === 'completed'
                                                ? t('مكتمل سابقاً · غير مرحّل', 'Legacy · not posted')
                                                : name(h.status)}
                                      </span>
                                  </div>
                                  <p>
                                      {name(h.kind)} · {h.posted_on || h.created_at?.slice(0, 10)} · {h.reason}
                                  </p>
                                  {h.items.map((i) => (
                                      <p key={i.line_id} className={muted}>
                                          {i.name} × {num(i.quantity)} · {num(i.amount)} {h.currency}
                                      </p>
                                  ))}
                                  <div className="flex flex-wrap items-center gap-4">
                                      <b>
                                          {h.posted_on
                                              ? (h.credit_number ?? '') +
                                                ' · ' +
                                                num(h.amount ?? 0) +
                                                ' ' +
                                                h.currency
                                              : t('الكمية ', 'Quantity ') + num(h.total_quantity)}
                                      </b>
                                      {h.party_id && statement(h.party_id)}
                                      {h.posted_on && (
                                          <button
                                              type="button"
                                              disabled={busy}
                                              className={link}
                                              onClick={() => {
                                                  reset(true, h.document_number);
                                                  window.scrollTo(0, 0);
                                              }}
                                          >
                                              {t('عرض دفعات الفاتورة', 'Invoice payments')}
                                          </button>
                                      )}
                                      {!h.posted_on && ['completed', 'received'].includes(h.status) && (
                                          <button
                                              type="button"
                                              className={btn}
                                              disabled={busy}
                                              onClick={() => {
                                                  reset(false);
                                                  setLegacy(h);
                                                  window.scrollTo(0, 0);
                                              }}
                                          >
                                              {t('مراجعة وترحيل', 'Review & post')}
                                          </button>
                                      )}
                                      {['requested', 'approved'].includes(h.status) && (
                                          <>
                                              <button
                                                  className={btn}
                                                  disabled={busy}
                                                  onClick={() =>
                                                      transition(
                                                          h,
                                                          h.status === 'requested' ? 'approved' : 'received',
                                                      )
                                                  }
                                              >
                                                  {h.status === 'requested'
                                                      ? t('اعتماد', 'Approve')
                                                      : t('تأكيد تسليم البضاعة', 'Confirm handover')}
                                              </button>
                                              <button
                                                  className={btn}
                                                  disabled={busy}
                                                  onClick={() => transition(h, 'cancelled')}
                                              >
                                                  {t('إلغاء الطلب', 'Cancel request')}
                                              </button>
                                          </>
                                      )}
                                  </div>
                              </article>
                          ))}
                    {!(cash ? refunds : visible).length && (
                        <p className={muted + ' py-4'}>{t('لا توجد حركات مطابقة.', 'No matching records.')}</p>
                    )}
                </section>
            </main>
        </AppShell>
    );
}
