/**
 * Format an amount stored in minor units (cents) as localized currency.
 * Wrapped in bidi isolates so RTL layouts keep the number intact.
 * Returns an em dash when the amount or currency is missing.
 */
export function formatMinorMoney(
    amountMinor: number | null,
    currency: string | null,
    locale: string,
): string {
    if (amountMinor === null || !currency) {
        return '—';
    }

    try {
        return '⁦' + new Intl.NumberFormat(locale, {
            style: 'currency',
            currency,
            maximumFractionDigits: 2,
        }).format(amountMinor / 100) + '⁩';
    } catch {
        return `${(amountMinor / 100).toFixed(2)} ${currency}`;
    }
}
