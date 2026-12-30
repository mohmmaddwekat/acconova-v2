type Row = { type: string; debit: string; credit: string; offset_group?: string | null };

// Only the API's balanced, combined rows are informational. A single leg moves the balance.
export function isInternalOffset(row: Row): boolean {
    return row.type === 'offset' && !!row.offset_group && Number(row.debit) === 0 && Number(row.credit) === 0;
}

export function statementRows<T extends Row>(rows: T[], scope: string, detailed: boolean): T[] {
    return scope === 'all' && !detailed ? rows.filter(row => !isInternalOffset(row)) : rows;
}
