type PayrollPeriod = {
    period: string;
    net_entitlement: string;
    payments: string;
    status: string;
};

/** Compute balances from the complete history before filtering or pagination. */
export function buildPayrollStatement<T extends PayrollPeriod>(rows: T[], year = 'all', showEmpty = false) {
    let balance = 0;
    let opening = 0;
    let net = 0;
    let paid = 0;
    const chronological = [...rows].sort((a, b) => a.period.localeCompare(b.period));
    const statement = chronological.map((row) => {
        const earnedUnits = Math.round(Number(row.net_entitlement) * 10000);
        const paidUnits = Math.round(Number(row.payments) * 10000);
        const openingBalance = balance;
        balance += earnedUnits - paidUnits;

        if (year !== 'all' && row.period < `${year}-01`) opening = balance;
        if (year === 'all' || row.period.startsWith(`${year}-`)) {
            net += earnedUnits;
            paid += paidUnits;
        }

        return { ...row, opening_balance: openingBalance / 10000, closing_balance: balance / 10000 };
    });

    return {
        rows: statement.filter((row) => (year === 'all' || row.period.startsWith(`${year}-`)) && (showEmpty || row.status !== 'empty')),
        opening: opening / 10000,
        net: net / 10000,
        paid: paid / 10000,
        closing: (opening + net - paid) / 10000,
    };
}

/** A UUID is required by the payment API, including on local HTTP hosts. */
export function payrollRequestId(): string {
    if (typeof globalThis.crypto?.randomUUID === 'function') return globalThis.crypto.randomUUID();

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (character) => {
        const value = Math.floor(Math.random() * 16);
        return (character === 'x' ? value : (value & 3) | 8).toString(16);
    });
}
