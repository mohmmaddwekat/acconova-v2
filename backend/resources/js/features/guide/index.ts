import { pagesBySection } from './content/pages';
import { controlSection } from './content/control';
import { financeSection } from './content/finance';
import { b } from './content/helpers';
import { inventorySection } from './content/inventory';
import { peopleSection } from './content/people';
import { reportsSection } from './content/reports';
import { salesSection } from './content/sales';
import { startSection } from './content/start';
import { teamSection } from './content/team';
import { toolsSection } from './content/tools';
import type { Bilingual, GuideEntry, GuideSection } from './types';

export type { Bilingual, GuideAudience, GuideEntry, GuideSection } from './types';

/** Every entry, regardless of the file it is written in. */
const tutorials: GuideEntry[] = [
    startSection,
    salesSection,
    peopleSection,
    inventorySection,
    financeSection,
    reportsSection,
    teamSection,
    toolsSection,
    controlSection,
].flatMap(section => section.entries);
const specific = Object.values(pagesBySection).flat();
const allEntries = [...tutorials, ...specific];

/**
 * How the guide is organised for the reader: sections follow the way a business thinks
 * (sell, buy, stock, money, people, settings) and the side menu. Entries are placed by id.
 */
const layout: { id: string; title: Bilingual; description: Bilingual; entries: string[] }[] = [
    {
        id: 'start',
        title: b('ابدأ من هنا', 'Start here'),
        description: b('الصفحة الرئيسية والإدخال السريع لأي عملية يومية.', 'The home page and quick entry for any daily task.'),
        entries: ['home', 'quick-entry'],
    },
    {
        id: 'sales',
        title: b('المبيعات والتحصيل', 'Sales & collection'),
        description: b('فواتير البيع، عروض الأسعار، المرتجعات، وقبض المبالغ من الزبائن.', 'Sales invoices, quotes, returns, and receiving money from customers.'),
        entries: ['sales-invoice', 'misc-sales', 'sales-documents', 'sales-pipeline', 'receipt', 'returns'],
    },
    {
        id: 'purchases',
        title: b('المشتريات والدفع', 'Purchases & payments'),
        description: b('فواتير الشراء، طلبات وأوامر الشراء، ودفع الموردين والمصاريف.', 'Purchase invoices, requisitions and orders, and paying suppliers and expenses.'),
        entries: ['purchase-invoice', 'purchase-orders', 'payment'],
    },
    {
        id: 'parties',
        title: b('العملاء والموردون', 'Customers & suppliers'),
        description: b('قائمة الناس اللي بتتعامل معهم، ومتابعة ديونهم وعقودهم.', 'The people you deal with, and following up their debts and contracts.'),
        entries: ['parties', 'follow-up', 'contracts-documents'],
    },
    {
        id: 'stock',
        title: b('المنتجات والمخزون', 'Products & inventory'),
        description: b('كتالوج المنتجات، المستودعات، الجرد، التحويلات، والأرقام التسلسلية والدفعات.', 'Product catalogue, warehouses, stock counts, transfers, serial numbers and batches.'),
        entries: ['products', 'inventory-overview', 'inventory-add-warehouse', 'inventory-opening-stock', 'inventory-adjust', 'inventory-transfers', 'inventory-intelligence', 'inventory-serials', 'inventory-batches', 'warranties'],
    },
    {
        id: 'production',
        title: b('الإنتاج', 'Production'),
        description: b('لأصحاب المصانع: تحويل المواد الخام لمنتج جاهز.', 'For factories: turning raw materials into finished goods.'),
        entries: ['production'],
    },
    {
        id: 'finance',
        title: b('المالية والنقد', 'Finance & cash'),
        description: b('خريطة المالية، النثريات، المطابقة البنكية، الموافقات، والضرائب.', 'The finance map, petty cash, bank reconciliation, approvals and taxes.'),
        entries: ['finance-hub', 'petty', 'bank-reconciliation', 'approvals', 'taxes-budgets'],
    },
    {
        id: 'reports',
        title: b('التقارير', 'Reports'),
        description: b('كم ربحت وكم بعت ومين عليه لي، وتقارير المحاسب.', 'How much you earned and sold, who owes you, and accountant reports.'),
        entries: ['reports-home', 'reports-profit', 'reports-receivables', 'reports-stock-cash', 'reports-accountant'],
    },
    {
        id: 'team',
        title: b('الموظفون والفريق', 'Staff & team'),
        description: b('الموظفون والرواتب، الأقسام، المهام، ومراسلة الفريق.', 'Employees and payroll, departments, tasks, and team messaging.'),
        entries: ['staff', 'departments', 'tasks', 'team-messages'],
    },
    {
        id: 'settings',
        title: b('الإعدادات والاشتراك والأمان', 'Settings, subscription & security'),
        description: b('بيانات الشركة، الصلاحيات، كلمة المرور، الإشعارات، والاشتراك.', 'Company details, permissions, password, notifications and subscription.'),
        entries: ['settings', 'roles', 'security', 'notifications', 'billing', 'system-checks'],
    },
    {
        id: 'oversight',
        title: b('الرقابة والتدقيق', 'Oversight & audit'),
        description: b('مين غيّر شو، استرجاع المحذوف، وفحص جودة البيانات.', 'Who changed what, restoring archived records, and checking data quality.'),
        entries: ['audit', 'bulk-actions-log', 'restore-center', 'data-quality'],
    },
    {
        id: 'smart',
        title: b('الذكاء الاصطناعي والأدوات', 'AI & tools'),
        description: b('المساعد الذكي، ربط ChatGPT وClaude، ومتجر الأدوات الإضافية.', 'The AI assistant, connecting ChatGPT and Claude, and the extra tools store.'),
        entries: ['ai-assistant', 'mcp-hub', 'marketplace'],
    },
];

function buildSections(): GuideSection[] {
    const byId = new Map(allEntries.map(entry => [entry.id, entry]));
    const placed = new Set<string>();

    const sections: GuideSection[] = layout
        .map(section => ({
            id: section.id,
            title: section.title,
            description: section.description,
            entries: [...section.entries, ...(pagesBySection[section.id] ?? []).map(entry => entry.id)].flatMap(id => {
                const entry = byId.get(id);

                if (entry) {
                    placed.add(id);
                }

                return entry ? [entry] : [];
            }),
        }))
        .filter(section => section.entries.length > 0);

    const leftovers = allEntries.filter(entry => ! placed.has(entry.id));

    if (leftovers.length > 0) {
        sections.push({ id: 'other', title: b('أخرى', 'Other'), entries: leftovers });
    }

    return sections;
}

export const guideSections: GuideSection[] = buildSections();

function normalizePath(pathname: string): string {
    const clean = pathname.split('?')[0].split('#')[0];

    return clean.length > 1 ? clean.replace(/\/+$/, '') : clean;
}

/** Guide entries explaining the given page: those sharing its longest matching prefix. Empty when none. */
export function findGuideEntries(pathname: string): GuideEntry[] {
    const path = normalizePath(pathname);
    // A literal page such as payments/create wins over payments/{movement}.
    const exact = specific.filter(entry => entry.paths.includes(path + '$'));
    if (exact.length) return exact;
    const segments = path.split('/');
    const details = specific.filter(entry => entry.paths.some(pattern => {
        if (!pattern.includes('{')) return false;
        const parts = pattern.slice(0, -1).split('/');
        return parts.length === segments.length && parts.every((part, i) =>
            part === segments[i] || (part.startsWith('{') && (
                ['{kind}', '{side}'].includes(part) ? !!segments[i] : /^\d+$/.test(segments[i])
            )));
    }));
    if (details.length) return details;
    let best: GuideEntry[] = [];
    let bestLength = -1;

    for (const entry of tutorials) {
        const length = Math.max(-1, ...entry.paths.filter(prefix => prefix.endsWith('$') ? path === prefix.slice(0, -1) : path === prefix || path.startsWith(`${prefix}/`)).map(prefix => prefix.length));

        if (length > bestLength) {
            best = [entry];
            bestLength = length;
        } else if (length === bestLength && length >= 0) {
            best.push(entry);
        }
    }

    return best;
}

function haystack(entry: GuideEntry, locale: 'ar' | 'en'): string {
    const parts: Bilingual[] = [entry.title, entry.benefit, ...entry.steps, ...(entry.tips ?? [])];

    return parts.map(part => part[locale]).join(' ').toLowerCase();
}

/** Sections with only the entries that match the query; an empty query returns everything. */
export function searchGuide(query: string, locale: 'ar' | 'en'): GuideSection[] {
    const needle = query.trim().toLowerCase();

    if (needle === '') {
        return guideSections;
    }

    return guideSections
        .map(section => ({ ...section, entries: section.entries.filter(entry => haystack(entry, locale).includes(needle)) }))
        .filter(section => section.entries.length > 0);
}
