export function incomeMonthRange(key: string, period: { from: string; to: string }) {
    const [year, month] = key.split('-').map(Number);
    const lastDay = new Date(year, month, 0).getDate();
    return {
        from: period.from.startsWith(key) ? period.from : key + '-01',
        to: period.to.startsWith(key) ? period.to : key + '-' + lastDay,
    };
}

type ProfitData = {
    totals: { net_profit: number | null };
    months: Record<string, { net_profit: number | null }>;
    estimate?: { items: { quantity: number }[]; before_missing_costs: number } | null;
};

export function summarizeProfit({ totals, months, estimate }: ProfitData, prices: string[]) {
    const complete = Object.values(months).filter(month => month.net_profit !== null);
    const incomplete = Object.keys(months).filter(key => months[key].net_profit === null);
    const partial = complete.length ? complete.reduce((sum, month) => sum + (month.net_profit ?? 0), 0) : null;
    const costs = estimate?.items.map((item, index) => {
        const price = Number(prices[index]);
        return price > 0 && Number.isFinite(price) ? price * item.quantity : null;
    }) ?? [];
    const missing = costs.filter(cost => cost === null).length;
    const estimated = totals.net_profit === null && estimate && costs.length && !missing
        ? costs.reduce<number>((sum, cost) => sum - (cost ?? 0), estimate.before_missing_costs)
        : null;

    return { complete, incomplete, missing, estimated, partial, result: totals.net_profit ?? estimated ?? partial };
}
