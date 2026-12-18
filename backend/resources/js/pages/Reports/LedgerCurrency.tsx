import { useLocale } from '@/lib/i18n';

export function LedgerCurrency({currency, currencies, base, onChange}: {currency:string;currencies:string[];base:string;onChange:(value:string)=>void}) {
    const ar = useLocale() === 'ar';
    const text = (a:string,e:string)=>ar?a:e;
    return <div className="mt-4 flex flex-wrap items-center gap-3">
        <label className="flex items-center gap-2 text-sm">{text('عملة القيود','Ledger currency')}
            <select aria-label={text('عملة القيود','Ledger currency')} value={currency} onChange={e=>onChange(e.target.value)} className="rounded-lg border border-[var(--ac-line)] bg-[var(--ac-surface)] px-3 py-2">
                {[...new Set([base,...currencies,currency])].map(code=><option key={code} value={code}>{code}{code===base?' · '+text('عملة المؤسسة','Workspace currency'):''}</option>)}
            </select>
        </label>
        <p className="text-xs text-[var(--ac-text-muted)]">{text('الأرقام بعملة القيد المختارة فقط؛ ليست قوائم موحدة ولا تحويل عملات.','Figures are in the selected posting currency only; no consolidation or FX conversion.')}</p>
    </div>;
}
