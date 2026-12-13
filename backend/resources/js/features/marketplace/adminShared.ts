export type Check = { status: 'passed' | 'failed' | 'pending'; detail: string };
export type Release = {
    id: number; version: string; status: string; checks: Record<string, Check>; permissions: string[]; notes: string | null;
    package_name: string; package_size: number; previewed: boolean; changelog: { en: string; ar: string }; published_at: string | null; created_at: string | null;
};
export type Feature = { key: string; name_en: string; name_ar: string | null };
export type Plan = {
    key: string; name_en: string; name_ar: string | null; billing_type: 'free' | 'once' | 'subscription';
    monthly: number; yearly: number; once: number; trial_days: number; feature_keys: string[];
};
export type Tool = {
    id: number; slug: string; name_en: string; name_ar: string | null; description_en: string | null; description_ar: string | null;
    systems: string[]; permissions: string[]; currency: string; license_scope: 'workspace' | 'user'; visibility: 'public' | 'private';
    access: 'everyone' | 'selected' | 'plans'; allowed_account_plans: string[]; enabled_placements: { slot: string; position: string }[]; declared_placements: string[]; organizations: { id: number; name: string }[];
    live_release_id: number | null; installs_count: number; features: Feature[]; plans: Plan[]; releases: Release[];
};
export type Pending = { id: number; organization: string | null; tool: string | null; plan_key: string; cycle: string | null; amount_minor: number | null; currency: string | null; method: string | null; reference: string | null; notes: string | null };
export type Options = { systems: string[]; currencies: string[]; permissions: string[]; positions: string[]; placements: Record<string, [string, string, number, string | null, string, string]>; accountPlans: { key: string; name: string }[] };

export const STATUS_LABELS: Record<string, [string, string]> = { draft: ['مسودة', 'Draft'], awaiting: ['بانتظار الاعتماد', 'Awaiting sign-off'], failed: ['فشل الفحص', 'Failed'], ready: ['جاهز للنشر', 'Ready'], live: ['منشور', 'Live'], previous: ['سابق', 'Previous'], rolled_back: ['متراجَع عنه', 'Rolled back'] };

export const card = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900';
export const input = 'min-h-10 w-full rounded-[10px] border border-slate-200 bg-white px-3 text-sm outline-none focus:border-blue-600 dark:border-slate-700 dark:bg-slate-950';
export const primary = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-[10px] bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50';
export const secondary = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-[10px] border border-slate-200 bg-white px-4 text-sm font-semibold hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:hover:bg-slate-800';

export const STATUS_TONES: Record<string, string> = { live: 'bg-emerald-50 text-emerald-700', ready: 'bg-blue-50 text-blue-700', failed: 'bg-red-50 text-red-700', awaiting: 'bg-amber-50 text-amber-700', draft: 'bg-slate-100 text-slate-600', previous: 'bg-slate-100 text-slate-600', rolled_back: 'bg-slate-100 text-slate-600' };
export const hueOf = (slug: string): number => Array.from(slug).reduce((sum, character) => (sum * 31 + character.charCodeAt(0)) % 360, 7);

export const CHECK_LABELS: Record<string, [string, string]> = {
    pkg: ['فحص الحزمة', 'Package validation'],
    dep: ['فحص المكتبات', 'Dependency scan'],
    iso: ['عزل مساحة العمل', 'Sandbox isolation'],
    av: ['فحص الفيروسات (ClamAV)', 'Antivirus scan (ClamAV)'],
    inst: ['التثبيت والتوافق', 'Install & compatibility'],
    func: ['اعتماد الوظائف (يدوي)', 'Functional sign-off (manual)'],
    perm: ['مراجعة الصلاحيات (يدوي)', 'Permission review (manual)'],
};

/* Plan names follow the billing type, so the admin never has to type or translate them. */
export const PRESETS: Record<Plan['billing_type'], { key: string; en: string; ar: string }> = {
    free: { key: 'free', en: 'Free', ar: 'مجاني' },
    once: { key: 'once', en: 'One-time', ar: 'مرة واحدة' },
    subscription: { key: 'subscription', en: 'Subscription', ar: 'اشتراك' },
};

export const isPreset = (plan: Plan): boolean => Object.values(PRESETS).some(preset => preset.en === plan.name_en && preset.ar === plan.name_ar);

export function presetFor(type: Plan['billing_type'], taken: string[]): Pick<Plan, 'key' | 'name_en' | 'name_ar'> {
    const preset = PRESETS[type];
    let key = preset.key;
    for (let n = 2; taken.includes(key); n++) key = `${preset.key}_${n}`;

    return { key, name_en: preset.en, name_ar: preset.ar };
}

export const newPlan = (taken: string[]): Plan => ({ ...presetFor('free', taken), billing_type: 'free', monthly: 0, yearly: 0, once: 0, trial_days: 0, feature_keys: [] });

