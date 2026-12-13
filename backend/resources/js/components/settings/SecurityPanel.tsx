import { PasswordInput } from '@/components/ui/PasswordInput';
import { ApiError, apiRequest } from '@/lib/http';
import { Link } from '@inertiajs/react';
import {
    CheckCircle2,
    Circle,
    KeyRound,
    LogOut,
    Mail,
    ShieldCheck,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';

const control =
    'mt-1.5 h-10 w-full rounded-[11px] border border-[var(--acs-line)] bg-[var(--acs-control)] px-3 text-xs text-[var(--acs-text)] outline-none transition focus:border-[var(--acs-accent)] disabled:opacity-50';

const primary =
    'inline-flex h-10 items-center justify-center gap-2 rounded-[11px] bg-[var(--acs-accent)] px-4 text-xs font-bold text-white transition hover:opacity-90 disabled:opacity-45';

const outline =
    'inline-flex h-10 items-center justify-center gap-2 rounded-[11px] border border-[var(--acs-line-strong)] bg-[var(--acs-control)] px-4 text-xs font-semibold text-[var(--acs-accent)] transition hover:bg-[var(--acs-control-hover)] disabled:opacity-45';

function Card({
    icon: Icon,
    title,
    description,
    children,
}: {
    icon: typeof KeyRound;
    title: string;
    description: string;
    children: ReactNode;
}) {
    return (
        <section className="overflow-hidden rounded-[18px] border border-[var(--acs-line)] bg-[var(--acs-surface)]">
            <div className="flex items-start gap-3 border-b border-[var(--acs-line-soft)] px-5 py-4">
                <span className="flex size-10 shrink-0 items-center justify-center rounded-[12px] bg-[var(--acs-accent-soft)] text-[var(--acs-accent)]">
                    <Icon size={18} />
                </span>
                <div>
                    <h2 className="text-sm font-bold text-[var(--acs-text)]">{title}</h2>
                    <p className="mt-1 text-[10px] leading-5 text-[var(--acs-text-muted)]">{description}</p>
                </div>
            </div>
            <div className="p-5">{children}</div>
        </section>
    );
}

function Rule({ ok, label }: { ok: boolean; label: string }) {
    return (
        <li
            className={[
                'flex items-center gap-2 text-[11px]',
                ok ? 'text-emerald-600' : 'text-[var(--acs-text-muted)]',
            ].join(' ')}
        >
            {ok ? <CheckCircle2 size={13} /> : <Circle size={13} />}
            {label}
        </li>
    );
}

/**
 * Personal account security: password change, other-session sign-out and
 * workspace security shortcuts.
 */
export function SecurityPanel({
    ar,
    canManageWorkspaceSecurity,
}: {
    ar: boolean;
    canManageWorkspaceSecurity: boolean;
}) {
    const text = (arabic: string, english: string): string =>
        ar ? arabic : english;

    const [current, setCurrent] = useState('');
    const [next, setNext] = useState('');
    const [confirm, setConfirm] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [done, setDone] = useState('');

    const rules = {
        length: next.length >= 12,
        mixed: /[a-z]/.test(next) && /[A-Z]/.test(next),
        number: /\d/.test(next),
        match: next !== '' && next === confirm,
    };
    const score = Object.values(rules).filter(Boolean).length;
    const valid = current !== '' && score === 4;

    async function submit(event: FormEvent): Promise<void> {
        event.preventDefault();

        if (! valid || busy) {
            return;
        }

        setBusy(true);
        setError('');
        setDone('');

        try {
            await apiRequest('/api/profile/password', {
                method: 'PATCH',
                body: JSON.stringify({
                    current_password: current,
                    password: next,
                    password_confirmation: confirm,
                }),
            });

            setCurrent('');
            setNext('');
            setConfirm('');
            setDone(text(
                'تم تغيير كلمة المرور وإنهاء الجلسات الأخرى.',
                'Password changed and other sessions signed out.',
            ));
        } catch (failure) {
            setError(failure instanceof ApiError
                ? failure.message
                : text('تعذر تغيير كلمة المرور.', 'Could not change the password.'));
        } finally {
            setBusy(false);
        }
    }

    async function signOutOthers(): Promise<void> {
        if (current === '' || busy) {
            setError(text(
                'اكتب كلمة المرور الحالية أولًا لتأكيد العملية.',
                'Enter your current password first to confirm.',
            ));

            return;
        }

        setBusy(true);
        setError('');
        setDone('');

        try {
            await apiRequest('/api/profile/sessions', {
                method: 'DELETE',
                body: JSON.stringify({ current_password: current }),
            });

            setDone(text(
                'تم تسجيل الخروج من كل الأجهزة الأخرى.',
                'Signed out of all other devices.',
            ));
        } catch (failure) {
            setError(failure instanceof ApiError
                ? failure.message
                : text('تعذر إنهاء الجلسات.', 'Could not end sessions.'));
        } finally {
            setBusy(false);
        }
    }

    const strengthColor = score <= 1
        ? 'bg-red-500'
        : score <= 3
            ? 'bg-amber-500'
            : 'bg-emerald-500';

    return (
        <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
            <Card
                icon={KeyRound}
                title={text('كلمة المرور', 'Password')}
                description={text('استخدم كلمة مرور قوية لا تستخدمها في أي موقع آخر.', 'Use a strong password you do not reuse elsewhere.')}
            >
                <form onSubmit={event => void submit(event)} className="space-y-4">
                    <label className="block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                        {text('كلمة المرور الحالية', 'Current password')}
                        <PasswordInput
                            className={control}
                            autoComplete="current-password"
                            value={current}
                            onChange={event => setCurrent(event.target.value)}
                        />
                    </label>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <label className="block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                            {text('كلمة المرور الجديدة', 'New password')}
                            <PasswordInput
                                className={control}
                                autoComplete="new-password"
                                value={next}
                                onChange={event => setNext(event.target.value)}
                            />
                        </label>
                        <label className="block text-[11px] font-semibold text-[var(--acs-text-soft)]">
                            {text('تأكيد كلمة المرور', 'Confirm password')}
                            <PasswordInput
                                className={control}
                                autoComplete="new-password"
                                value={confirm}
                                onChange={event => setConfirm(event.target.value)}
                            />
                        </label>
                    </div>

                    <div>
                        <div className="flex gap-1">
                            {[1, 2, 3, 4].map(step => (
                                <span
                                    key={step}
                                    className={[
                                        'h-1.5 flex-1 rounded-full transition',
                                        next !== '' && step <= score ? strengthColor : 'bg-[var(--acs-line)]',
                                    ].join(' ')}
                                />
                            ))}
                        </div>
                        <ul className="mt-3 grid gap-1.5 sm:grid-cols-2">
                            <Rule ok={rules.length} label={text('12 حرفًا على الأقل', 'At least 12 characters')} />
                            <Rule ok={rules.mixed} label={text('أحرف كبيرة وصغيرة', 'Upper and lower case')} />
                            <Rule ok={rules.number} label={text('رقم واحد على الأقل', 'At least one number')} />
                            <Rule ok={rules.match} label={text('التأكيد مطابق', 'Confirmation matches')} />
                        </ul>
                    </div>

                    {error && (
                        <p className="rounded-[10px] border border-red-400/30 bg-red-500/10 px-3 py-2 text-[11px] text-red-500">
                            {error}
                        </p>
                    )}
                    {done && (
                        <p className="rounded-[10px] border border-emerald-400/30 bg-emerald-500/10 px-3 py-2 text-[11px] text-emerald-600">
                            {done}
                        </p>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--acs-line-soft)] pt-4">
                        <p className="text-[10px] text-[var(--acs-text-muted)]">
                            {text('عند التغيير تنتهي جلساتك على الأجهزة الأخرى تلقائيًا.', 'Changing it signs you out of other devices.')}
                        </p>
                        <button type="submit" disabled={! valid || busy} className={primary}>
                            <KeyRound size={14} />
                            {busy ? text('جارٍ الحفظ…', 'Saving…') : text('تغيير كلمة المرور', 'Change password')}
                        </button>
                    </div>
                </form>
            </Card>

            <div className="space-y-4">
                <Card
                    icon={LogOut}
                    title={text('الأجهزة والجلسات', 'Devices & sessions')}
                    description={text('إذا شككت بوصول شخص لحسابك، أنهِ كل الجلسات الأخرى.', 'If you suspect someone accessed your account, end every other session.')}
                >
                    <p className="text-[11px] leading-5 text-[var(--acs-text-soft)]">
                        {text(
                            'اكتب كلمة المرور الحالية في النموذج المجاور ثم اضغط الزر. ستبقى جلسة هذا الجهاز فقط.',
                            'Type your current password in the form beside this card, then press the button. Only this device stays signed in.',
                        )}
                    </p>
                    <button
                        type="button"
                        disabled={busy}
                        onClick={() => void signOutOthers()}
                        className={outline + ' mt-4 w-full'}
                    >
                        <LogOut size={14} />
                        {text('تسجيل الخروج من الأجهزة الأخرى', 'Sign out of other devices')}
                    </button>
                </Card>

                <Card
                    icon={Mail}
                    title={text('استرداد الحساب', 'Account recovery')}
                    description={text('رابط مؤقت يصل لبريدك المسجل.', 'A temporary link sent to your registered email.')}
                >
                    <Link href="/forgot-password" className={outline + ' w-full'}>
                        <Mail size={14} />
                        {text('إرسال رابط استرداد', 'Send a recovery link')}
                    </Link>
                </Card>

                {canManageWorkspaceSecurity && (
                    <Card
                        icon={ShieldCheck}
                        title={text('أمان مساحة العمل', 'Workspace security')}
                        description={text('الاسترداد وكلمات المرور المؤقتة وسجل الأمان لأعضاء المؤسسة.', 'Recovery, temporary passwords and the security log for members.')}
                    >
                        <Link href="/app/security" className={outline + ' w-full'}>
                            <ShieldCheck size={14} />
                            {text('فتح مركز الأمان', 'Open security center')}
                        </Link>
                    </Card>
                )}
            </div>
        </div>
    );
}
