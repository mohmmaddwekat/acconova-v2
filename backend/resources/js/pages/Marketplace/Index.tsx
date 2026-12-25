import { requestConfirmation } from '@/lib/confirmation';
import { Select } from '@/components/ui/Select';
import { ToolHelp, type ToolHelpData } from '@/components/marketplace/ToolHelp';
import { AppShell } from '@/layouts/AppShell';
import { ApiError, apiRequest } from '@/lib/http';
import { useLocale } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { ArrowLeft, Check, ChevronRight, Lock, RefreshCw, Search, ShieldCheck, Sparkles, Store } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';

type Feature = { key: string; name_en: string; name_ar: string | null };
type Plan = {
    key: string; name_en: string; name_ar: string | null; billing_type: 'free' | 'once' | 'subscription';
    monthly_minor: number; yearly_minor: number; once_minor: number; trial_days: number; feature_keys: string[];
};
type Installation = {
    id: number; plan_key: string | null; status: string; requested_plan_key: string | null; billing_cycle: string | null;
    enabled: boolean; auto_renew: boolean; version: string; usable: boolean; locked: boolean; update_available: boolean;
    trial_ends_at: string | null; renews_at: string | null;
};
type Tool = {
    id: number; slug: string; name_en: string; name_ar: string | null; description_en: string | null; description_ar: string | null;
    systems: string[]; currency: string; version: string | null; available: boolean; locked: boolean; lock_reason: 'plans' | 'selected' | null; required_plans: string[]; current_plan: string | null; permissions: string[]; help: ToolHelpData; changelog: { version: string; notes: string | null; published_at: string | null; current: boolean }[]; placements: { slot: string; name_en: string; name_ar: string; where_en: string; where_ar: string; path: string }[]; features: Feature[]; plans: Plan[]; installation: Installation | null;
};
type View = 'discover' | 'mine' | 'details';
type DetailTab = 'overview' | 'help' | 'plans' | 'permissions' | 'changelog';
const PERMISSION_LABELS: Record<string, { ar: string; en: string; write: boolean }> = {
    read_invoices: { ar: 'قراءة الفواتير والذمم', en: 'Read invoices and receivables', write: false },
    read_sales: { ar: 'قراءة ملخصات المبيعات', en: 'Read sales summaries', write: false },
    read_parties: { ar: 'قراءة العملاء والموردين', en: 'Read customers and suppliers', write: false },
    read_inventory: { ar: 'قراءة المنتجات والمخزون', en: 'Read products and inventory', write: false },
    read_costs: { ar: 'قراءة تكلفة المنتجات وهوامش الربح', en: 'Read product costs and margins', write: false },
    read_settings: { ar: 'قراءة الحسابات البنكية المسجلة لمساحة العمل', en: 'Read the workspace bank accounts', write: false },
    read_currency_rates: { ar: 'قراءة العملات وأسعار الصرف', en: 'Read currencies and exchange rates', write: false },
    manage_reminders: { ar: 'إنشاء وإدارة التذكيرات', en: 'Create and manage reminders', write: true },
    write_invoices: { ar: 'إنشاء وتعديل الفواتير', en: 'Create and edit invoices', write: true },
};

const card = 'rounded-xl border border-[var(--ac-line)] bg-[var(--ac-surface)] shadow-[var(--ac-shadow-soft)]';
const primary = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-[10px] bg-[var(--ac-accent)] px-4 text-sm font-semibold text-white transition hover:brightness-110 disabled:cursor-not-allowed disabled:opacity-50';
const secondary = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-4 text-sm font-semibold transition hover:bg-[var(--ac-accent-soft)] disabled:cursor-not-allowed disabled:opacity-50';
const field = 'min-h-10 w-full rounded-[10px] border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 text-sm outline-none focus:border-[var(--ac-accent)]';
const BILLING_LABELS: Record<Plan['billing_type'], [string, string, string]> = {
    free: ['مجاني', 'Free', 'bg-[var(--ac-accent-soft)] text-[var(--ac-muted)]'],
    once: ['مرة واحدة', 'One-time', 'bg-[var(--ac-accent-soft)] text-[var(--ac-muted)]'],
    subscription: ['اشتراك', 'Subscription', 'bg-[var(--ac-accent-soft)] text-[var(--ac-muted)]'],
};

export default function MarketplaceIndex() {
    const ar = useLocale() === 'ar';
    const text = (arabic: string, english: string): string => ar ? arabic : english;
    const [tools, setTools] = useState<Tool[]>([]);
    const [loading, setLoading] = useState(true);
    const initial = new URLSearchParams(window.location.search);
    const [openSlug, setOpenSlug] = useState<string | null>(initial.get('tool'));
    const [view, setView] = useState<View>(initial.get('tool') ? 'details' : initial.get('view') === 'mine' ? 'mine' : 'discover');
    const [detailTab, setDetailTab] = useState<DetailTab>((['help', 'plans', 'permissions', 'changelog'] as const).find(key => key === initial.get('tab')) ?? 'overview');
    const [query, setQuery] = useState('');
    const [system, setSystem] = useState('all');
    const [billing, setBilling] = useState<Plan['billing_type'][]>([]);
    const [sort, setSort] = useState<'featured' | 'name'>('featured');
    const [chosen, setChosen] = useState<string | null>(null);
    const [cycle, setCycle] = useState<'monthly' | 'yearly'>('monthly');
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState('');
    const [cardAvailable, setCardAvailable] = useState(false);
    const [payMethod, setPayMethod] = useState<'manual' | 'card'>('manual');
    const [reference, setReference] = useState('');
    const [notes, setNotes] = useState('');

    const load = useCallback(async (): Promise<void> => {
        const response = await apiRequest<{ data: { tools: Tool[]; card_available: boolean } }>('/api/marketplace');
        setTools(response.data.tools);
        setCardAvailable(response.data.card_available);
        setLoading(false);
        window.dispatchEvent(new CustomEvent('acconova:marketplace-changed'));
    }, []);

    useEffect(() => { void load().catch(() => setLoading(false)); }, [load]);

    const name = (item: { name_en: string; name_ar: string | null }): string => ar ? item.name_ar || item.name_en : item.name_en;
    const description = (tool: Tool): string => (ar ? tool.description_ar : null) || tool.description_en || '';
    const money = (minor: number, currency: string): string => `${(minor / 100).toLocaleString(ar ? 'ar' : 'en', { maximumFractionDigits: 2 })} ${currency}`;
    const systems = useMemo(() => Array.from(new Set(tools.flatMap(tool => tool.systems))), [tools]);
    const open = tools.find(tool => tool.slug === openSlug) ?? null;
    const install = open?.installation ?? null;
    const billingTypes = (tool: Tool): Plan['billing_type'][] => Array.from(new Set(tool.plans.map(plan => plan.billing_type)));

    const visible = tools
        .filter(tool => {
            if (view === 'mine' ? ! tool.installation : ! tool.available) return false;
            if (system !== 'all' && ! tool.systems.includes(system)) return false;
            if (billing.length > 0 && ! tool.plans.some(plan => billing.includes(plan.billing_type))) return false;

            return `${tool.name_en} ${tool.name_ar ?? ''} ${tool.description_en ?? ''} ${tool.description_ar ?? ''}`.toLowerCase().includes(query.trim().toLowerCase());
        })
        .sort((a, b) => sort === 'name' ? name(a).localeCompare(name(b)) : 0);

    const featured = tools.find(tool => tool.available && ! tool.locked) ?? null;
    const mine = tools.filter(tool => tool.installation);
    const activeSubscriptions = mine.filter(tool => tool.installation?.auto_renew && tool.plans.find(plan => plan.key === tool.installation?.plan_key)?.billing_type === 'subscription').length;
    const updates = mine.filter(tool => tool.installation?.update_available).length;

    function priceOf(plan: Plan, currency: string, billingCycle: 'monthly' | 'yearly'): string {
        if (plan.billing_type === 'free') return text('مجاني', 'Free');
        if (plan.billing_type === 'once') return `${money(plan.once_minor, currency)} · ${text('مرة واحدة', 'one-time')}`;

        const yearly = billingCycle === 'yearly' && plan.yearly_minor > 0;

        return `${money(yearly ? plan.yearly_minor : plan.monthly_minor, currency)} / ${yearly ? text('سنة', 'year') : text('شهر', 'month')}`;
    }

    function fromPrice(tool: Tool): string {
        const paid = tool.plans.filter(plan => plan.billing_type !== 'free');

        if (paid.length === 0) return text('مجاني', 'Free');

        const cheapest = [...paid].sort((a, b) => (a.billing_type === 'once' ? a.once_minor : a.monthly_minor) - (b.billing_type === 'once' ? b.once_minor : b.monthly_minor))[0];
        const label = priceOf(cheapest, tool.currency, 'monthly');

        return tool.plans.some(plan => plan.billing_type === 'free') ? `${text('مجاني · من ', 'Free · from ')}${label}` : `${text('من ', 'From ')}${label}`;
    }

    async function run(action: () => Promise<unknown>, done: string): Promise<void> {
        setBusy(true);
        setMessage('');

        try {
            await action();
            await load();
            setMessage(done);
        } catch (failure) {
            setMessage(failure instanceof ApiError ? Object.values(failure.errors).flat().join(' ') || failure.message : text('تعذر تنفيذ العملية', 'Could not complete the action'));
        } finally {
            setBusy(false);
        }
    }

    const subscribe = (tool: Tool, plan: Plan): Promise<void> => run(
        async () => {
            const paid = plan.billing_type !== 'free' && ! (plan.billing_type === 'subscription' && plan.trial_days > 0 && ! tool.installation);
            const response = await apiRequest<{ checkout_url: string | null }>(`/api/marketplace/tools/${tool.id}/subscribe`, {
                method: 'POST',
                body: JSON.stringify({
                    plan: plan.key,
                    cycle: plan.billing_type === 'subscription' ? (cycle === 'yearly' && plan.yearly_minor > 0 ? 'yearly' : 'monthly') : null,
                    method: paid ? payMethod : undefined,
                    reference: paid && payMethod === 'manual' ? reference : undefined,
                    notes: paid && payMethod === 'manual' ? notes : undefined,
                }),
            });

            if (response.checkout_url) window.location.assign(response.checkout_url);
        },
        plan.billing_type === 'free' || plan.trial_days > 0 ? text('تم التفعيل', 'Activated') : text('تم إرسال الطلب. سيُفعَّل بعد تأكيد الدفع.', 'Request sent. It turns on once payment is confirmed.'),
    );

    const statusLabel = (item: Installation): string => item.locked ? text('مقفلة حسب خطتك', 'Locked by your plan') : item.requested_plan_key ? text('بانتظار تأكيد الدفع', 'Awaiting payment') : item.usable ? (item.enabled ? text('مفعّلة', 'Enabled') : text('معطّلة', 'Disabled')) : text('منتهية', 'Expired');

    function openTool(tool: Tool, tab: DetailTab = 'overview'): void {
        setOpenSlug(tool.slug);
        setDetailTab(tab);
        setChosen(null);
        setMessage('');
        setView('details');
        window.scrollTo({ top: 0 });
    }

    // Keep the address bar in step with what is on screen, so a refresh (or a shared link) lands on the same page.
    useEffect(() => {
        const params = new URLSearchParams();

        if (view === 'details' && openSlug) { params.set('tool', openSlug); if (detailTab !== 'overview') params.set('tab', detailTab); } else if (view === 'mine') params.set('view', 'mine');

        const next = `${window.location.pathname}${params.size ? `?${params}` : ''}`;

        if (next !== `${window.location.pathname}${window.location.search}`) window.history.pushState(null, '', next);
    }, [view, openSlug, detailTab]);

    useEffect(() => {
        const restore = (): void => {
            const params = new URLSearchParams(window.location.search);

            setOpenSlug(params.get('tool'));
            setView(params.get('tool') ? 'details' : params.get('view') === 'mine' ? 'mine' : 'discover');
            setDetailTab((['help', 'plans', 'permissions', 'changelog'] as const).find(key => key === params.get('tab')) ?? 'overview');
        };

        window.addEventListener('popstate', restore);

        return () => window.removeEventListener('popstate', restore);
    }, []);

    const Icon = ({ tool, size = 46 }: { tool: Tool; size?: number }) => {
        return <span className="inline-grid flex-none place-items-center rounded-[28%] bg-[var(--ac-accent-soft)] font-bold text-[var(--ac-accent)]" style={{ width: size, height: size, fontSize: size * 0.42 }}>{name(tool).slice(0, 1).toUpperCase()}</span>;
    };

    const Badges = ({ tool }: { tool: Tool }) => <div className="mt-1 flex flex-wrap gap-1.5">{billingTypes(tool).map(type => <span key={type} className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${BILLING_LABELS[type][2]}`}>{ar ? BILLING_LABELS[type][0] : BILLING_LABELS[type][1]}</span>)}</div>;

    function toolCard(tool: Tool) {
        return (
            <article key={tool.id} className={`${card} flex flex-col gap-3 p-5`}>
                <div className="flex items-start gap-3">
                    <Icon tool={tool} />
                    <div className="min-w-0 flex-1">
                        <h3 className="text-base font-bold text-[var(--ac-text)]">{name(tool)}</h3>
                        <Badges tool={tool} />
                    </div>
                </div>
                <p className="line-clamp-3 flex-1 text-sm text-[var(--ac-muted)]">{description(tool)}</p>
                <div className="flex items-center justify-between gap-2 text-sm text-[var(--ac-muted)]">
                    <span>{tool.systems.map(item => item.toUpperCase()).join(' · ')} · v{tool.version}</span>
                    {tool.locked && ! tool.installation && <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/10 px-2.5 py-0.5 text-xs font-semibold text-amber-600"><Lock size={12} />{tool.lock_reason === 'plans' ? text('تتطلب ترقية', 'Upgrade required') : text('بالدعوة فقط', 'Invite only')}</span>}
                    {tool.installation && (tool.installation.update_available ? <span className="inline-flex items-center gap-1 rounded-full bg-red-500/10 px-2.5 py-0.5 text-xs font-semibold text-red-600"><Sparkles size={12} />{text('تحديث متاح', 'Update available')}</span> : <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-xs font-semibold text-emerald-600"><Check size={12} />{text('مثبّتة', 'Installed')}</span>)}
                </div>
                <div className="flex items-center justify-between gap-2">
                    <span className="text-sm font-bold text-[var(--ac-text)]">{fromPrice(tool)}</span>
                    <button type="button" className={`${secondary} !min-h-9 !px-3`} onClick={() => openTool(tool)}>{text('التفاصيل', 'Details')}<ChevronRight size={14} className="rtl:rotate-180" /></button>
                </div>
            </article>
        );
    }

    function compactItem(tool: Tool) {
        return (
            <button key={tool.id} type="button" onClick={() => openTool(tool)} className="group flex items-start gap-2.5 rounded-[12px] p-2.5 text-start transition hover:bg-[var(--ac-bg-soft)]">
                <Icon tool={tool} size={40} />
                <span className="min-w-0 flex-1">
                    <strong className="block truncate text-sm text-[var(--ac-text)]">{name(tool)}</strong>
                    <span className="block text-xs text-[var(--ac-muted)]">
                        {fromPrice(tool)}
                        {tool.installation && <span className="ms-2 rounded-full bg-emerald-500/10 px-2 py-px text-xs font-semibold text-emerald-600">{text('مثبّتة', 'Installed')}</span>}
                        {tool.locked && ! tool.installation && <Lock size={11} className="ms-1.5 inline text-amber-600" />}
                    </span>
                    <span className="mt-0.5 line-clamp-2 block text-xs leading-5 text-[var(--ac-muted)]">{description(tool)}</span>
                </span>
            </button>
        );
    }

    function discoverView() {
        const filtering = query !== '' || system !== 'all' || billing.length > 0;
        const available = tools.filter(tool => tool.available);
        const popular = [...available].sort((a, b) => name(a).localeCompare(name(b)));
        const heroTools = (featured ? [featured, ...available.filter(tool => tool.id !== featured.id)] : available).slice(0, 4);

        return (
            <>
                <section className={`${card} px-6 py-6 sm:px-8`}>
                    <div className="grid items-center gap-6 lg:grid-cols-[1.3fr_1fr]">
                        <div>
                            <p className="text-xs font-medium text-[var(--ac-muted)]">{text('متجر الأدوات', 'Tools marketplace')}</p>
                            <h1 className="mt-1 text-2xl font-bold leading-tight text-[var(--ac-text)] sm:text-[28px]">{text('أدوات مقترحة لنظامك', 'Recommended for your workspace')}</h1>
                            <p className="mt-2 max-w-lg text-sm text-[var(--ac-muted)]">{text('أتمتة وتخصيص وتكاملات تفعّلها لمساحة عملك وتدفع فقط لما تحتاجه.', 'Automation, customization and integrations you turn on for your workspace and pay only for what you use.')}</p>
                            <label className="relative mt-4 block max-w-md">
                                <Search size={16} className="pointer-events-none absolute start-4 top-1/2 -translate-y-1/2 text-[var(--ac-muted)]" />
                                <input value={query} onChange={event => setQuery(event.target.value)} placeholder={text('ابحث عن أداة…', 'Search tools…')} className={`${field} h-11 rounded-full ps-11 pe-4`} />
                            </label>
                        </div>
                        <div className="grid gap-1 rounded-xl border border-[var(--ac-line)] bg-[var(--ac-bg-soft)] p-1.5 sm:grid-cols-2">
                            {heroTools.map(tool => (
                                <button key={tool.id} type="button" onClick={() => openTool(tool)} className="flex items-center gap-2.5 rounded-[10px] p-2 text-start transition hover:bg-[var(--ac-surface)]">
                                    <Icon tool={tool} size={34} />
                                    <span className="min-w-0 flex-1"><strong className="block truncate text-sm text-[var(--ac-text)]">{name(tool)}</strong><span className="block truncate text-xs text-[var(--ac-muted)]">{fromPrice(tool)}</span></span>
                                    <ChevronRight size={14} className="text-[var(--ac-muted)] rtl:rotate-180" />
                                </button>
                            ))}
                        </div>
                    </div>
                </section>

                <div className="my-5 flex flex-wrap items-center gap-2">
                    {['all', ...systems].map(item => (
                        <button key={item} type="button" onClick={() => setSystem(item)} className={`inline-flex min-h-9 items-center rounded-full border px-3.5 text-sm font-medium transition ${system === item ? 'border-[var(--ac-text)] bg-[var(--ac-text)] text-[var(--ac-bg)]' : 'border-[var(--ac-line)] bg-[var(--ac-surface)] hover:bg-[var(--ac-bg-soft)]'}`}>{item === 'all' ? text('الكل', 'All') : item.toUpperCase()}</button>
                    ))}
                    <span className="mx-1 h-5 w-px bg-[var(--ac-line)]" />
                    {(['free', 'once', 'subscription'] as const).map(type => {
                        const on = billing.includes(type);

                        return <button key={type} type="button" onClick={() => setBilling(on ? billing.filter(item => item !== type) : [...billing, type])} className={`inline-flex min-h-9 items-center rounded-full border px-3.5 text-sm font-medium transition ${on ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]' : 'border-[var(--ac-line)] bg-[var(--ac-surface)] hover:bg-[var(--ac-bg-soft)]'}`}>{ar ? BILLING_LABELS[type][0] : BILLING_LABELS[type][1]}</button>;
                    })}
                    {filtering && <button type="button" className="inline-flex items-center gap-1 text-sm font-semibold text-[var(--ac-accent)]" onClick={() => { setBilling([]); setSystem('all'); setQuery(''); }}><RefreshCw size={13} />{text('إعادة الضبط', 'Reset')}</button>}
                </div>

                {loading ? <p className="p-10 text-center text-[var(--ac-muted)]">…</p> : filtering ? (
                    <section>
                        <div className="mb-2 flex items-center justify-between"><h2 className="text-base font-bold">{text('النتائج', 'Results')} ({visible.length})</h2></div>
                        {visible.length === 0
                            ? <div className={`${card} p-10 text-center`}><Search size={30} className="mx-auto text-[var(--ac-muted)]" /><h3 className="mt-2 font-bold">{text('لا توجد أدوات مطابقة', 'No tools match')}</h3><p className="text-sm text-[var(--ac-muted)]">{text('جرّب كلمة أخرى أو أعد ضبط التصفية.', 'Try another word or reset the filters.')}</p></div>
                            : <div className="grid gap-x-3 gap-y-0.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{visible.map(compactItem)}</div>}
                    </section>
                ) : (
                    <section>
                        <h2 className="mb-1.5 text-base font-bold">{text('كل الأدوات', 'All tools')} <span className="text-sm font-medium text-[var(--ac-muted)]">({popular.length})</span></h2>
                        <div className="grid gap-x-3 gap-y-0.5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">{popular.map(compactItem)}</div>
                    </section>
                )}
            </>
        );
    }

    function mineView() {
        const rows = mine;

        return (
            <>
                <h1 className="text-3xl font-bold text-[var(--ac-text)]">{text('أدواتي', 'My tools')}</h1>
                <p className="mb-4 mt-1 text-[var(--ac-muted)]">{text('أدر الأدوات المثبّتة والاشتراكات والتحديثات.', 'Manage installed tools, subscriptions and updates.')}</p>
                <div className="grid gap-4 sm:grid-cols-3">
                    {([[text('مثبّتة', 'Installed'), mine.length], [text('اشتراكات نشطة', 'Active subscriptions'), activeSubscriptions], [text('تحديثات متاحة', 'Updates available'), updates]] as const).map(([label, count]) => (
                        <div key={label} className={`${card} p-5`}>
                            <span className="text-sm text-[var(--ac-muted)]">{label}</span>
                            <b className="mt-1 block text-3xl font-semibold leading-none tabular-nums">{count}</b>
                        </div>
                    ))}
                </div>
                <div className={`${card} mt-5 overflow-x-auto p-1.5`}>
                    {rows.length === 0 ? (
                        <p className="p-9 text-center text-[var(--ac-muted)]">{text('لم تفعّل أي أداة بعد.', 'You have not turned on any tool yet.')} <button type="button" className={`${secondary} ms-2 !min-h-9`} onClick={() => setView('discover')}>{text('تصفح المتجر', 'Browse marketplace')}</button></p>
                    ) : (
                        <table className="w-full border-collapse text-sm">
                            <thead><tr>{[text('الأداة', 'Tool'), text('الحالة', 'Status'), text('الخطة', 'Plan'), text('التجديد', 'Renewal'), text('الإصدار', 'Version'), ''].map((heading, index) => <th key={index} className="whitespace-nowrap border-b border-[var(--ac-line)] px-3 py-2.5 text-start text-xs font-semibold text-[var(--ac-muted)]">{heading}</th>)}</tr></thead>
                            <tbody>
                                {rows.map(tool => {
                                    const item = tool.installation!;
                                    const plan = tool.plans.find(entry => entry.key === item.plan_key);

                                    return (
                                        <tr key={tool.id} className="border-b border-[var(--ac-line)] last:border-0">
                                            <td className="px-3 py-3"><div className="flex items-center gap-3"><Icon tool={tool} size={38} /><div><b>{name(tool)}</b><div className="text-xs text-[var(--ac-muted)]">{tool.systems.map(entry => entry.toUpperCase()).join(' · ')}</div></div></div></td>
                                            <td className="px-3 py-3"><span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${item.usable && item.enabled ? 'bg-emerald-500/10 text-emerald-600' : 'bg-[var(--ac-accent-soft)] text-[var(--ac-muted)]'}`}>{statusLabel(item)}</span></td>
                                            <td className="px-3 py-3"><b>{plan ? name(plan) : '—'}</b></td>
                                            <td className="px-3 py-3 text-sm">{item.renews_at ? new Date(item.renews_at).toLocaleDateString(ar ? 'ar' : 'en') : '—'}{item.renews_at && ! item.auto_renew && <div className="text-xs text-red-600">{text('تم إلغاء التجديد', 'Renewal cancelled')}</div>}</td>
                                            <td className="px-3 py-3">v{item.version}{item.update_available && <span className="ms-2 rounded-full bg-[var(--ac-accent-soft)] px-2 py-0.5 text-xs font-semibold text-[var(--ac-accent)]">{text('تحديث متاح', 'Update')}</span>}</td>
                                            <td className="px-3 py-3"><div className="flex gap-2">{item.usable && item.enabled && <a href={`/app/marketplace/open/${item.id}`} className={`${primary} !min-h-9 !px-3`}>{text('فتح', 'Open')}</a>}<button type="button" className={`${secondary} !min-h-9 !px-3`} onClick={() => openTool(tool)}>{text('إدارة', 'Manage')}</button></div></td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    )}
                </div>
            </>
        );
    }

    /** Tells the customer exactly why a tool is locked and what to do: which plan it needs, what they are on now, and a way to upgrade. */
    function lockNotice(tool: Tool, installed: boolean) {
        const byPlan = tool.lock_reason === 'plans';
        const needed = tool.required_plans.join(ar ? ' أو ' : ' or ');
        const current = tool.current_plan ?? text('بدون خطة', 'no plan');
        const title = installed
            ? text('تم إيقاف هذه الأداة', 'This tool has been turned off')
            : byPlan ? text('هذه الأداة تتطلب ترقية اشتراكك', 'This tool needs a plan upgrade') : text('هذه الأداة غير متاحة لمساحة عملك', 'This tool is not available for your workspace');
        const body = byPlan
            ? installed
                ? text(`الأداة غير متوفرة في خطتك الحالية (${current}) وتتوفر لمشتركي ${needed} فقط. رقِّ اشتراكك إلى ${needed} لتعود للعمل، وتبقى إعداداتك كما هي.`, `It is not included in your current plan (${current}) and is only for ${needed} subscribers. Upgrade to ${needed} to turn it back on; your settings are kept.`)
                : text(`هذه الأداة متاحة لمشتركي ${needed} فقط، واشتراكك الحالي ${current}. رقِّ اشتراكك إلى ${needed} لتتمكن من تثبيتها واستخدامها.`, `This tool is only for ${needed} subscribers and you are on ${current}. Upgrade to ${needed} to install and use it.`)
            : text('هذه الأداة مخصصة لمساحات عمل محددة. تواصل معنا لطلب الوصول إليها.', 'This tool is reserved for specific workspaces. Contact us to request access.');

        return (
            <div className="rounded-[10px] border border-amber-500/40 bg-amber-500/10 p-4 text-sm text-[var(--ac-text)]">
                <p className="flex items-center gap-2 font-bold"><Lock size={16} />{title}</p>
                <p className="mt-1.5 leading-6">{body}</p>
                {byPlan && <a href="/app/billing" className={`${primary} mt-3`}>{text('ترقية الاشتراك', 'Upgrade subscription')}</a>}
            </div>
        );
    }

    function detailsView(tool: Tool) {
        const plan = tool.plans.find(entry => entry.key === (chosen ?? install?.plan_key)) ?? tool.plans.find(entry => entry.billing_type !== 'free') ?? tool.plans[0];
        const current = install?.plan_key === plan?.key;
        const pending = install?.requested_plan_key === plan?.key;
        const paidPlan = plan && plan.billing_type !== 'free' && ! (plan.billing_type === 'subscription' && plan.trial_days > 0 && ! install);
        const offersYearly = tool.plans.some(entry => entry.yearly_minor > 0);

        return (
            <>
                <button type="button" className={`${secondary} !min-h-9`} onClick={() => setView('discover')}><ArrowLeft size={14} className="rtl:rotate-180" />{text('العودة للمتجر', 'Back to marketplace')}</button>
                {message && <p role="status" className="mb-3 rounded-[10px] bg-[var(--ac-accent-soft)] px-4 py-2.5 text-sm font-semibold text-[var(--ac-accent)]">{message}</p>}
                <div className="mt-5 grid items-start gap-10 lg:grid-cols-[280px_minmax(0,1fr)]">
                    <div className="space-y-5 lg:sticky lg:top-6">
                <div className="flex items-center gap-3">
                    <Icon tool={tool} size={64} />
                    <div>
                        <h1 className="text-xl font-bold text-[var(--ac-text)]">{name(tool)}</h1>
                        <div className="mt-1.5 flex flex-wrap items-center gap-2 text-sm text-[var(--ac-muted)]"><span className="inline-flex items-center gap-1 rounded-full bg-[var(--ac-accent-soft)] px-2.5 py-0.5 text-xs font-semibold text-[var(--ac-accent)]"><ShieldCheck size={13} />{text('ناشر موثّق', 'Verified publisher')}</span><span>{tool.systems.map(entry => entry.toUpperCase()).join(' · ')}</span><span>· v{tool.version}</span></div>
                    </div>
                </div>
                        <dl className="divide-y divide-[var(--ac-line)] border-y border-[var(--ac-line)] text-sm">
                            <div className="py-2.5"><dt className="text-xs text-[var(--ac-muted)]">{text('التسعير', 'Pricing')}</dt><dd className="mt-0.5 font-semibold">{fromPrice(tool)}</dd></div>
                            <div className="py-2.5"><dt className="text-xs text-[var(--ac-muted)]">{text('الأنظمة', 'Systems')}</dt><dd className="mt-0.5 font-semibold">{tool.systems.map(entry => entry.toUpperCase()).join(' · ')}</dd></div>
                            <div className="py-2.5"><dt className="text-xs text-[var(--ac-muted)]">{text('الإصدار', 'Version')}</dt><dd className="mt-0.5 font-semibold">v{tool.version}</dd></div>
                            {install && <div className="py-2.5"><dt className="text-xs text-[var(--ac-muted)]">{text('الحالة', 'Status')}</dt><dd className="mt-0.5 font-semibold">{statusLabel(install)}</dd></div>}
                        </dl>
                        {install?.usable && install.enabled
                            ? <a href={`/app/marketplace/open/${install.id}`} className={`${primary} w-full`}>{text('فتح الأداة', 'Open tool')}</a>
                            : <a href="#pricing" className={`${primary} w-full`}>{install ? text('إدارة الاشتراك', 'Manage') : text('تثبيت', 'Install')}</a>}
                    </div>
                    <div className="min-w-0 space-y-10">
                        <div><p className="max-w-3xl leading-7 text-[var(--ac-muted)]">{description(tool)}</p></div>
                    <div>
                            <section className={`${card} p-5`}>
                                <h3 className="mb-3 font-bold">{text('ما الذي تحصل عليه', "What's included")}</h3>
                                {tool.features.map(feature => <div key={feature.key} className="flex items-start gap-2 py-1 text-sm"><Check size={16} className="mt-0.5 text-emerald-600" />{name(feature)}</div>)}

                                <h3 className="mb-2 mt-5 font-bold">{text('أين ستجد هذه الأداة', 'Where you will find it')}</h3>
                                <ul className="space-y-1.5 text-sm">
                                    <li className="flex items-center justify-between gap-2 rounded-[10px] border border-[var(--ac-line)] px-3 py-2"><span>{text('صفحتها الخاصة (المتجر ← أدواتي ← فتح)', 'Its own page (Marketplace → My tools → Open)')}</span>{install?.usable && install.enabled && <a href={`/app/marketplace/open/${install.id}`} className="font-semibold text-[var(--ac-accent)]">{text('افتح', 'Open')}</a>}</li>
                                    {tool.placements.map(place => <li key={place.slot} className="flex items-center justify-between gap-2 rounded-[10px] border border-[var(--ac-line)] px-3 py-2"><span>{text(place.where_ar, place.where_en)}</span>{install?.usable && install.enabled && <a href={place.path} className="font-semibold text-[var(--ac-accent)]">{text('اذهب', 'Go')}</a>}</li>)}
                                </ul>
                                {tool.placements.length === 0 && <p className="mt-2 text-xs text-[var(--ac-muted)]">{text('هذه الأداة تعمل في صفحتها الخاصة فقط حالياً.', 'This tool currently works on its own page only.')}</p>}
                            </section>
                    </div>
                    <div>
                    <section id="pricing" className={`${card} p-5`}>
                        {install && (
                            <div className="mb-4 rounded-[10px] bg-emerald-500/10 p-3 text-sm text-[var(--ac-text)]">
                                <p className="flex items-center gap-2 font-semibold"><Check size={16} />{statusLabel(install)} · v{install.version}</p>
                                {install.trial_ends_at && <p className="mt-1 text-xs">{text('تنتهي التجربة', 'Trial ends')}: {new Date(install.trial_ends_at).toLocaleDateString(ar ? 'ar' : 'en')}</p>}
                                {install.renews_at && ! install.trial_ends_at && <p className="mt-1 text-xs">{install.auto_renew ? text('التجديد', 'Renews') : text('ينتهي في (ملغى)', 'Ends on (cancelled)')}: {new Date(install.renews_at).toLocaleDateString(ar ? 'ar' : 'en')}</p>}
                            </div>
                        )}

                        {install && (
                            <div className="mb-4 flex flex-wrap gap-2">
                                {install.usable && install.enabled && <a href={`/app/marketplace/open/${install.id}`} className={`${primary} flex-1`}>{text('فتح الأداة', 'Open tool')}</a>}
                                <button type="button" disabled={busy} className={secondary} onClick={() => void run(() => apiRequest(`/api/marketplace/installations/${install.id}/enabled`, { method: 'PUT', body: JSON.stringify({ enabled: ! install.enabled }) }), install.enabled ? text('تم إيقاف الأداة', 'Tool turned off') : text('تم تشغيل الأداة', 'Tool turned on'))}>{install.enabled ? text('تعطيل', 'Disable') : text('تفعيل', 'Enable')}</button>
                                {install.renews_at && ! install.trial_ends_at && <button type="button" disabled={busy} className={secondary} onClick={async () => { if (! install.auto_renew || (await requestConfirmation(text('إلغاء الاشتراك؟ تبقى الأداة تعمل حتى نهاية الفترة المدفوعة ثم تتوقف.', 'Cancel the subscription? The tool keeps working until the paid period ends.')))) void run(() => apiRequest(`/api/marketplace/installations/${install.id}/auto-renew`, { method: 'PUT', body: JSON.stringify({ auto_renew: ! install.auto_renew }) }), install.auto_renew ? text('تم إلغاء الاشتراك', 'Subscription cancelled') : text('تمت إعادة تفعيل الاشتراك', 'Subscription resumed')); }}>{install.auto_renew ? text('إلغاء الاشتراك', 'Cancel subscription') : text('إعادة تفعيل الاشتراك', 'Resume subscription')}</button>}
                                {install.update_available && <button type="button" disabled={busy} className={primary} onClick={() => void run(() => apiRequest(`/api/marketplace/installations/${install.id}/update`, { method: 'POST' }), text('تم التحديث', 'Updated'))}>{text(`تحديث إلى v${tool.version}`, `Update to v${tool.version}`)}</button>}
                                <button type="button" disabled={busy} className={`${secondary} hover:!border-red-400 hover:!text-red-600`} onClick={async () => { if ((await requestConfirmation(text('إلغاء تثبيت الأداة؟', 'Uninstall this tool?')))) void run(async () => { await apiRequest(`/api/marketplace/installations/${install.id}`, { method: 'DELETE' }); setView('discover'); }, text('تم الإلغاء', 'Uninstalled')); }}>{text('إلغاء التثبيت', 'Uninstall')}</button>
                            </div>
                        )}

                        {tool.locked ? (
                            lockNotice(tool, install !== null)) : plan && (
                            <>
                                <h3 className="mb-3 font-bold">{text('اختر خطة', 'Choose a plan')}</h3>
                                {tool.plans.map(entry => (
                                    <button key={entry.key} type="button" onClick={() => setChosen(entry.key)} className={`mb-2 flex w-full items-start gap-3 rounded-xl border-[1.5px] p-3 text-start transition ${entry.key === plan.key ? 'border-[var(--ac-accent)] bg-[var(--ac-accent-soft)]' : 'border-[var(--ac-line)] bg-[var(--ac-surface)] hover:border-[var(--ac-accent)]'}`}>
                                        <span className={`mt-1 grid size-[18px] flex-none place-items-center rounded-full border-2 ${entry.key === plan.key ? 'border-[var(--ac-accent)]' : 'border-[var(--ac-muted)]'}`}>{entry.key === plan.key && <span className="size-2 rounded-full bg-[var(--ac-accent)]" />}</span>
                                        <span className="min-w-0 flex-1">
                                            <span className="flex flex-wrap items-center gap-1.5"><b>{name(entry)}</b><span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${BILLING_LABELS[entry.billing_type][2]}`}>{ar ? BILLING_LABELS[entry.billing_type][0] : BILLING_LABELS[entry.billing_type][1]}</span>{entry.billing_type === 'subscription' && entry.trial_days > 0 && ! install && <span className="rounded-full bg-emerald-500/10 px-2 py-0.5 text-xs font-semibold text-emerald-600">{text(`تجربة ${entry.trial_days} يوم`, `${entry.trial_days}-day trial`)}</span>}</span>
                                            <span className="mt-0.5 block text-sm text-[var(--ac-muted)]">{priceOf(entry, tool.currency, cycle)} · {entry.feature_keys.length}/{tool.features.length} {text('ميزة', 'features')}</span>
                                            <span className="mt-2 grid gap-1">{tool.features.map(feature => entry.feature_keys.includes(feature.key) ? <span key={feature.key} className="inline-flex items-center gap-1.5 text-xs"><Check size={13} className="text-emerald-600" />{name(feature)}</span> : <span key={feature.key} className="inline-flex items-center gap-1.5 text-xs text-[var(--ac-muted)]"><Lock size={12} />{name(feature)}</span>)}</span>
                                        </span>
                                    </button>
                                ))}

                                {plan.billing_type === 'subscription' && offersYearly && (
                                    <div className="my-2 flex rounded-[10px] bg-[var(--ac-accent-soft)] p-1">
                                        {(['monthly', 'yearly'] as const).map(key => <button key={key} type="button" onClick={() => setCycle(key)} className={`min-h-9 flex-1 rounded-lg text-sm font-semibold ${cycle === key ? 'bg-[var(--ac-surface)] text-[var(--ac-accent)] shadow-sm' : 'text-[var(--ac-muted)]'}`}>{key === 'monthly' ? text('شهري', 'Monthly') : text('سنوي', 'Annual')}</button>)}
                                    </div>
                                )}

                                <p className="mt-3 text-[28px] font-bold leading-tight">{priceOf(plan, tool.currency, cycle)}</p>

                                {paidPlan && ! current && (
                                    <div className="mt-3 rounded-[10px] border border-[var(--ac-line)] p-3">
                                        <p className="text-sm font-semibold">{text('طريقة الدفع', 'Payment method')}</p>
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            <button type="button" className={payMethod === 'manual' ? primary : secondary} onClick={() => setPayMethod('manual')}>{text('تحويل / دفع يدوي', 'Bank transfer / manual')}</button>
                                            {cardAvailable && <button type="button" className={payMethod === 'card' ? primary : secondary} onClick={() => setPayMethod('card')}>{text('بطاقة (Stripe)', 'Card (Stripe)')}</button>}
                                        </div>
                                        {payMethod === 'manual' ? (
                                            <div className="mt-3 grid gap-2">
                                                <input value={reference} maxLength={120} onChange={event => setReference(event.target.value)} placeholder={text('رقم الحوالة / المرجع', 'Transfer reference')} className={field} />
                                                <input value={notes} maxLength={1000} onChange={event => setNotes(event.target.value)} placeholder={text('ملاحظات (اختياري)', 'Notes (optional)')} className={field} />
                                                <p className="text-xs text-[var(--ac-muted)]">{text('تُفعَّل الخطة بعد تأكيد الدفع من فريقنا.', 'The plan turns on after our team confirms the payment.')}</p>
                                            </div>
                                        ) : <p className="mt-2 text-xs text-[var(--ac-muted)]">{text('ستُحوَّل إلى صفحة الدفع الآمنة، وتُفعَّل الخطة تلقائياً فور نجاح الدفع.', 'You will be sent to the secure payment page; the plan turns on automatically once the payment succeeds.')}</p>}
                                    </div>
                                )}

                                <button type="button" disabled={busy || current || pending} className={`${primary} mt-4 min-h-12 w-full`} onClick={() => void subscribe(tool, plan)}>
                                    {current ? text('خطتك الحالية', 'Current plan') : pending ? text('بانتظار التأكيد', 'Awaiting confirmation') : plan.billing_type === 'free' ? (install ? text('التحويل للخطة المجانية', 'Switch to free') : text('ثبّت مجاناً', 'Install free')) : plan.billing_type === 'subscription' && plan.trial_days > 0 && ! install ? text('ابدأ التجربة المجانية', 'Start free trial') : plan.billing_type === 'once' ? text('اشترِ وثبّت', 'Buy & install') : text('ثبّت واشترك', 'Install & subscribe')}
                                </button>
                            </>
                        )}
                    </section>
                    </div>
                    <div>
                            <section className={`${card} overflow-x-auto p-5`}>
                                <h3 className="mb-3 font-bold">{text('أي ميزة تأتي مع أي خطة', 'Which features come with which plan')}</h3>
                                <table className="w-full border-collapse text-sm">
                                    <thead><tr><th className="border-b border-[var(--ac-line)] px-3 py-2.5 text-start text-xs font-semibold text-[var(--ac-muted)]">{text('الميزة', 'Feature')}</th>{tool.plans.map(entry => <th key={entry.key} className="border-b border-[var(--ac-line)] px-3 py-2.5 text-center text-xs font-semibold text-[var(--ac-muted)]">{name(entry)}<div className="font-normal">{priceOf(entry, tool.currency, 'monthly')}</div></th>)}</tr></thead>
                                    <tbody>{tool.features.map(feature => <tr key={feature.key}><td className="border-b border-[var(--ac-line)] px-3 py-3">{name(feature)}</td>{tool.plans.map(entry => <td key={entry.key} className="border-b border-[var(--ac-line)] px-3 py-3 text-center">{entry.feature_keys.includes(feature.key) ? <Check size={18} className="mx-auto text-emerald-600" /> : <span className="text-[var(--ac-muted)]">—</span>}</td>)}</tr>)}</tbody>
                                </table>
                            </section>
                    </div>
                    <div>
                            <section className={`${card} p-5`}><h3 className="mb-4 font-bold">{text('طريقة الاستخدام', 'How to use')}</h3><ToolHelp help={tool.help} /></section>
                    </div>
                    <div>
                            <section className={`${card} p-5`}>
                                <h3 className="font-bold">{text('ماذا تستطيع هذه الأداة أن تفعل في بياناتك', 'What this tool can do with your data')}</h3>
                                <p className="mb-3 mt-1 text-sm text-[var(--ac-muted)]">{text('الأداة تعمل في بيئة معزولة، ولا تصل إلا لما هو مكتوب هنا، وبحسب صلاحيات المستخدم الذي يفتحها.', 'The tool runs in an isolated environment and can only reach what is listed here, limited by the permissions of the person opening it.')}</p>
                                {tool.permissions.length === 0 ? <p className="text-sm">{text('لا تطلب أي صلاحية على بياناتك.', 'It asks for no access to your data.')}</p> : tool.permissions.map(key => {
                                    const info = PERMISSION_LABELS[key];

                                    return <div key={key} className="flex items-center justify-between gap-3 border-b border-[var(--ac-line)] py-3 text-sm last:border-0"><span className="flex items-center gap-2"><ShieldCheck size={16} className="text-[var(--ac-accent)]" />{info ? text(info.ar, info.en) : key}</span><span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${info?.write ? 'bg-amber-500/10 text-amber-600' : 'bg-emerald-500/10 text-emerald-600'}`}>{info?.write ? text('كتابة', 'Write') : text('قراءة فقط', 'Read only')}</span></div>;
                                })}
                            </section>
                    </div>
                    <div>
                            <section className={`${card} p-5`}>
                                <h3 className="mb-3 font-bold">{text('سجل التغييرات', 'Changelog')}</h3>
                                {tool.changelog.length === 0 ? <p className="text-sm text-[var(--ac-muted)]">{text('لا توجد إصدارات منشورة بعد.', 'No published versions yet.')}</p> : tool.changelog.map(entry => (
                                    <div key={entry.version} className="border-b border-[var(--ac-line)] py-3 last:border-0">
                                        <p className="flex items-center gap-2 text-sm font-bold">v{entry.version}{entry.current && <span className="rounded-full bg-[var(--ac-accent-soft)] px-2 py-0.5 text-xs font-semibold text-[var(--ac-accent)]">{text('الحالي', 'Current')}</span>}<span className="font-normal text-[var(--ac-muted)]">{entry.published_at}</span></p>
                                        {entry.notes && <p className="mt-1 whitespace-pre-line text-sm text-[var(--ac-muted)]">{entry.notes}</p>}
                                    </div>
                                ))}
                            </section>
                    </div>
                    </div>
                </div>
            </>
        );
    }

    return (
        <AppShell>
            <Head title={text('متجر الأدوات', 'Tools marketplace')} />
            <main dir={ar ? 'rtl' : 'ltr'} className="mx-auto w-full max-w-[1280px] px-3 py-6 sm:px-5 lg:px-8">
                <nav className="mb-5 flex items-center gap-2" aria-label={text('المتجر', 'Marketplace')}>
                    <span className="grid size-10 place-items-center rounded-xl bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]"><Store size={18} /></span>
                    {([['discover', text('المتجر', 'Marketplace')], ['mine', text('أدواتي', 'My tools')]] as const).map(([key, label]) => (
                        <button key={key} type="button" onClick={() => { setView(key); setMessage(''); }} className={`inline-flex min-h-10 items-center rounded-[10px] px-4 text-sm font-semibold transition ${(view === key || (view === 'details' && key === 'discover')) ? 'bg-[var(--ac-accent-soft)] text-[var(--ac-accent)]' : 'text-[var(--ac-muted)] hover:bg-[var(--ac-accent-soft)]'}`}>{label}{key === 'mine' && mine.length > 0 && <span className="ms-2 rounded-full bg-[var(--ac-surface)] px-2 text-xs">{mine.length}</span>}{key === 'mine' && updates > 0 && <span aria-label={text('تحديثات متاحة', 'Updates available')} className="ms-1.5 grid min-w-[18px] place-items-center rounded-full bg-red-500 px-1 text-[10px] font-bold leading-[18px] text-white">{updates}</span>}</button>
                    ))}
                </nav>

                {message && view !== 'details' && <p role="status" className="mb-3 rounded-[10px] bg-[var(--ac-accent-soft)] px-4 py-2.5 text-sm font-semibold text-[var(--ac-accent)]">{message}</p>}

                {view === 'details' ? (open ? detailsView(open) : <p className="p-10 text-center text-[var(--ac-muted)]">{loading ? '…' : text('الأداة غير موجودة.', 'Tool not found.')}</p>) : view === 'mine' ? mineView() : discoverView()}
            </main>
        </AppShell>
    );
}
