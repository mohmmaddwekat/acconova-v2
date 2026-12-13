import { Select } from '@/components/ui/Select';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';

type Kind = 'prefix' | 'date' | 'delimiter' | 'digits' | 'text';
type Part = { id: number; kind: Kind; value: string };

export type SerialRow = {
    /** Settings key that stores the pattern, for example invoice_number_pattern. */
    patternKey: string;
    label: string;
    prefix: string;
    sequence: number;
    pattern: string;
};

const DATES = ['YYYY', 'YY', 'MM', 'DD'];
const MAX_PARTS = 8;
const control =
    'h-10 w-full rounded-[11px] border border-[var(--acs-line)] bg-[var(--acs-control)] px-3 text-xs text-[var(--acs-text)] outline-none transition focus:border-[var(--acs-accent)]';

let counter = 0;
const part = (kind: Kind, value: string): Part => ({ id: ++counter, kind, value });

/**
 * The builder only writes the same pattern string the numbering already reads ({PREFIX}, {YYYY}, {SEQ:4}...), so it
 * owns no data of its own: take the screen away and every pattern, prefix and number keeps working as before.
 */
export function parsePattern(pattern: string): Part[] {
    const tokens = pattern.match(/\{[A-Z]+(?::\d+)?\}|[^{]+/g) ?? [];

    return tokens.map(token => {
        if (token === '{PREFIX}') return part('prefix', '');

        const date = DATES.find(item => token === `{${item}}`);

        if (date) return part('date', date);

        const digits = token.match(/^\{SEQ(?::(\d{1,2}))?\}$/);

        if (digits) return part('digits', String(Math.min(12, Math.max(1, Number(digits[1] ?? 1)))));

        return token === '-' || token === '_' ? part('delimiter', token) : part('text', token.replace(/[^A-Za-z0-9]/g, ''));
    });
}

export function buildPattern(parts: Part[]): string {
    return parts.map(item => {
        if (item.kind === 'prefix') return '{PREFIX}';
        if (item.kind === 'date') return `{${item.value}}`;
        if (item.kind === 'digits') return `{SEQ:${item.value}}`;

        return item.value;
    }).join('');
}

function render(parts: Part[], prefix: string, sequence: number): string {
    const now = new Date();
    const year = String(now.getFullYear());
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return parts.map(item => {
        if (item.kind === 'prefix') return prefix;
        if (item.kind === 'date') return ({ YYYY: year, YY: year.slice(-2), MM: month, DD: day } as Record<string, string>)[item.value] ?? '';
        if (item.kind === 'digits') return String(sequence).padStart(Number(item.value), '0');

        return item.value;
    }).join('');
}

export function SerialNumberBuilder({ ar, rows, onPattern, onPrefix }: {
    ar: boolean;
    rows: SerialRow[];
    onPattern: (patternKey: string, pattern: string) => void;
    onPrefix: (patternKey: string, prefix: string) => void;
}) {
    const text = (arabic: string, english: string): string => (ar ? arabic : english);
    const [active, setActive] = useState(rows[0]?.patternKey ?? '');
    const row = rows.find(item => item.patternKey === active) ?? rows[0];
    const [parts, setParts] = useState<Part[]>(() => parsePattern(row?.pattern ?? ''));

    useEffect(() => {
        if (row && buildPattern(parts) !== row.pattern) setParts(parsePattern(row.pattern));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [row?.patternKey, row?.pattern]);

    if (! row) return null;

    const digitsCount = parts.filter(item => item.kind === 'digits').length;
    const valid = digitsCount === 1 && parts.length > 0;
    const pattern = buildPattern(parts);

    function change(next: Part[]): void {
        setParts(next);

        if (next.filter(item => item.kind === 'digits').length === 1) onPattern(row.patternKey, buildPattern(next));
    }

    function patch(id: number, value: Partial<Part>): void {
        change(parts.map(item => item.id === id ? { ...item, ...value } : item));
    }

    function move(index: number, by: -1 | 1): void {
        const next = [...parts];
        const target = index + by;

        if (target < 0 || target >= next.length) return;

        [next[index], next[target]] = [next[target], next[index]];
        change(next);
    }

    const kindLabel: Record<Kind, string> = {
        prefix: text('البادئة', 'Prefix'),
        date: text('التاريخ', 'Date'),
        delimiter: text('فاصل', 'Delimiter'),
        digits: text('الرقم المتسلسل', 'Running number'),
        text: text('نص ثابت', 'Fixed text'),
    };
    const dateLabel: Record<string, string> = { YYYY: text('السنة 2026', 'Year 2026'), YY: text('السنة 26', 'Year 26'), MM: text('الشهر 07', 'Month 07'), DD: text('اليوم 09', 'Day 09') };

    return (
        <div className="space-y-4">
            <div role="tablist" className="flex flex-wrap gap-1 border-b border-[var(--acs-line-soft)]">
                {rows.map(item => (
                    <button key={item.patternKey} type="button" role="tab" aria-selected={item.patternKey === row.patternKey} onClick={() => setActive(item.patternKey)} className={`-mb-px border-b-2 px-3 py-2 text-xs font-bold transition ${item.patternKey === row.patternKey ? 'border-[var(--acs-accent)] text-[var(--acs-accent)]' : 'border-transparent text-[var(--acs-text-muted)] hover:text-[var(--acs-text)]'}`}>{item.label}</button>
                ))}
            </div>

            <div className="rounded-[12px] bg-[var(--acs-surface-soft)] px-4 py-3">
                <p className="text-[11px] font-semibold text-[var(--acs-text-muted)]">{text('معاينة الرقم القادم', 'Next number preview')}</p>
                <p className="mt-1 break-all text-lg font-bold tabular-nums text-[var(--acs-text)]" dir="ltr">{valid ? render(parts, row.prefix, row.sequence) : '-'}</p>
            </div>

            <ul className="space-y-2">
                {parts.map((item, index) => (
                    <li key={item.id} className="grid grid-cols-[auto_1fr_1fr_auto] items-center gap-2">
                        <span className="flex flex-col">
                            <button type="button" aria-label={text('أعلى', 'Move up')} disabled={index === 0} onClick={() => move(index, -1)} className="grid size-5 place-items-center rounded text-[var(--acs-text-muted)] hover:text-[var(--acs-text)] disabled:opacity-30"><ArrowUp size={13} /></button>
                            <button type="button" aria-label={text('أسفل', 'Move down')} disabled={index === parts.length - 1} onClick={() => move(index, 1)} className="grid size-5 place-items-center rounded text-[var(--acs-text-muted)] hover:text-[var(--acs-text)] disabled:opacity-30"><ArrowDown size={13} /></button>
                        </span>
                        <Select className={control} value={item.kind} onChange={event => {
                            const kind = event.target.value as Kind;
                            patch(item.id, { kind, value: kind === 'date' ? 'YYYY' : kind === 'delimiter' ? '-' : kind === 'digits' ? '4' : kind === 'text' ? 'X' : '' });
                        }}>
                            {(Object.keys(kindLabel) as Kind[]).map(kind => <option key={kind} value={kind}>{kindLabel[kind]}</option>)}
                        </Select>
                        {item.kind === 'prefix' && <input className={control} dir="ltr" maxLength={16} aria-label={kindLabel.prefix} value={row.prefix} onChange={event => onPrefix(row.patternKey, event.target.value.toUpperCase().replace(/[^A-Z0-9_-]/g, ''))} />}
                        {item.kind === 'date' && <Select className={control} value={item.value} onChange={event => patch(item.id, { value: event.target.value })}>{DATES.map(date => <option key={date} value={date}>{dateLabel[date]}</option>)}</Select>}
                        {item.kind === 'delimiter' && <Select className={control} value={item.value} onChange={event => patch(item.id, { value: event.target.value })}><option value="-">-</option><option value="_">_</option></Select>}
                        {item.kind === 'digits' && <Select className={control} value={item.value} onChange={event => patch(item.id, { value: event.target.value })}>{Array.from({ length: 12 }, (_, at) => String(at + 1)).map(width => <option key={width} value={width}>{text(`${width} خانات`, `${width} digits`)}</option>)}</Select>}
                        {item.kind === 'text' && <input className={control} dir="ltr" maxLength={12} aria-label={kindLabel.text} value={item.value} onChange={event => patch(item.id, { value: event.target.value.replace(/[^A-Za-z0-9]/g, '') })} />}
                        <button type="button" aria-label={text('حذف', 'Remove')} onClick={() => change(parts.filter(other => other.id !== item.id))} className="grid size-8 place-items-center rounded-lg text-[var(--acs-text-muted)] hover:bg-[var(--acs-surface-soft)] hover:text-[var(--acs-text)]"><Trash2 size={15} /></button>
                    </li>
                ))}
            </ul>

            {parts.length < MAX_PARTS && (
                <button type="button" onClick={() => change([...parts, part(digitsCount === 0 ? 'digits' : 'delimiter', digitsCount === 0 ? '4' : '-')])} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-[var(--acs-border,var(--acs-line))] px-3 text-xs font-semibold text-[var(--acs-text)] hover:bg-[var(--acs-surface-soft)]"><Plus size={14} />{text('إضافة مكوّن', 'Add a component')}</button>
            )}

            {! valid && <p role="alert" className="text-[11px] font-semibold text-red-600">{text('يجب أن يحتوي الترقيم على مكوّن "الرقم المتسلسل" واحد بالضبط حتى لا تتكرر الأرقام. لم يُحفظ هذا التغيير.', 'The numbering needs exactly one "Running number" component so numbers never repeat. This change was not saved.')}</p>}

            <p className="text-[11px] leading-5 text-[var(--acs-text-muted)]">{text('النمط المحفوظ', 'Saved pattern')}: <code dir="ltr" className="rounded bg-[var(--acs-surface-soft)] px-1.5 py-0.5">{valid ? pattern : row.pattern}</code> · {text('يطبّق على المستندات الجديدة فقط ولا يغيّر أرقام المستندات الحالية.', 'It applies to new documents only and never renumbers existing ones.')}</p>
        </div>
    );
}
