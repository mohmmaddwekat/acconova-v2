export function linkedParty(search: string): string {
    const value = new URLSearchParams(search).get('party_id') ?? '';
    return /^[1-9]\d*$/.test(value) ? value : '';
}

export function paymentTab(search: string, incoming: boolean, allowed: boolean): 'transactions' | 'recurring' {
    return !incoming && allowed && new URLSearchParams(search).get('view') === 'recurring'
        ? 'recurring' : 'transactions';
}
