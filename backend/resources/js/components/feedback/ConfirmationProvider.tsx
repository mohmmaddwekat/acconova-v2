import { router } from '@inertiajs/react';
import { useEffect, useSyncExternalStore } from 'react';
import { cancelConfirmation, getPendingConfirmation, resolveConfirmation, subscribeConfirmation } from '@/lib/confirmation';
import { useLocale } from '@/lib/i18n';
import { ConfirmDialog } from './ConfirmDialog';

/** A single dialog for action confirmations, above the active feature or drawer. */
export function ConfirmationProvider() {
    const pending = useSyncExternalStore(subscribeConfirmation, getPendingConfirmation, () => null);
    const locale = useLocale();

    useEffect(() => {
        const unsubscribe = router.on('navigate', cancelConfirmation);
        return () => {
            unsubscribe();
            cancelConfirmation();
        };
    }, []);

    if (!pending) return null;

    const ar = locale === 'ar';
    return <ConfirmDialog
        key={pending.id}
        open
        title={ar ? 'تأكيد الإجراء' : 'Confirm action'}
        description={pending.message}
        confirmLabel={ar ? 'تأكيد' : 'Confirm'}
        delaySeconds={0}
        onConfirm={() => resolveConfirmation(pending.id, true)}
        onCancel={() => resolveConfirmation(pending.id, false)}
    />;
}
